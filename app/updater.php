<?php
/**
 * Atualizador Insight — baixa versão do GitHub público sem alterar dados do cliente.
 * Preserva: data/app.sqlite (usuários, conexões, relatórios), data/app.key
 * Não exige token nem configuração: repositório público matheusvisual/insight.
 */

declare(strict_types=1);

const INSIGHT_UPDATE_OWNER = 'matheusvisual';
const INSIGHT_UPDATE_REPO = 'insight';
const INSIGHT_UPDATE_BRANCH = 'main';

/** Caminhos relativos que nunca são sobrescritos na atualização. */
function insight_update_protected_paths(): array
{
    return [
        'data/app.sqlite',
        'data/app.sqlite-wal',
        'data/app.sqlite-shm',
        'data/app.key',
        'data/update.json',
        'data/backups',
        'data/tmp',
    ];
}

function insight_app_version(): string
{
    $file = BASE_PATH . DIRECTORY_SEPARATOR . 'VERSION';
    if (!is_file($file)) {
        return '0.0.0';
    }
    return trim((string) file_get_contents($file)) ?: '0.0.0';
}

/** @return array{owner:string,repo:string,branch:string} */
function insight_update_config(): array
{
    return [
        'owner' => INSIGHT_UPDATE_OWNER,
        'repo' => INSIGHT_UPDATE_REPO,
        'branch' => INSIGHT_UPDATE_BRANCH,
    ];
}

function insight_github_headers(): array
{
    return [
        'Accept: application/vnd.github+json',
        'User-Agent: Insight-Updater/' . insight_app_version(),
        'X-GitHub-Api-Version: 2022-11-28',
    ];
}

/**
 * @return array{ok:bool,status:int,body:mixed,raw:string,error?:string}
 */
function insight_http_json(string $url, int $timeout = 45): array
{
    $headers = insight_github_headers();

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $raw = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($err !== '') {
            return ['ok' => false, 'status' => $status, 'body' => null, 'raw' => $raw, 'error' => $err];
        }
    } else {
        $ctx = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => implode("\r\n", $headers),
                'timeout' => $timeout,
                'ignore_errors' => true,
            ],
        ]);
        $raw = (string) @file_get_contents($url, false, $ctx);
        $status = 0;
        if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
            $status = (int) $m[1];
        }
    }

    $decoded = json_decode($raw, true);
    $ok = $status >= 200 && $status < 300;
    return [
        'ok' => $ok,
        'status' => $status,
        'body' => $decoded ?? $raw,
        'raw' => $raw,
        'error' => $ok ? null : (is_array($decoded) ? (string) ($decoded['message'] ?? "HTTP {$status}") : "HTTP {$status}"),
    ];
}

/**
 * @return array{ok:bool,path?:string,error?:string,bytes?:int}
 */
function insight_http_download(string $url, string $dest, int $timeout = 180): array
{
    $headers = [
        'User-Agent: Insight-Updater/' . insight_app_version(),
        'Accept: application/octet-stream,*/*',
    ];

    $dir = dirname($dest);
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }

    if (function_exists('curl_init')) {
        $fp = fopen($dest, 'wb');
        if ($fp === false) {
            return ['ok' => false, 'error' => 'Não foi possível gravar o pacote de atualização.'];
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FILE => $fp,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $ok = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        fclose($fp);
        if ($ok === false || $err !== '') {
            @unlink($dest);
            return ['ok' => false, 'error' => $err ?: 'Falha no download'];
        }
        if ($status < 200 || $status >= 300) {
            @unlink($dest);
            return ['ok' => false, 'error' => "Download HTTP {$status}"];
        }
        $bytes = (int) filesize($dest);
        if ($bytes < 1000) {
            @unlink($dest);
            return ['ok' => false, 'error' => 'Pacote de atualização inválido (arquivo muito pequeno).'];
        }
        return ['ok' => true, 'path' => $dest, 'bytes' => $bytes];
    }

    $ctx = stream_context_create([
        'http' => [
            'method' => 'GET',
            'header' => implode("\r\n", $headers),
            'timeout' => $timeout,
            'ignore_errors' => true,
            'follow_location' => 1,
        ],
    ]);
    $data = @file_get_contents($url, false, $ctx);
    if ($data === false || strlen($data) < 1000) {
        return ['ok' => false, 'error' => 'Falha no download (stream)'];
    }
    file_put_contents($dest, $data);
    return ['ok' => true, 'path' => $dest, 'bytes' => strlen($data)];
}

/**
 * URL pública do ZIP da tag (não exige autenticação).
 */
function insight_public_tag_zip_url(string $version): string
{
    $tag = 'v' . ltrim($version, 'vV');
    $owner = INSIGHT_UPDATE_OWNER;
    $repo = INSIGHT_UPDATE_REPO;
    return "https://github.com/{$owner}/{$repo}/archive/refs/tags/{$tag}.zip";
}

function insight_public_branch_zip_url(string $branch = INSIGHT_UPDATE_BRANCH): string
{
    $owner = INSIGHT_UPDATE_OWNER;
    $repo = INSIGHT_UPDATE_REPO;
    return "https://github.com/{$owner}/{$repo}/archive/refs/heads/{$branch}.zip";
}

/**
 * Consulta a versão mais recente no GitHub (release pública).
 *
 * @return array{ok:bool,version?:string,source?:string,zip_url?:string,html_url?:string,current?:string,update_available?:bool,error?:string}
 */
function insight_update_check(?array $cfg = null): array
{
    $owner = INSIGHT_UPDATE_OWNER;
    $repo = INSIGHT_UPDATE_REPO;
    $current = insight_app_version();

    $release = insight_http_json("https://api.github.com/repos/{$owner}/{$repo}/releases/latest");
    if ($release['ok'] && is_array($release['body']) && !empty($release['body']['tag_name'])) {
        $tag = ltrim((string) $release['body']['tag_name'], 'vV');
        return [
            'ok' => true,
            'version' => $tag,
            'source' => 'release',
            'zip_url' => insight_public_tag_zip_url($tag),
            'html_url' => (string) ($release['body']['html_url'] ?? "https://github.com/{$owner}/{$repo}/releases/tag/v{$tag}"),
            'current' => $current,
            'update_available' => version_compare($tag, $current, '>'),
        ];
    }

    // Fallback: último commit do main (pacote do branch)
    $ref = insight_http_json("https://api.github.com/repos/{$owner}/{$repo}/commits/" . INSIGHT_UPDATE_BRANCH);
    if ($ref['ok'] && is_array($ref['body']) && !empty($ref['body']['sha'])) {
        $sha = (string) $ref['body']['sha'];
        return [
            'ok' => true,
            'version' => INSIGHT_UPDATE_BRANCH . '@' . substr($sha, 0, 7),
            'source' => 'branch',
            'zip_url' => insight_public_branch_zip_url(),
            'html_url' => (string) ($ref['body']['html_url'] ?? "https://github.com/{$owner}/{$repo}"),
            'current' => $current,
            'update_available' => true,
        ];
    }

    return [
        'ok' => false,
        'error' => $release['error'] ?? $ref['error'] ?? 'Não foi possível consultar o GitHub.',
        'current' => $current,
    ];
}

function insight_path_is_protected(string $relative): bool
{
    $relative = str_replace('\\', '/', ltrim($relative, '/'));

    // Seeds do pacote padrão precisam atualizar (também vivem em app/seeds/)
    if (preg_match('#^data/_seed_[^/]+\.php$#', $relative)) {
        return false;
    }

    foreach (insight_update_protected_paths() as $protected) {
        $protected = str_replace('\\', '/', $protected);
        if ($relative === $protected || str_starts_with($relative, rtrim($protected, '/') . '/')) {
            return true;
        }
    }
    // Percorre data/, mas não sobrescreve sqlite/key/backups (lista acima + regra geral)
    if ($relative === 'data') {
        return false;
    }
    if (str_starts_with($relative, 'data/')) {
        $base = basename($relative);
        if (in_array($base, ['.gitkeep', '.htaccess'], true)) {
            return false;
        }
        return true;
    }
    return false;
}

/** Copia _seed_*.php do pacote extraído (data/ e app/seeds) para a instalação. */
function insight_copy_package_seeds(string $extractRoot, string $destRoot): int
{
    $copied = 0;
    $pairs = [
        ['data', 'data'],
        ['app/seeds', 'app/seeds'],
        ['data', 'app/seeds'], // fallback: seeds antigos só em data/ → app/seeds
    ];
    foreach ($pairs as [$fromRel, $toRel]) {
        $fromDir = $extractRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $fromRel);
        $toDir = $destRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $toRel);
        if (!is_dir($fromDir)) {
            continue;
        }
        if (!is_dir($toDir)) {
            mkdir($toDir, 0775, true);
        }
        foreach (glob($fromDir . DIRECTORY_SEPARATOR . '_seed_*.php') ?: [] as $file) {
            $dest = $toDir . DIRECTORY_SEPARATOR . basename($file);
            if (@copy($file, $dest)) {
                $copied++;
            }
        }
    }
    return $copied;
}

function insight_rm_tree(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = scandir($dir) ?: [];
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . DIRECTORY_SEPARATOR . $item;
        if (is_dir($path)) {
            insight_rm_tree($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($dir);
}

/**
 * @return array{copied:int,skipped:int}
 */
function insight_copy_tree(string $src, string $dst, string $prefix = ''): array
{
    $copied = 0;
    $skipped = 0;
    if (!is_dir($dst)) {
        mkdir($dst, 0775, true);
    }
    $items = scandir($src) ?: [];
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $from = $src . DIRECTORY_SEPARATOR . $item;
        $rel = ltrim(($prefix !== '' ? $prefix . '/' : '') . $item, '/');
        $rel = str_replace('\\', '/', $rel);
        $to = $dst . DIRECTORY_SEPARATOR . $item;

        if (insight_path_is_protected($rel)) {
            $skipped++;
            continue;
        }
        if (is_dir($from)) {
            $sub = insight_copy_tree($from, $to, $rel);
            $copied += $sub['copied'];
            $skipped += $sub['skipped'];
            continue;
        }
        if (!is_dir(dirname($to))) {
            mkdir(dirname($to), 0775, true);
        }
        if (!@copy($from, $to)) {
            throw new RuntimeException('Falha ao copiar: ' . $rel);
        }
        $copied++;
    }
    return ['copied' => $copied, 'skipped' => $skipped];
}

function insight_backup_data(): string
{
    ensure_data_dir();
    $backupRoot = DATA_PATH . DIRECTORY_SEPARATOR . 'backups';
    if (!is_dir($backupRoot)) {
        mkdir($backupRoot, 0775, true);
    }
    $stamp = date('Ymd_His');
    $dir = $backupRoot . DIRECTORY_SEPARATOR . 'pre_update_' . $stamp;
    mkdir($dir, 0775, true);

    foreach (['app.sqlite', 'app.key'] as $name) {
        $src = DATA_PATH . DIRECTORY_SEPARATOR . $name;
        if (is_file($src)) {
            copy($src, $dir . DIRECTORY_SEPARATOR . $name);
        }
    }
    return $dir;
}

function insight_find_zip_root(string $extractDir): string
{
    $items = array_values(array_filter(scandir($extractDir) ?: [], static fn ($i) => $i !== '.' && $i !== '..'));
    if (count($items) === 1 && is_dir($extractDir . DIRECTORY_SEPARATOR . $items[0])) {
        return $extractDir . DIRECTORY_SEPARATOR . $items[0];
    }
    return $extractDir;
}

/**
 * Extrai ZIP: ZipArchive → tar.exe → PowerShell Expand-Archive.
 *
 * @return array{ok:bool,method?:string,error?:string,log?:string[]}
 */
function insight_unzip(string $zipFile, string $destDir): array
{
    $log = [];
    if (!is_file($zipFile)) {
        return ['ok' => false, 'error' => 'Arquivo ZIP não encontrado.', 'log' => $log];
    }
    if (!is_dir($destDir)) {
        mkdir($destDir, 0775, true);
    }

    if (class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        $opened = $zip->open($zipFile);
        if ($opened === true) {
            $ok = $zip->extractTo($destDir);
            $zip->close();
            if ($ok) {
                return ['ok' => true, 'method' => 'ZipArchive', 'log' => $log];
            }
            $log[] = 'ZipArchive::extractTo falhou; tentando fallback…';
        } else {
            $log[] = 'ZipArchive::open falhou (código ' . (string) $opened . '); tentando fallback…';
        }
    } else {
        $log[] = 'ZipArchive ausente; tentando tar/PowerShell…';
    }

    // Windows 10+ / Git: tar extrai .zip
    $tar = insight_find_executable(['tar.exe', 'tar']);
    if ($tar !== null) {
        $cmd = escapeshellarg($tar)
            . ' -xf ' . escapeshellarg($zipFile)
            . ' -C ' . escapeshellarg($destDir);
        $out = [];
        $code = 0;
        exec($cmd . ' 2>&1', $out, $code);
        if ($code === 0 && insight_dir_has_entries($destDir)) {
            return ['ok' => true, 'method' => 'tar', 'log' => $log];
        }
        $log[] = 'tar falhou: ' . implode(' ', $out);
    }

    // PowerShell Expand-Archive
    $ps = insight_find_executable(['powershell.exe', 'pwsh.exe', 'powershell']);
    if ($ps !== null) {
        $script = 'Expand-Archive -LiteralPath '
            . "'" . str_replace("'", "''", $zipFile) . "'"
            . ' -DestinationPath '
            . "'" . str_replace("'", "''", $destDir) . "'"
            . ' -Force';
        $cmd = escapeshellarg($ps)
            . ' -NoProfile -NonInteractive -Command '
            . escapeshellarg($script);
        $out = [];
        $code = 0;
        exec($cmd . ' 2>&1', $out, $code);
        if ($code === 0 && insight_dir_has_entries($destDir)) {
            return ['ok' => true, 'method' => 'PowerShell', 'log' => $log];
        }
        $log[] = 'PowerShell falhou: ' . implode(' ', $out);
    }

    return [
        'ok' => false,
        'error' => 'Não foi possível extrair o ZIP (ZipArchive/tar/PowerShell indisponíveis).',
        'log' => $log,
    ];
}

function insight_dir_has_entries(string $dir): bool
{
    if (!is_dir($dir)) {
        return false;
    }
    foreach (scandir($dir) ?: [] as $item) {
        if ($item !== '.' && $item !== '..') {
            return true;
        }
    }
    return false;
}

/** @param list<string> $names */
function insight_find_executable(array $names): ?string
{
    foreach ($names as $name) {
        $where = [];
        $code = 0;
        if (PHP_OS_FAMILY === 'Windows') {
            exec('where ' . escapeshellarg($name) . ' 2>NUL', $where, $code);
        } else {
            exec('command -v ' . escapeshellarg($name) . ' 2>/dev/null', $where, $code);
        }
        if ($code === 0 && !empty($where[0]) && is_file($where[0])) {
            return $where[0];
        }
        // Caminhos comuns no Windows
        if (PHP_OS_FAMILY === 'Windows') {
            $candidates = [
                'C:\\Windows\\System32\\' . $name,
                'C:\\Windows\\SysWOW64\\' . $name,
                'C:\\Program Files\\PowerShell\\7\\' . $name,
                'C:\\Windows\\System32\\WindowsPowerShell\\v1.0\\' . $name,
            ];
            foreach ($candidates as $path) {
                if (is_file($path)) {
                    return $path;
                }
            }
        }
    }
    return null;
}

/**
 * @return array{ok:bool,version?:string,copied?:int,skipped?:int,backup?:string,error?:string,log?:string[],noop?:bool,remote_version?:string}
 */
function insight_update_apply(?array $cfg = null, bool $force = false): array
{
    $log = [];
    $check = insight_update_check();
    if (!$check['ok']) {
        return ['ok' => false, 'error' => $check['error'] ?? 'Falha na verificação', 'log' => $log];
    }
    if (!$force && empty($check['update_available']) && ($check['source'] ?? '') === 'release') {
        return [
            'ok' => true,
            'version' => insight_app_version(),
            'copied' => 0,
            'skipped' => 0,
            'log' => ['Já está na versão mais recente (v' . insight_app_version() . ').'],
            'noop' => true,
        ];
    }

    $zipUrl = (string) ($check['zip_url'] ?? '');
    if ($zipUrl === '') {
        return ['ok' => false, 'error' => 'URL do pacote não encontrada.', 'log' => $log];
    }

    $tmp = DATA_PATH . DIRECTORY_SEPARATOR . 'tmp';
    if (!is_dir($tmp)) {
        mkdir($tmp, 0775, true);
    }
    $zipFile = $tmp . DIRECTORY_SEPARATOR . 'update.zip';
    $extractDir = $tmp . DIRECTORY_SEPARATOR . 'extract';
    insight_rm_tree($extractDir);
    @unlink($zipFile);

    $log[] = 'Consultando GitHub público (matheusvisual/insight)…';
    $log[] = 'Baixando ' . $zipUrl;
    $dl = insight_http_download($zipUrl, $zipFile);
    if (!$dl['ok']) {
        return ['ok' => false, 'error' => $dl['error'] ?? 'Download falhou', 'log' => $log];
    }
    $log[] = 'Pacote baixado (' . number_format((int) ($dl['bytes'] ?? 0), 0, ',', '.') . ' bytes).';

    mkdir($extractDir, 0775, true);
    $unz = insight_unzip($zipFile, $extractDir);
    if (!$unz['ok']) {
        $hint = ' No XAMPP: edite C:\\xampp\\php\\php.ini, deixe extension=zip sem ; e reinicie o Apache.';
        return [
            'ok' => false,
            'error' => ($unz['error'] ?? 'Falha ao extrair ZIP.') . $hint,
            'log' => array_merge($log, $unz['log'] ?? []),
        ];
    }
    $log = array_merge($log, $unz['log'] ?? []);
    $log[] = 'Pacote extraído com ' . ($unz['method'] ?? 'zip') . '.';

    $root = insight_find_zip_root($extractDir);
    if (!is_file($root . DIRECTORY_SEPARATOR . 'VERSION') && !is_file($root . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php')) {
        return ['ok' => false, 'error' => 'Pacote inválido: estrutura do Insight não encontrada.', 'log' => $log];
    }

    $log[] = 'Gerando backup de data/ (usuários e conexões)…';
    $backup = insight_backup_data();
    $log[] = 'Backup em ' . $backup;

    $log[] = 'Aplicando arquivos (protegendo data/app.sqlite e data/app.key)…';
    try {
        $stats = insight_copy_tree($root, BASE_PATH);
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => $e->getMessage(), 'backup' => $backup, 'log' => $log];
    }

    ensure_data_dir();
    $seedCopies = insight_copy_package_seeds($root, BASE_PATH);
    if ($seedCopies > 0) {
        $log[] = "Seeds do pacote MyCommerce copiados: {$seedCopies} arquivo(s).";
    }

    $newVersion = insight_app_version();
    $log[] = "Atualização concluída para v{$newVersion}. Arquivos: {$stats['copied']} · protegidos: {$stats['skipped']}.";

    // Novos seeds do pacote MyCommerce só entram na SQLite após install — sincroniza após update
    try {
        // Recarrega report_packages do disco (versão nova após o copy)
        $pkg = BASE_PATH . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'report_packages.php';
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($pkg, true);
        }
        require_once $pkg;
        $sync = sync_mycommerce_packages();
        foreach ($sync['log'] as $line) {
            $log[] = 'Pacote MyCommerce: ' . $line;
        }
        if (!empty($sync['failed'])) {
            $log[] = 'Aviso: alguns relatórios padrão não sincronizaram. Use Conexões → Pacote padrão.';
        } elseif ($sync['synced'] > 0) {
            $log[] = "Pacote MyCommerce sincronizado em {$sync['synced']} conexão(ões).";
        }
    } catch (Throwable $e) {
        $log[] = 'Aviso: não foi possível sincronizar pacote de relatórios: ' . $e->getMessage();
    }

    insight_rm_tree($extractDir);
    @unlink($zipFile);

    return [
        'ok' => true,
        'version' => $newVersion,
        'remote_version' => $check['version'] ?? $newVersion,
        'copied' => $stats['copied'],
        'skipped' => $stats['skipped'],
        'backup' => $backup,
        'log' => $log,
    ];
}
