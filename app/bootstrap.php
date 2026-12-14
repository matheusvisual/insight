<?php
declare(strict_types=1);

// Inclusão dupla (Windows/require_once com paths distintos) não redeclarar funções
if (!defined('INSIGHT_BOOTSTRAP_LOADED')) {
define('INSIGHT_BOOTSTRAP_LOADED', true);

define('APP_NAME', 'Insight');
define('APP_TAGLINE', 'Gestão de Indicadores');
define('REPORT_VIEW_LIMIT', 5000);
define('REPORT_PREVIEW_LIMIT', 50);
/** Senha exigida para excluir relatórios (hash de Dgpii123@). */
define('REPORT_DELETE_PASS_HASH', '$2y$10$K9l0V1ScT9kRlbltW/qFleV06zZnERETn6EpWCLDTioqDMt/0X7y6');

/** Versão da aplicação (arquivo VERSION na raiz). */
function app_version(): string
{
    static $version = null;
    if ($version !== null) {
        return $version;
    }
    $file = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'VERSION';
    $version = is_file($file) ? (trim((string) file_get_contents($file)) ?: '0.0.0') : '0.0.0';
    return $version;
}

function report_delete_password_ok(?string $password): bool
{
    return is_string($password) && $password !== '' && password_verify($password, REPORT_DELETE_PASS_HASH);
}

define('BASE_PATH', dirname(__DIR__));
define('DATA_PATH', BASE_PATH . DIRECTORY_SEPARATOR . 'data');

date_default_timezone_set('America/Sao_Paulo');

if (session_status() === PHP_SESSION_NONE) {
    session_name('INSIGHTSESSID');
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

/* ---------------------------------------------------------------------------
 * Banco interno (SQLite)
 * ------------------------------------------------------------------------- */

function ensure_data_dir(): void
{
    if (!is_dir(DATA_PATH)) {
        mkdir(DATA_PATH, 0775, true);
    }
    $htaccess = DATA_PATH . '/.htaccess';
    if (!is_file($htaccess)) {
        file_put_contents($htaccess, "Require all denied\n");
    }
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    ensure_data_dir();
    $pdo = new PDO('sqlite:' . DATA_PATH . '/app.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');
    migrate($pdo);
    return $pdo;
}

function migrate(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        email TEXT NOT NULL UNIQUE COLLATE NOCASE,
        password_hash TEXT NOT NULL,
        role TEXT NOT NULL DEFAULT 'user',
        last_login TEXT,
        created_at TEXT NOT NULL DEFAULT (datetime('now','localtime'))
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS connections (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        host TEXT NOT NULL,
        port INTEGER NOT NULL DEFAULT 3306,
        database_name TEXT NOT NULL DEFAULT '',
        username TEXT NOT NULL,
        password_enc TEXT NOT NULL DEFAULT '',
        charset TEXT NOT NULL DEFAULT 'utf8mb4',
        created_at TEXT NOT NULL DEFAULT (datetime('now','localtime')),
        updated_at TEXT NOT NULL DEFAULT (datetime('now','localtime'))
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS reports (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        title TEXT NOT NULL,
        description TEXT NOT NULL DEFAULT '',
        category TEXT NOT NULL DEFAULT '',
        connection_id INTEGER NOT NULL REFERENCES connections(id) ON DELETE RESTRICT,
        sql_query TEXT NOT NULL,
        created_by INTEGER REFERENCES users(id) ON DELETE SET NULL,
        created_at TEXT NOT NULL DEFAULT (datetime('now','localtime')),
        updated_at TEXT NOT NULL DEFAULT (datetime('now','localtime'))
    )");

    $reportColumns = array_column($pdo->query('PRAGMA table_info(reports)')->fetchAll(), 'name');
    if (!in_array('date_fields', $reportColumns, true)) {
        $pdo->exec("ALTER TABLE reports ADD COLUMN date_fields TEXT NOT NULL DEFAULT ''");
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS report_connections (
        report_id INTEGER NOT NULL REFERENCES reports(id) ON DELETE CASCADE,
        connection_id INTEGER NOT NULL REFERENCES connections(id) ON DELETE RESTRICT,
        PRIMARY KEY (report_id, connection_id)
    )");
    $pdo->exec('INSERT OR IGNORE INTO report_connections (report_id, connection_id)
                SELECT id, connection_id FROM reports WHERE id NOT IN (SELECT report_id FROM report_connections)');

    $pdo->exec("CREATE TABLE IF NOT EXISTS companies (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        cnpj TEXT NOT NULL DEFAULT '',
        name TEXT NOT NULL,
        created_at TEXT NOT NULL DEFAULT (datetime('now','localtime'))
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS company_sources (
        connection_id INTEGER NOT NULL REFERENCES connections(id) ON DELETE CASCADE,
        empresa_codigo INTEGER NOT NULL,
        company_id INTEGER NOT NULL REFERENCES companies(id) ON DELETE CASCADE,
        razao_social TEXT NOT NULL DEFAULT '',
        nome_fantasia TEXT NOT NULL DEFAULT '',
        cnpj TEXT NOT NULL DEFAULT '',
        PRIMARY KEY (connection_id, empresa_codigo)
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS report_tabs (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        report_id INTEGER NOT NULL REFERENCES reports(id) ON DELETE CASCADE,
        slug TEXT NOT NULL,
        title TEXT NOT NULL,
        icon TEXT NOT NULL DEFAULT 'bi-table',
        sql_query TEXT NOT NULL,
        sort_order INTEGER NOT NULL DEFAULT 0,
        UNIQUE (report_id, slug)
    )");

    // Acesso principal inicial (só se o banco local estiver vazio — nunca sobrescreve usuários existentes)
    $count = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if ($count === 0) {
        $stmt = $pdo->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)');
        $stmt->execute(['Usuário Teste', 'teste@teste.com', password_hash('123', PASSWORD_DEFAULT), 'admin']);
    }

    require_once __DIR__ . '/mix_fiscal.php';
    mix_fiscal_ensure_schema();
    require_once __DIR__ . '/report_packages.php';
    report_packages_ensure_schema();
}

/* ---------------------------------------------------------------------------
 * Criptografia das senhas das conexões
 * ------------------------------------------------------------------------- */

function app_key(): string
{
    static $key = null;
    if ($key !== null) {
        return $key;
    }
    ensure_data_dir();
    $file = DATA_PATH . '/app.key';
    if (!is_file($file)) {
        file_put_contents($file, base64_encode(random_bytes(32)));
    }
    $key = base64_decode(trim((string) file_get_contents($file)));
    return $key;
}

function encrypt_secret(string $plain): string
{
    if ($plain === '') {
        return '';
    }
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', app_key(), OPENSSL_RAW_DATA, $iv, $tag);
    return base64_encode($iv . $tag . $cipher);
}

function decrypt_secret(string $encoded): string
{
    if ($encoded === '') {
        return '';
    }
    $raw = base64_decode($encoded, true);
    if ($raw === false || strlen($raw) < 28) {
        return '';
    }
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', app_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return $plain === false ? '' : $plain;
}

/* ---------------------------------------------------------------------------
 * Helpers gerais
 * ------------------------------------------------------------------------- */

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Slug estável para classes CSS de categoria de relatório. */
function category_slug(string $category): string
{
    $s = mb_strtolower(trim($category));
    $s = strtr($s, [
        'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a',
        'é' => 'e', 'ê' => 'e',
        'í' => 'i',
        'ó' => 'o', 'ô' => 'o', 'õ' => 'o',
        'ú' => 'u', 'ü' => 'u',
        'ç' => 'c',
    ]);
    $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? $s;
    return trim($s, '-') ?: 'geral';
}

/**
 * Cor de destaque por categoria (badge, chip, ícone).
 * @return array{slug: string, color: string, bg: string}
 */
function category_theme(string $category): array
{
    $slug = category_slug($category);
    $known = [
        'financeiro' => ['color' => '#0f766e', 'bg' => 'rgba(15, 118, 110, .14)'],
        'fiscal' => ['color' => '#b45309', 'bg' => 'rgba(180, 83, 9, .14)'],
        'vendas' => ['color' => '#be185d', 'bg' => 'rgba(190, 24, 93, .14)'],
        'comercial' => ['color' => '#0369a1', 'bg' => 'rgba(3, 105, 161, .14)'],
        'compras' => ['color' => '#0369a1', 'bg' => 'rgba(3, 105, 161, .14)'],
        'ordens-de-servico' => ['color' => '#4f46e5', 'bg' => 'rgba(79, 70, 229, .14)'],
        'logistica' => ['color' => '#0e7490', 'bg' => 'rgba(14, 116, 144, .14)'],
    ];
    if (isset($known[$slug])) {
        return ['slug' => $slug] + $known[$slug];
    }
    $palette = [
        ['color' => '#0369a1', 'bg' => 'rgba(3, 105, 161, .14)'],
        ['color' => '#7c3aed', 'bg' => 'rgba(124, 58, 237, .14)'],
        ['color' => '#c2410c', 'bg' => 'rgba(194, 65, 12, .14)'],
        ['color' => '#15803d', 'bg' => 'rgba(21, 128, 61, .14)'],
        ['color' => '#a21caf', 'bg' => 'rgba(162, 28, 175, .14)'],
        ['color' => '#0e7490', 'bg' => 'rgba(14, 116, 144, .14)'],
    ];
    $pick = $palette[abs(crc32($slug)) % count($palette)];
    return ['slug' => $slug] + $pick;
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $items = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $items;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_valid(?string $token): bool
{
    return is_string($token) && hash_equals(csrf_token(), $token);
}

function require_csrf(): void
{
    if (!csrf_valid($_POST['_csrf'] ?? null)) {
        http_response_code(419);
        flash('error', 'Sessão expirada. Tente novamente.');
        redirect($_SERVER['HTTP_REFERER'] ?? 'index.php');
    }
}

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $letters = mb_substr($parts[0] ?? '?', 0, 1);
    if (count($parts) > 1) {
        $letters .= mb_substr(end($parts), 0, 1);
    }
    return mb_strtoupper($letters);
}

function format_datetime(?string $value): string
{
    if (!$value) {
        return '—';
    }
    $ts = strtotime($value);
    return $ts ? date('d/m/Y H:i', $ts) : $value;
}

/* ---------------------------------------------------------------------------
 * Autenticação
 * ------------------------------------------------------------------------- */

function current_user(): ?array
{
    static $user = false;
    if ($user !== false) {
        return $user;
    }
    $id = $_SESSION['user_id'] ?? null;
    if (!$id) {
        return $user = null;
    }
    $stmt = db()->prepare('SELECT id, name, email, role, last_login FROM users WHERE id = ?');
    $stmt->execute([$id]);
    $user = $stmt->fetch() ?: null;
    return $user;
}

function is_admin(): bool
{
    return (current_user()['role'] ?? '') === 'admin';
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        if (str_ends_with($_SERVER['SCRIPT_NAME'] ?? '', 'api.php')) {
            json_response(['ok' => false, 'error' => 'Sessão expirada. Faça login novamente.'], 401);
        }
        redirect('login.php');
    }
    return $user;
}

function require_admin(): array
{
    $user = require_login();
    if ($user['role'] !== 'admin') {
        flash('error', 'Acesso restrito a administradores.');
        redirect('index.php');
    }
    return $user;
}

/* ---------------------------------------------------------------------------
 * Conexões MySQL externas
 * ------------------------------------------------------------------------- */

function find_connection(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM connections WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

/**
 * Reaponta relatórios de uma conexão para outra sem apagar as consultas SQL.
 *
 * mode=replace  — troca a origem pela destino só nos relatórios que usam a origem
 * mode=exclusive — todos os relatórios passam a usar somente a conexão de destino
 *
 * @return array{reports: int, links_added: int, links_removed: int}
 */
function reassign_reports_connection(int $fromId, int $toId, string $mode = 'replace'): array
{
    if ($fromId === $toId && $mode !== 'exclusive') {
        throw new InvalidArgumentException('Escolha uma conexão de destino diferente da origem.');
    }
    if (!find_connection($toId)) {
        throw new InvalidArgumentException('Conexão de destino não encontrada.');
    }
    if ($mode === 'replace' && !find_connection($fromId)) {
        throw new InvalidArgumentException('Conexão de origem não encontrada.');
    }
    if (!in_array($mode, ['replace', 'exclusive'], true)) {
        throw new InvalidArgumentException('Modo de troca inválido.');
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $reportsTouched = 0;
        $linksAdded = 0;
        $linksRemoved = 0;

        if ($mode === 'exclusive') {
            $reportIds = array_map('intval', $pdo->query('SELECT id FROM reports')->fetchAll(PDO::FETCH_COLUMN));
            $reportsTouched = count($reportIds);
            $linksRemoved = (int) $pdo->exec('DELETE FROM report_connections');
            $ins = $pdo->prepare('INSERT INTO report_connections (report_id, connection_id) VALUES (?, ?)');
            foreach ($reportIds as $rid) {
                $ins->execute([$rid, $toId]);
                $linksAdded++;
            }
            $pdo->prepare('UPDATE reports SET connection_id = ?, updated_at = datetime(\'now\',\'localtime\')')->execute([$toId]);
        } else {
            $stmt = $pdo->prepare(
                'SELECT DISTINCT r.id
                 FROM reports r
                 LEFT JOIN report_connections rc ON rc.report_id = r.id
                 WHERE r.connection_id = ? OR rc.connection_id = ?'
            );
            $stmt->execute([$fromId, $fromId]);
            $reportIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
            $reportsTouched = count($reportIds);

            $hasTo = $pdo->prepare('SELECT 1 FROM report_connections WHERE report_id = ? AND connection_id = ?');
            $ins = $pdo->prepare('INSERT INTO report_connections (report_id, connection_id) VALUES (?, ?)');
            $del = $pdo->prepare('DELETE FROM report_connections WHERE report_id = ? AND connection_id = ?');
            $updPrimary = $pdo->prepare(
                'UPDATE reports SET connection_id = ?, updated_at = datetime(\'now\',\'localtime\') WHERE id = ? AND connection_id = ?'
            );

            foreach ($reportIds as $rid) {
                $hasTo->execute([$rid, $toId]);
                if (!$hasTo->fetchColumn()) {
                    $ins->execute([$rid, $toId]);
                    $linksAdded++;
                }
                $del->execute([$rid, $fromId]);
                $linksRemoved += $del->rowCount();
                $updPrimary->execute([$toId, $rid, $fromId]);
            }
        }

        // Mix Fiscal: acompanha a troca se estava na conexão de origem
        try {
            if ($mode === 'exclusive') {
                $pdo->prepare('UPDATE mix_fiscal_config SET connection_id = ? WHERE id = 1 AND connection_id IS NOT NULL')
                    ->execute([$toId]);
            } elseif ($fromId > 0) {
                $pdo->prepare('UPDATE mix_fiscal_config SET connection_id = ? WHERE id = 1 AND connection_id = ?')
                    ->execute([$toId, $fromId]);
            }
        } catch (Throwable) {
            // tabela pode não existir ainda
        }

        $pdo->commit();
        return [
            'reports' => $reportsTouched,
            'links_added' => $linksAdded,
            'links_removed' => $linksRemoved,
        ];
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function mysql_pdo(array $conn): PDO
{
    $dsn = sprintf('mysql:host=%s;port=%d', $conn['host'], (int) ($conn['port'] ?: 3306));
    if (($conn['database_name'] ?? '') !== '') {
        $dsn .= ';dbname=' . $conn['database_name'];
    }
    $dsn .= ';charset=' . (($conn['charset'] ?? '') ?: 'utf8mb4');

    $password = array_key_exists('password', $conn) ? (string) $conn['password'] : decrypt_secret((string) ($conn['password_enc'] ?? ''));

    return new PDO($dsn, (string) $conn['username'], $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 5,
        PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
    ]);
}

/* ---------------------------------------------------------------------------
 * SQL dos relatórios
 * ------------------------------------------------------------------------- */

function sql_strip_comments(string $sql): string
{
    $sql = preg_replace('~/\*.*?\*/~s', ' ', $sql) ?? $sql;
    return preg_replace('~(--\s|#)[^\n]*~', ' ', $sql) ?? $sql;
}

function sql_strip_strings(string $sql): string
{
    return preg_replace('/\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*"|`[^`]*`/s', "''", $sql) ?? $sql;
}

function sql_clean(string $sql): string
{
    return rtrim(trim($sql), "; \t\n\r");
}

function sql_validate(string $sql): ?string
{
    $sql = sql_clean($sql);
    if ($sql === '') {
        return 'Informe a consulta SQL.';
    }
    $bare = trim(sql_strip_strings(sql_strip_comments($sql)));
    if (str_contains($bare, ';')) {
        return 'Use apenas uma instrução SQL por relatório.';
    }
    if (!preg_match('/^(select|with|show|describe|desc|explain)\b/i', $bare)) {
        return 'Somente consultas de leitura são permitidas (SELECT, WITH, SHOW, DESCRIBE, EXPLAIN).';
    }
    if (preg_match('/\b(insert|update|delete|drop|alter|create|truncate|grant|revoke|rename|call|handler|lock|unlock|into\s+outfile|into\s+dumpfile)\b/i', $bare, $m)) {
        return 'Comando não permitido em relatórios: ' . strtoupper($m[1]) . '.';
    }
    return null;
}

function sql_params(string $sql): array
{
    $bare = sql_strip_strings(sql_strip_comments($sql));
    preg_match_all('/(?<![:\w]):([a-zA-Z_]\w*)/', $bare, $m);
    return array_values(array_unique($m[1]));
}

function param_label(string $name): string
{
    return ucfirst(str_replace('_', ' ', $name));
}

function param_input_type(string $name): string
{
    return preg_match('/(^|_)(data|date|dt|dia)(_|$)/i', $name) ? 'date' : 'text';
}

function param_default(string $name): string
{
    if (param_input_type($name) !== 'date') {
        return '';
    }
    if (preg_match('/(^|_)(inicio|inicial|ini|de)(_|$)/i', $name)) {
        return date('Y-m-01');
    }
    if (preg_match('/(^|_)(fim|final|ate)(_|$)/i', $name)) {
        return date('Y-m-d');
    }
    return '';
}

/*
 * Macros no SQL:
 *   {{empresas}}                         lista de códigos de empresa do banco
 *   {{status_os}}                        filtro TRIM(StatusOS) IN (...) ou 1=1
 *   {{categorias}}                       filtro CodCategoria IN (...) ou 1=1
 *   {{secoes}} {{grupos}} {{subgrupos}} {{marcas}}  filtros de produto (texto)
 *   {{fornecedores}}                     filtro CodigoFornecedor IN (...) ou 1=1
 *   {{produto_facet}}                    1=1 se algum filtro de produto ativo; senão 1=0
 *   {{nome|Rótulo A=expr A|Rótulo B=expr B}}  campo de escolha
 */
define('SQL_MACRO_RE', '/\{\{\s*([a-zA-Z_]\w*)\s*(?:\|([^}]*))?\}\}/');
define('SQL_LIST_MACROS', [
    'empresas', 'status_os', 'categorias', 'periodo', 'data_periodo',
    'secoes', 'grupos', 'subgrupos', 'marcas', 'fornecedores', 'produto_facet',
]);

function sql_choices(string $sql): array
{
    preg_match_all(SQL_MACRO_RE, $sql, $matches, PREG_SET_ORDER);
    $choices = [];
    foreach ($matches as $m) {
        if (in_array($m[1], SQL_LIST_MACROS, true) || empty($m[2]) || isset($choices[$m[1]])) {
            continue;
        }
        $options = [];
        foreach (explode('|', $m[2]) as $opt) {
            [$label, $expr] = array_pad(explode('=', $opt, 2), 2, null);
            $label = trim($label);
            $options[$label] = trim($expr ?? $label);
        }
        $choices[$m[1]] = $options;
    }
    return $choices;
}

function sql_uses_empresas(string $sql): bool
{
    return (bool) preg_match('/\{\{\s*empresas\s*\}\}/', $sql);
}

function sql_quote_strings(array $values): string
{
    if (!$values) {
        return "''";
    }
    return implode(',', array_map(static fn ($v) => "'" . str_replace(["\\", "'"], ["\\\\", "''"], (string) $v) . "'", $values));
}

function sql_in_trim_column(string $expr, array $values): string
{
    return $values
        ? 'IFNULL(TRIM(' . $expr . '), \'\') IN (' . sql_quote_strings($values) . ')'
        : '1=1';
}

function sql_expand(string $sql, array $selected, ?array $empresaCodes, array $facets = []): string
{
    $choices = sql_choices($sql);
    $statusOs = $facets['status_os'] ?? [];
    $categorias = $facets['categorias'] ?? [];
    $secoes = $facets['secoes'] ?? [];
    $grupos = $facets['grupos'] ?? [];
    $subgrupos = $facets['subgrupos'] ?? [];
    $marcas = $facets['marcas'] ?? [];
    $fornecedores = $facets['fornecedores'] ?? [];
    $hasProdutoFacet = $secoes || $grupos || $subgrupos || $marcas;

    return preg_replace_callback(SQL_MACRO_RE, static function (array $m) use (
        $choices, $selected, $empresaCodes, $statusOs, $categorias,
        $secoes, $grupos, $subgrupos, $marcas, $fornecedores, $hasProdutoFacet
    ): string {
        return match ($m[1]) {
            'empresas' => ($codes = array_map('intval', $empresaCodes ?? [])) ? implode(',', $codes) : 'NULL',
            'status_os' => $statusOs
                ? 'TRIM(IFNULL(vendas.StatusOS, \'\')) IN (' . sql_quote_strings($statusOs) . ')'
                : '1=1',
            'categorias' => $categorias
                ? 'vendas.CodCategoria IN (' . implode(',', array_map('intval', $categorias)) . ')'
                : '1=1',
            'secoes' => sql_in_trim_column('p.Secao', $secoes),
            'grupos' => sql_in_trim_column('p.Grupo', $grupos),
            'subgrupos' => sql_in_trim_column('p.SubGrupo', $subgrupos),
            'marcas' => sql_in_trim_column('p.Fabricante', $marcas),
            'fornecedores' => $fornecedores
                ? 'entradas.CodigoFornecedor IN (' . implode(',', array_map('intval', $fornecedores)) . ')'
                : '1=1',
            'produto_facet' => $hasProdutoFacet ? '1=1' : '1=0',
            default => (static function () use ($m, $choices, $selected): string {
                $options = $choices[$m[1]] ?? null;
                if (!$options) {
                    throw new InvalidArgumentException('O campo {{' . $m[1] . '}} não tem opções definidas.');
                }
                $label = $selected[$m[1]] ?? null;
                return $label !== null && isset($options[$label]) ? $options[$label] : reset($options);
            })(),
        };
    }, $sql) ?? $sql;
}

/**
 * @return array{columns: string[], rows: array<int, array<int, mixed>>, truncated: bool, time_ms: float}
 */
function run_query(array $conn, string $sql, array $params = [], int $limit = 0): array
{
    $pdo = mysql_pdo($conn);
    try {
        $pdo->exec('SET SESSION TRANSACTION READ ONLY');
    } catch (Throwable) {
        // servidores antigos não suportam; a validação do SQL continua valendo
    }

    $sql = sql_clean($sql);
    $start = microtime(true);
    $stmt = $pdo->prepare($sql);
    foreach (sql_params($sql) as $name) {
        $value = $params[$name] ?? null;
        $stmt->bindValue(':' . $name, $value === '' ? null : $value);
    }
    $stmt->execute();

    $columns = [];
    for ($i = 0; $i < $stmt->columnCount(); $i++) {
        $meta = $stmt->getColumnMeta($i);
        $columns[] = $meta['name'] ?? ('col' . ($i + 1));
    }

    $rows = [];
    $truncated = false;
    while (($row = $stmt->fetch(PDO::FETCH_NUM)) !== false) {
        if ($limit > 0 && count($rows) >= $limit) {
            $truncated = true;
            break;
        }
        $rows[] = $row;
    }

    return [
        'columns' => $columns,
        'rows' => $rows,
        'truncated' => $truncated,
        'time_ms' => round((microtime(true) - $start) * 1000, 1),
    ];
}

/* ---------------------------------------------------------------------------
 * Empresas unificadas (agrupadas por CNPJ entre todos os bancos)
 * ------------------------------------------------------------------------- */

function cnpj_digits(?string $cnpj): string
{
    return preg_replace('/\D/', '', (string) $cnpj) ?? '';
}

function format_cnpj(string $cnpj): string
{
    $d = cnpj_digits($cnpj);
    return strlen($d) === 14
        ? sprintf('%s.%s.%s/%s-%s', substr($d, 0, 2), substr($d, 2, 3), substr($d, 5, 3), substr($d, 8, 4), substr($d, 12, 2))
        : $cnpj;
}

/** Lê a tabela `empresas` do banco e vincula cada código a uma empresa unificada pelo CNPJ. */
function sync_companies(array $conn): int
{
    $pdo = mysql_pdo($conn);
    $rows = $pdo->query('SELECT Codigo, RazaoSocial, NomeFantasia, CNPJ FROM empresas ORDER BY Codigo')->fetchAll();

    $db = db();
    $findSource = $db->prepare('SELECT company_id FROM company_sources WHERE connection_id = ? AND empresa_codigo = ?');
    $findCompany = $db->prepare("SELECT id FROM companies WHERE cnpj = ? AND cnpj <> '' LIMIT 1");
    $insertCompany = $db->prepare('INSERT INTO companies (cnpj, name) VALUES (?, ?)');
    $upsertSource = $db->prepare('INSERT INTO company_sources (connection_id, empresa_codigo, company_id, razao_social, nome_fantasia, cnpj)
        VALUES (:connection_id, :codigo, :company_id, :razao, :fantasia, :cnpj)
        ON CONFLICT (connection_id, empresa_codigo) DO UPDATE SET razao_social = excluded.razao_social,
            nome_fantasia = excluded.nome_fantasia, cnpj = excluded.cnpj');

    $db->beginTransaction();
    foreach ($rows as $r) {
        $cnpj = cnpj_digits($r['CNPJ']);
        $razao = trim((string) $r['RazaoSocial']);
        $fantasia = trim((string) $r['NomeFantasia']);

        $findSource->execute([$conn['id'], $r['Codigo']]);
        $companyId = $findSource->fetchColumn();

        if (!$companyId && $cnpj !== '') {
            $findCompany->execute([$cnpj]);
            $companyId = $findCompany->fetchColumn();
        }
        if (!$companyId) {
            $name = $razao ?: $fantasia ?: ('Empresa ' . $r['Codigo']);
            if (strlen($cnpj) === 14 && substr($cnpj, 8, 4) !== '0001') {
                $name .= ' - FILIAL ' . substr($cnpj, 8, 4);
            }
            $insertCompany->execute([$cnpj, $name]);
            $companyId = $db->lastInsertId();
        }

        $upsertSource->execute([
            'connection_id' => $conn['id'], 'codigo' => $r['Codigo'], 'company_id' => $companyId,
            'razao' => $razao, 'fantasia' => $fantasia, 'cnpj' => $cnpj,
        ]);
    }
    $db->commit();
    return count($rows);
}

/** @return array<int, array<int, array{id: int, name: string}>> [connection_id][codigo] */
function company_map(): array
{
    $map = [];
    $rows = db()->query('SELECT s.connection_id, s.empresa_codigo, c.id, c.name FROM company_sources s JOIN companies c ON c.id = s.company_id');
    foreach ($rows as $r) {
        $map[(int) $r['connection_id']][(int) $r['empresa_codigo']] = ['id' => (int) $r['id'], 'name' => $r['name']];
    }
    return $map;
}

function companies_for_connections(array $connectionIds): array
{
    if (!$connectionIds) {
        return [];
    }
    $in = implode(',', array_map('intval', $connectionIds));
    return db()->query("SELECT DISTINCT c.id, c.name FROM companies c JOIN company_sources s ON s.company_id = c.id
                        WHERE s.connection_id IN ($in) ORDER BY c.name COLLATE NOCASE")->fetchAll(PDO::FETCH_KEY_PAIR);
}

/* ---------------------------------------------------------------------------
 * Execução de relatórios em um ou vários bancos
 * ------------------------------------------------------------------------- */

function report_connection_ids(int $reportId): array
{
    $stmt = db()->prepare('SELECT rc.connection_id FROM report_connections rc JOIN connections c ON c.id = rc.connection_id
                           WHERE rc.report_id = ? ORDER BY c.name COLLATE NOCASE');
    $stmt->execute([$reportId]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

/* ---------------------------------------------------------------------------
 * Filtro de período: o relatório define os campos de data disponíveis e o SQL usa
 *   {{periodo}}       => (campo >= :data_inicio AND campo < :data_fim + 1 dia)
 *   {{data_periodo}}  => o campo de data escolhido (para exibir como coluna)
 * ------------------------------------------------------------------------- */

/** @return array<string, string> rótulo => expressão SQL */
function parse_date_fields(string $json): array
{
    $fields = [];
    foreach ((array) json_decode($json, true) as $item) {
        $label = trim((string) ($item['label'] ?? ''));
        $expr = trim((string) ($item['expr'] ?? ''));
        if ($label !== '' && $expr !== '') {
            $fields[$label] = $expr;
        }
    }
    return $fields;
}

function encode_date_fields(array $fields): string
{
    $list = [];
    foreach ($fields as $label => $expr) {
        $list[] = ['label' => $label, 'expr' => $expr];
    }
    return $list ? json_encode($list, JSON_UNESCAPED_UNICODE) : '';
}

function sql_uses_period(string $sql): bool
{
    return (bool) preg_match('/\{\{\s*(periodo|data_periodo)\s*\}\}/', $sql);
}

function sql_apply_period(string $sql, array $fields, ?string $label): string
{
    if (!$fields) {
        if (sql_uses_period($sql)) {
            throw new InvalidArgumentException('O SQL usa {{periodo}}, mas nenhum campo de data foi definido no filtro de período.');
        }
        return $sql;
    }
    $expr = $fields[$label ?? ''] ?? reset($fields);
    return preg_replace_callback('/\{\{\s*(periodo|data_periodo)\s*\}\}/', static fn (array $m) => $m[1] === 'periodo'
        ? "(({$expr}) >= :data_inicio AND ({$expr}) < DATE_ADD(:data_fim, INTERVAL 1 DAY))"
        : "({$expr})", $sql) ?? $sql;
}

/** Procura colunas DATE/DATETIME/TIMESTAMP nas tabelas citadas em FROM/JOIN do SQL. */
function suggest_date_fields(array $conn, string $sql): array
{
    $reserved = ['on', 'where', 'inner', 'left', 'right', 'join', 'group', 'order', 'limit', 'cross', 'natural', 'using', 'having', 'union', 'straight_join', 'outer'];
    preg_match_all('/\b(?:from|join)\s+`?([a-zA-Z_][\w$]*)`?(?:\s+(?:as\s+)?`?([a-zA-Z_]\w*)`?)?/i', sql_strip_comments($sql), $matches, PREG_SET_ORDER);

    $aliases = [];
    foreach ($matches as $m) {
        $table = strtolower($m[1]);
        $alias = isset($m[2]) && !in_array(strtolower($m[2]), $reserved, true) ? $m[2] : $m[1];
        $aliases[$table][] = $alias;
    }
    if (!$aliases) {
        return [];
    }

    $pdo = mysql_pdo($conn);
    $in = implode(',', array_fill(0, count($aliases), '?'));
    $stmt = $pdo->prepare("SELECT LOWER(table_name) AS t, column_name AS c, data_type AS type FROM information_schema.columns
                           WHERE table_schema = DATABASE() AND LOWER(table_name) IN ($in) AND data_type IN ('date', 'datetime', 'timestamp')
                           ORDER BY table_name, ordinal_position");
    $stmt->execute(array_keys($aliases));

    $suggestions = [];
    foreach ($stmt->fetchAll() as $col) {
        foreach (array_unique($aliases[$col['t']] ?? []) as $alias) {
            $human = trim(preg_replace('/(?<=[a-z])(?=[A-Z])|_/', ' ', $col['c']) ?? $col['c']);
            $suggestions[] = [
                'label' => ucfirst($human) . (strtolower($alias) !== $col['t'] ? " ({$alias})" : ''),
                'expr' => "{$alias}.{$col['c']}",
                'type' => $col['type'],
            ];
        }
    }
    return $suggestions;
}

/** Interpreta os filtros vindos da URL (p, c, b, e, so=status OS, cat=categorias, tab). */
function report_request(array $report, array $query, ?string $sqlOverride = null): array
{
    $dateFields = parse_date_fields((string) ($report['date_fields'] ?? ''));
    $period = null;
    if ($dateFields) {
        $selected = (string) ($query['c']['periodo'] ?? '');
        $period = isset($dateFields[$selected]) ? $selected : (string) array_key_first($dateFields);
    }
    $baseSql = $sqlOverride ?? $report['sql_query'];
    $sql = sql_apply_period($baseSql, $dateFields, $period);
    $allConnections = report_connection_ids((int) $report['id']);

    $connectionIds = $allConnections;
    if (!empty($query['b'])) {
        $connectionIds = array_values(array_intersect($allConnections, array_map('intval', (array) $query['b'])));
    }

    $params = [];
    foreach (sql_params(sql_expand_all_options($sql)) as $name) {
        $params[$name] = trim((string) ($query['p'][$name] ?? param_default($name)));
    }

    $choices = [];
    foreach (sql_choices($sql) as $name => $options) {
        $selected = (string) ($query['c'][$name] ?? '');
        $choices[$name] = isset($options[$selected]) ? $selected : (string) array_key_first($options);
    }

    $companyIds = !empty($query['e']) ? array_values(array_map('intval', (array) $query['e'])) : null;
    if ($period !== null) {
        $choices['periodo'] = $period;
    }

    $statusOs = array_values(array_filter(array_map(static fn ($v) => trim((string) $v), (array) ($query['so'] ?? [])), static fn ($v) => $v !== ''));
    $categorias = array_values(array_filter(array_map('intval', (array) ($query['cat'] ?? []))));
    $secoes = array_values(array_filter(array_map(static fn ($v) => trim((string) $v), (array) ($query['sec'] ?? [])), static fn ($v) => $v !== ''));
    $grupos = array_values(array_filter(array_map(static fn ($v) => trim((string) $v), (array) ($query['grp'] ?? [])), static fn ($v) => $v !== ''));
    $subgrupos = array_values(array_filter(array_map(static fn ($v) => trim((string) $v), (array) ($query['sub'] ?? [])), static fn ($v) => $v !== ''));
    $marcas = array_values(array_filter(array_map(static fn ($v) => trim((string) $v), (array) ($query['mar'] ?? [])), static fn ($v) => $v !== ''));
    $fornecedores = array_values(array_filter(array_map('intval', (array) ($query['forn'] ?? []))));

    return [
        'sql' => $sql,
        'date_fields' => $dateFields,
        'period' => $period,
        'all_connections' => $allConnections,
        'connections' => $connectionIds,
        'params' => $params,
        'choices' => $choices,
        'companies' => $companyIds,
        'status_os' => $statusOs,
        'categorias' => $categorias,
        'secoes' => $secoes,
        'grupos' => $grupos,
        'subgrupos' => $subgrupos,
        'marcas' => $marcas,
        'fornecedores' => $fornecedores,
        'tab' => (string) ($query['tab'] ?? ''),
        'uses_status_os' => (bool) preg_match('/\{\{\s*status_os\s*\}\}/', $baseSql),
        'uses_categorias' => (bool) preg_match('/\{\{\s*categorias\s*\}\}/', $baseSql),
        'uses_produto_facets' => (bool) preg_match('/\{\{\s*(secoes|grupos|subgrupos|marcas)\s*\}\}/', $baseSql),
        'uses_fornecedores' => (bool) preg_match('/\{\{\s*fornecedores\s*\}\}/', $baseSql),
    ];
}

/** SQL com todas as opções das escolhas visíveis, para detectar parâmetros e validar. */
function sql_expand_all_options(string $sql): string
{
    return preg_replace_callback(SQL_MACRO_RE, static function (array $m): string {
        return match ($m[1]) {
            'empresas' => '0',
            'status_os', 'categorias', 'secoes', 'grupos', 'subgrupos', 'marcas', 'fornecedores' => '1=1',
            'produto_facet' => '1=0',
            'periodo', 'data_periodo' => ' CURRENT_DATE ',
            default => ' ' . str_replace('|', ' ', $m[2] ?? '') . ' ',
        };
    }, $sql) ?? $sql;
}

function report_tabs(int $reportId): array
{
    $stmt = db()->prepare('SELECT * FROM report_tabs WHERE report_id = ? ORDER BY sort_order, id');
    $stmt->execute([$reportId]);
    return $stmt->fetchAll();
}

function report_tab(int $reportId, string $slug): ?array
{
    $stmt = db()->prepare('SELECT * FROM report_tabs WHERE report_id = ? AND slug = ?');
    $stmt->execute([$reportId, $slug]);
    return $stmt->fetch() ?: null;
}

/**
 * Resolve o relatório “pai” apenas para atalhos de suíte
 * (ex.: \"Ordens de Serviço – Serviços\" → Ordens de Serviço).
 * Relatórios independentes da mesma categoria não são redirecionados.
 */
function report_suite_parent(array $report): array
{
    if (report_tabs((int) $report['id'])) {
        return $report;
    }
    $stmt = db()->prepare("SELECT r.* FROM reports r
        WHERE r.id <> ? AND r.category = ?
          AND EXISTS (SELECT 1 FROM report_tabs t WHERE t.report_id = r.id)
          AND (
            LOWER(?) LIKE LOWER(r.title) || ' – %'
            OR LOWER(?) LIKE LOWER(r.title) || ' - %'
            OR LOWER(?) LIKE LOWER(r.title) || ' · %'
          )
        ORDER BY r.id LIMIT 1");
    $title = (string) $report['title'];
    $stmt->execute([(int) $report['id'], $report['category'], $title, $title, $title]);
    return $stmt->fetch() ?: $report;
}

function os_filter_options(array $connectionIds): array
{
    $status = [];
    $categorias = [];
    foreach ($connectionIds as $cid) {
        $conn = find_connection((int) $cid);
        if (!$conn) {
            continue;
        }
        try {
            $pdo = mysql_pdo($conn);
            foreach ($pdo->query("SELECT DISTINCT TRIM(StatusOS) AS s FROM vendas WHERE Tipo = 'OS' AND Status <> 'X' AND TRIM(IFNULL(StatusOS,'')) <> '' ORDER BY 1") as $row) {
                $status[$row['s']] = true;
            }
            foreach ($pdo->query('SELECT ID, Nome FROM categoriasos ORDER BY Nome') as $row) {
                $id = (int) $row['ID'];
                if (!isset($categorias[$id])) {
                    $categorias[$id] = trim((string) $row['Nome']);
                }
            }
        } catch (Throwable) {
            // banco sem as tabelas: ignora
        }
    }
    ksort($status, SORT_NATURAL | SORT_FLAG_CASE);
    asort($categorias, SORT_NATURAL | SORT_FLAG_CASE);
    return [
        'status_os' => array_keys($status),
        'categorias' => $categorias,
    ];
}

/** Opções de seção/grupo/subgrupo/marca fabricante a partir dos produtos. */
function produto_filter_options(array $connectionIds): array
{
    $secoes = [];
    $grupos = [];
    $subgrupos = [];
    $marcas = [];
    foreach ($connectionIds as $cid) {
        $conn = find_connection((int) $cid);
        if (!$conn) {
            continue;
        }
        try {
            $pdo = mysql_pdo($conn);
            foreach ($pdo->query("SELECT DISTINCT TRIM(Secao) AS v FROM produtos WHERE TRIM(IFNULL(Secao,'')) <> '' ORDER BY 1") as $row) {
                $secoes[$row['v']] = true;
            }
            foreach ($pdo->query("SELECT DISTINCT TRIM(Grupo) AS v FROM produtos WHERE TRIM(IFNULL(Grupo,'')) <> '' ORDER BY 1") as $row) {
                $grupos[$row['v']] = true;
            }
            foreach ($pdo->query("SELECT DISTINCT TRIM(SubGrupo) AS v FROM produtos WHERE TRIM(IFNULL(SubGrupo,'')) <> '' ORDER BY 1") as $row) {
                $subgrupos[$row['v']] = true;
            }
            foreach ($pdo->query("SELECT DISTINCT TRIM(Fabricante) AS v FROM produtos WHERE TRIM(IFNULL(Fabricante,'')) <> '' ORDER BY 1") as $row) {
                $marcas[$row['v']] = true;
            }
        } catch (Throwable) {
            // ignora banco sem colunas
        }
    }
    $keys = static fn (array $set) => array_keys($set);
    $sort = static function (array $vals): array {
        sort($vals, SORT_NATURAL | SORT_FLAG_CASE);
        return $vals;
    };
    return [
        'secoes' => $sort($keys($secoes)),
        'grupos' => $sort($keys($grupos)),
        'subgrupos' => $sort($keys($subgrupos)),
        'marcas' => $sort($keys($marcas)),
    ];
}

/** Opções de fornecedor a partir das entradas (código => razão). */
function fornecedor_filter_options(array $connectionIds): array
{
    $map = [];
    foreach ($connectionIds as $cid) {
        $conn = find_connection((int) $cid);
        if (!$conn) {
            continue;
        }
        try {
            $pdo = mysql_pdo($conn);
            $sql = "SELECT CodigoFornecedor AS codigo,
                           MAX(TRIM(IFNULL(RazaoFornecedor, ''))) AS razao
                    FROM entradas
                    WHERE Cancelado IS NULL
                      AND CodigoFornecedor IS NOT NULL
                      AND CodigoFornecedor <> 0
                    GROUP BY CodigoFornecedor
                    ORDER BY razao, codigo";
            foreach ($pdo->query($sql) as $row) {
                $code = (int) $row['codigo'];
                if ($code <= 0) {
                    continue;
                }
                $razao = trim((string) ($row['razao'] ?? ''));
                if ($razao === '') {
                    $razao = '#' . $code;
                }
                if (!isset($map[$code]) || strlen($razao) > strlen($map[$code])) {
                    $map[$code] = $razao;
                }
            }
        } catch (Throwable) {
            // ignora banco sem tabela
        }
    }
    asort($map, SORT_NATURAL | SORT_FLAG_CASE);
    return $map;
}

function report_query_string(int $reportId, array $request, ?string $tab = null): string
{
    return http_build_query([
        'id' => $reportId,
        'tab' => $tab ?: ($request['tab'] ?? null),
        'p' => $request['params'],
        'c' => $request['choices'],
        'b' => $request['connections'] === $request['all_connections'] ? [] : $request['connections'],
        'e' => $request['companies'] ?? [],
        'so' => $request['status_os'] ?? [],
        'cat' => $request['categorias'] ?? [],
        'sec' => $request['secoes'] ?? [],
        'grp' => $request['grupos'] ?? [],
        'sub' => $request['subgrupos'] ?? [],
        'mar' => $request['marcas'] ?? [],
        'forn' => $request['fornecedores'] ?? [],
    ]);
}

/**
 * Executa o SQL em cada banco selecionado e junta tudo numa única tabela,
 * com as colunas "Banco" e "Empresa unificada" na frente.
 */
function run_report(string $sql, array $request, int $limitPerConnection = 0): array
{
    $map = company_map();
    $usesEmpresas = sql_uses_empresas($sql);
    $companyIds = $request['companies'];

    $baseColumns = null;
    $empresaIdx = null;
    $rows = [];
    $sources = [];
    $truncated = false;
    $start = microtime(true);

    foreach ($request['connections'] as $connectionId) {
        $conn = find_connection($connectionId);
        if (!$conn) {
            continue;
        }
        $source = ['id' => $connectionId, 'name' => $conn['name'], 'rows' => 0, 'time_ms' => 0, 'error' => null, 'skipped' => null, 'truncated' => false];

        try {
            if (!isset($map[$connectionId])) {
                try {
                    sync_companies($conn);
                    $map = company_map();
                } catch (Throwable) {
                    // banco sem tabela de empresas: segue sem unificação
                }
            }

            $codes = null;
            if ($usesEmpresas) {
                $codes = [];
                foreach ($map[$connectionId] ?? [] as $code => $company) {
                    if ($companyIds === null || in_array($company['id'], $companyIds, true)) {
                        $codes[] = $code;
                    }
                }
                if (!$codes) {
                    $source['skipped'] = 'Nenhuma das empresas selecionadas pertence a este banco.';
                    $sources[] = $source;
                    continue;
                }
            }

            $result = run_query(
                $conn,
                sql_expand($sql, $request['choices'], $codes, [
                    'status_os' => $request['status_os'] ?? [],
                    'categorias' => $request['categorias'] ?? [],
                    'secoes' => $request['secoes'] ?? [],
                    'grupos' => $request['grupos'] ?? [],
                    'subgrupos' => $request['subgrupos'] ?? [],
                    'marcas' => $request['marcas'] ?? [],
                    'fornecedores' => $request['fornecedores'] ?? [],
                ]),
                $request['params'],
                $limitPerConnection
            );
            $source['time_ms'] = $result['time_ms'];
            $source['truncated'] = $result['truncated'];
            $truncated = $truncated || $result['truncated'];

            if ($baseColumns === null) {
                $baseColumns = $result['columns'];
                foreach ($baseColumns as $i => $col) {
                    if (strcasecmp($col, 'Empresa') === 0) {
                        $empresaIdx = $i;
                        break;
                    }
                }
            }

            $remap = null;
            if ($result['columns'] !== $baseColumns) {
                $positions = array_flip($result['columns']);
                $remap = array_map(static fn ($col) => $positions[$col] ?? null, $baseColumns);
            }

            foreach ($result['rows'] as $row) {
                if ($remap !== null) {
                    $row = array_map(static fn ($pos) => $pos === null ? null : $row[$pos], $remap);
                }
                $unified = null;
                if ($empresaIdx !== null) {
                    $code = (int) $row[$empresaIdx];
                    $company = $map[$connectionId][$code] ?? null;
                    if ($companyIds !== null && (!$company || !in_array($company['id'], $companyIds, true))) {
                        continue;
                    }
                    $unified = $company['name'] ?? ('Empresa ' . $code . ' (' . $conn['name'] . ')');
                }
                $rows[] = $empresaIdx !== null ? [$conn['name'], $unified, ...$row] : [$conn['name'], ...$row];
                $source['rows']++;
            }
        } catch (Throwable $e) {
            $source['error'] = preg_replace('/^SQLSTATE\[\w+\]:?\s*/', '', $e->getMessage());
        }
        $sources[] = $source;
    }

    $columns = $baseColumns ?? [];
    $columns = $empresaIdx !== null ? ['Banco', 'Empresa unificada', ...$columns] : ['Banco', ...$columns];

    return [
        'columns' => $columns,
        'rows' => $rows,
        'sources' => $sources,
        'truncated' => $truncated,
        'has_company' => $empresaIdx !== null,
        'time_ms' => round((microtime(true) - $start) * 1000, 1),
    ];
}
}
