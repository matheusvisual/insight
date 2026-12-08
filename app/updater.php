<?php
/**
 * Atualizador Insight — baixa versão do GitHub sem alterar dados do cliente.
 * Preserva: data/app.sqlite (usuários, conexões, relatórios), data/app.key, data/update.json
 */

declare(strict_types=1);

const INSIGHT_UPDATE_DEFAULT_OWNER = 'matheusvisual';
const INSIGHT_UPDATE_DEFAULT_REPO = 'insight';
const INSIGHT_UPDATE_DEFAULT_BRANCH = 'main';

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

/**
 * @return array{owner:string,repo:string,branch:string,token:string}
 */
function insight_update_config(): array
{
    $defaults = [
        'owner' => INSIGHT_UPDATE_DEFAULT_OWNER,
        'repo' => INSIGHT_UPDATE_DEFAULT_REPO,
        'branch' => INSIGHT_UPDATE_DEFAULT_BRANCH,
        'token' => '',
    ];
    $file = DATA_PATH . DIRECTORY_SEPARATOR . 'update.json';
    if (!is_file($file)) {
        return $defaults;
    }
    $json = json_decode((string) file_get_contents($file), true);
    if (!is_array($json)) {
        return $defaults;
    }
    return [
        'owner' => trim((string) ($json['owner'] ?? $defaults['owner'])) ?: $defaults['owner'],
        'repo' => trim((string) ($json['repo'] ?? $defaults['repo'])) ?: $defaults['repo'],
        'branch' => trim((string) ($json['branch'] ?? $defaults['branch'])) ?: $defaults['branch'],
        'token' => trim((string) ($json['token'] ?? '')),
    ];
}

function insight_update_save_config(array $data): array
{
    ensure_data_dir();
    $cfg = insight_update_config();
    $cfg['owner'] = trim((string) ($data['owner'] ?? $cfg['owner'])) ?: $cfg['owner'];
    $cfg['repo'] = trim((string) ($data['repo'] ?? $cfg['repo'])) ?: $cfg['repo'];
    $cfg['branch'] = trim((string) ($data['branch'] ?? $cfg['branch'])) ?: $cfg['branch'];
    if (array_key_exists('token', $data)) {
        $token = trim((string) $data['token']);
        if ($token !== '') {
            $cfg['token'] = $token;
        }
        if (!empty($data['clear_token'])) {
            $cfg['token'] = '';
        }
    }
    file_put_contents(
        DATA_PATH . DIRECTORY_SEPARATOR . 'update.json',
        json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n"
    );
    return $cfg;
}

/**
 * @return array{ok:bool,status:int,body:mixed,raw:string,error?:string}
 */
function insight_http_json(string $url, array $headers = [], int $timeout = 60): array
{
    $headers = array_merge([
        'Accept: application/vnd.github+json',
        'User-Agent: Insight-Updater',
    ], $headers);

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
function insight_http_download(string $url, string $dest, array $headers = [], int $timeout = 180): array
{
    $headers = array_merge([
        'Accept: application/vnd.github+json',
        'User-Agent: Insight-Updater',
    ], $headers);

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
        return ['ok' => true, 'path' => $dest, 'bytes' => (int) filesize($dest)];
    }

    $ctx = stream_context_create([
        'http' => [
            'method' => 'GET',
            'header' => implode("\r\n", $headers),
            'timeout' => $timeout,
            'ignore_errors' => true,
        ],
    ]);
    $data = @file_get_contents($url, false, $ctx);
    if ($data === false) {
        return ['ok' => false, 'error' => 'Falha no download (stream)'];
    }
    file_put_contents($dest, $data);
    return ['ok' => true, 'path' => $dest, 'bytes' => strlen($data)];
}

function insight_update_auth_headers(array $cfg): array
{
    if (($cfg['token'] ?? '') === '') {
        return [];
    }
    return ['Authorization: Bearer ' . $cfg['token']];
}

/**
 * Consulta a versão mais recente no GitHub (release tag ou commit do branch).
 *
 * @return array{ok:bool,version?:string,source?:string,sha?:string,zip_url?:string,html_url?:string,error?:string}
 */
function insight_update_check(?array $cfg = null): array
{
    $cfg ??= insight_update_config();
    $headers = insight_update_auth_headers($cfg);
    $owner = rawurlencode($cfg['owner']);
    $repo = rawurlencode($cfg['repo']);

    $release = insight_http_json("https://api.github.com/repos/{$owner}/{$repo}/releases/latest", $headers);
    if ($release['ok'] && is_array($release['body']) && !empty($release['body']['tag_name'])) {
        $tag = ltrim((string) $release['body']['tag_name'], 'vV');
        $zip = (string) ($release['body']['zipball_url'] ?? '');
        return [
            'ok' => true,
            'version' => $tag,
            'source' => 'release',
            'sha' => (string) ($release['body']['target_commitish'] ?? ''),
            'zip_url' => $zip,
            'html_url' => (string) ($release['body']['html_url'] ?? ''),
            'current' => insight_app_version(),
            'update_available' => version_compare($tag, insight_app_version(), '>'),
        ];
    }

    $branch = rawurlencode($cfg['branch']);
    $ref = insight_http_json("https://api.github.com/repos/{$owner}/{$repo}/commits/{$branch}", $headers);
    if (!$ref['ok'] || !is_array($ref['body'])) {
        return [
            'ok' => false,
            'error' => $release['error'] ?? $ref['error'] ?? 'Não foi possível consultar o GitHub.',
            'current' => insight_app_version(),
        ];
    }
    $sha = (string) ($ref['body']['sha'] ?? '');
    $short = substr($sha, 0, 7);
    return [
        'ok' => true,
        'version' => $cfg['branch'] . '@' . $short,
        'source' => 'branch',
        'sha' => $sha,
        'zip_url' => "https://api.github.com/repos/{$owner}/{$repo}/zipball/{$cfg['branch']}",
        'html_url' => (string) ($ref['body']['html_url'] ?? ''),
        'current' => insight_app_version(),
        'update_available' => true,
    ];
}

function insight_path_is_protected(string $relative): bool
{
    $relative = str_replace('\\', '/', ltrim($relative, '/'));
    foreach (insight_update_protected_paths() as $protected) {
        $protected = str_replace('\\', '/', $protected);
        if ($relative === $protected || str_starts_with($relative, rtrim($protected, '/') . '/')) {
            return true;
        }
    }
    // Nunca apagar a pasta data inteira
    if ($relative === 'data' || str_starts_with($relative, 'data/')) {
        // permite sobrescrever só arquivos “de código” em data (ex.: .gitkeep, .htaccess)
        $base = basename($relative);
        if (in_array($base, ['.gitkeep', '.htaccess'], true)) {
            return false;
        }
        return true;
    }
    return false;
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
 * Copia recursiva ignorando caminhos protegidos (relativos à raiz do pacote).
 *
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

    foreach (['app.sqlite', 'app.key', 'update.json'] as $name) {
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
 * Aplica atualização a partir do ZIP do GitHub, preservando dados do cliente.
 *
 * @return array{ok:bool,version?:string,copied?:int,skipped?:int,backup?:string,error?:string,log?:string[]}
 */
function insight_update_apply(?array $cfg = null, bool $force = false): array
{
    $cfg ??= insight_update_config();
    $log = [];
    $check = insight_update_check($cfg);
    if (!$check['ok']) {
        return ['ok' => false, 'error' => $check['error'] ?? 'Falha na verificação', 'log' => $log];
    }
    if (!$force && empty($check['update_available']) && ($check['source'] ?? '') === 'release') {
        return [
            'ok' => true,
            'version' => insight_app_version(),
            'copied' => 0,
            'skipped' => 0,
            'log' => ['Já está na versão mais recente (' . insight_app_version() . ').'],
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

    $log[] = 'Baixando pacote do GitHub…';
    $dl = insight_http_download($zipUrl, $zipFile, insight_update_auth_headers($cfg));
    if (!$dl['ok']) {
        return ['ok' => false, 'error' => $dl['error'] ?? 'Download falhou', 'log' => $log];
    }
    $log[] = 'Pacote baixado (' . number_format((int) ($dl['bytes'] ?? 0), 0, ',', '.') . ' bytes).';

    if (!class_exists('ZipArchive')) {
        return ['ok' => false, 'error' => 'Extensão PHP ZipArchive não está habilitada.', 'log' => $log];
    }
    $zip = new ZipArchive();
    if ($zip->open($zipFile) !== true) {
        return ['ok' => false, 'error' => 'Não foi possível abrir o ZIP.', 'log' => $log];
    }
    mkdir($extractDir, 0775, true);
    $zip->extractTo($extractDir);
    $zip->close();

    $root = insight_find_zip_root($extractDir);
    if (!is_file($root . DIRECTORY_SEPARATOR . 'VERSION') && !is_file($root . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php')) {
        return ['ok' => false, 'error' => 'Pacote inválido: estrutura do Insight não encontrada.', 'log' => $log];
    }

    $log[] = 'Gerando backup de data/ (usuários e conexões)…';
    $backup = insight_backup_data();
    $log[] = 'Backup em ' . $backup;

    $log[] = 'Aplicando arquivos (protegendo data/app.sqlite, app.key e update.json)…';
    try {
        $stats = insight_copy_tree($root, BASE_PATH);
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => $e->getMessage(), 'backup' => $backup, 'log' => $log];
    }

    // Garante .htaccess em data/
    ensure_data_dir();

    $newVersion = insight_app_version();
    $log[] = "Atualização concluída para {$newVersion}. Arquivos: {$stats['copied']} · protegidos: {$stats['skipped']}.";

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
