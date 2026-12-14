<?php
require __DIR__ . '/app/bootstrap.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Método não permitido.'], 405);
}
if (!csrf_valid($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    json_response(['ok' => false, 'error' => 'Sessão expirada. Recarregue a página.'], 419);
}

$input = json_decode((string) file_get_contents('php://input'), true) ?: [];
$action = $_GET['action'] ?? '';

function api_admin(): void
{
    if (!is_admin()) {
        json_response(['ok' => false, 'error' => 'Acesso restrito a administradores.'], 403);
    }
}

function friendly_db_error(Throwable $e): string
{
    $msg = $e->getMessage();
    return match (true) {
        str_contains($msg, '[2002]') => 'Não foi possível alcançar o servidor. Verifique host, porta e firewall.',
        str_contains($msg, '[1045]') => 'Usuário ou senha do banco inválidos.',
        str_contains($msg, '[1049]') => 'Banco de dados não encontrado.',
        default => preg_replace('/^SQLSTATE\[\w+\]:?\s*/', '', $msg) ?? $msg,
    };
}

try {
    switch ($action) {
        case 'test_connection':
            api_admin();
            $id = (int) ($input['id'] ?? 0);
            $saved = $id > 0 ? find_connection($id) : null;

            if (isset($input['host'])) {
                $conn = [
                    'host' => trim((string) $input['host']),
                    'port' => (int) ($input['port'] ?? 3306),
                    'database_name' => trim((string) ($input['database_name'] ?? '')),
                    'username' => trim((string) ($input['username'] ?? '')),
                    'charset' => (string) ($input['charset'] ?? 'utf8mb4'),
                ];
                $password = (string) ($input['password'] ?? '');
                $conn['password'] = ($password === '' && $saved) ? decrypt_secret($saved['password_enc']) : $password;
            } elseif ($saved) {
                $conn = $saved;
            } else {
                json_response(['ok' => false, 'error' => 'Conexão não encontrada.'], 404);
            }

            $start = microtime(true);
            $pdo = mysql_pdo($conn);
            $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
            $databases = $pdo->query('SHOW DATABASES')->fetchAll(PDO::FETCH_COLUMN);
            $databases = array_values(array_diff($databases, ['information_schema', 'performance_schema', 'mysql', 'sys']));

            json_response([
                'ok' => true,
                'version' => $version,
                'databases' => $databases,
                'time_ms' => round((microtime(true) - $start) * 1000),
            ]);

        case 'preview':
            api_admin();
            $sql = (string) ($input['sql'] ?? '');
            if ($error = sql_validate($sql)) {
                json_response(['ok' => false, 'error' => $error], 422);
            }
            $connectionIds = array_values(array_filter(
                array_map('intval', (array) ($input['connections'] ?? [])),
                static fn (int $cid) => find_connection($cid) !== null
            ));
            if (!$connectionIds) {
                json_response(['ok' => false, 'error' => 'Selecione ao menos um banco de dados.'], 422);
            }
            $dateFields = parse_date_fields(json_encode($input['date_fields'] ?? []));
            foreach (array_keys($dateFields) as $label) {
                if ($error = sql_validate(sql_apply_period($sql, $dateFields, $label))) {
                    json_response(['ok' => false, 'error' => "Campo de data “{$label}”: {$error}"], 422);
                }
            }
            $sql = sql_apply_period($sql, $dateFields, null);
            $params = [];
            foreach (sql_params(sql_expand_all_options($sql)) as $name) {
                $value = trim((string) ($input['params'][$name] ?? ''));
                $params[$name] = $value !== '' ? $value : param_default($name);
            }
            $result = run_report(sql_clean($sql), [
                'connections' => $connectionIds,
                'params' => $params,
                'choices' => [],
                'companies' => null,
            ], REPORT_PREVIEW_LIMIT);
            json_response(['ok' => true] + $result);

        case 'date_columns':
            api_admin();
            $conn = find_connection((int) ($input['connection_id'] ?? 0));
            if (!$conn) {
                json_response(['ok' => false, 'error' => 'Marque ao menos um banco de dados.'], 422);
            }
            json_response(['ok' => true, 'fields' => suggest_date_fields($conn, (string) ($input['sql'] ?? ''))]);

        case 'sync_companies':
            api_admin();
            $total = 0;
            $errors = [];
            foreach (db()->query('SELECT * FROM connections')->fetchAll() as $conn) {
                try {
                    $total += sync_companies($conn);
                } catch (Throwable $e) {
                    $errors[] = $conn['name'] . ': ' . friendly_db_error($e);
                }
            }
            json_response(['ok' => true, 'total' => $total, 'errors' => $errors]);

        case 'mix_fiscal_save':
            api_admin();
            require_once __DIR__ . '/app/mix_fiscal.php';
            $cfg = mix_fiscal_save_config($input, (int) (current_user()['id'] ?? 0));
            json_response([
                'ok' => true,
                'config' => [
                    'enabled' => (int) $cfg['enabled'] === 1,
                    'methods' => $cfg['methods'],
                    'connection_id' => $cfg['connection_id'],
                    'sistema' => $cfg['sistema'],
                    'api_base_url' => $cfg['api_base_url'],
                    'has_api_key' => $cfg['api_key_enc'] !== '',
                    'cnpj_empresa' => $cfg['cnpj_empresa'],
                    'uf_entrada' => $cfg['uf_entrada'],
                    'uf_saida' => $cfg['uf_saida'],
                ],
            ]);

        case 'mix_fiscal_test_api':
            api_admin();
            require_once __DIR__ . '/app/mix_fiscal.php';
            $cfg = mix_fiscal_config();
            if (!empty($input['api_base_url'])) {
                $cfg['api_base_url'] = rtrim(trim((string) $input['api_base_url']), '/');
            }
            if (!empty($input['api_key'])) {
                $cfg['api_key_enc'] = encrypt_secret(trim((string) $input['api_key']));
            }
            $result = mix_fiscal_api_test($cfg);
            json_response($result + ['ok' => !empty($result['ok'])]);

        case 'mix_fiscal_db_status':
            require_once __DIR__ . '/app/mix_fiscal.php';
            $cid = (int) ($input['connection_id'] ?? 0) ?: null;
            json_response(mix_fiscal_db_status($cid));

        case 'mix_fiscal_divergencias':
        case 'mix_fiscal_confronto':
            require_once __DIR__ . '/app/mix_fiscal.php';
            $cid = (int) ($input['connection_id'] ?? 0) ?: null;
            $emp = (int) ($input['empresa_codigo'] ?? 0) ?: null;
            $limit = (int) ($input['limit'] ?? 80);
            $only = (string) ($input['somente_divergentes'] ?? '1');
            $filtro = (string) ($input['filtro'] ?? '');
            $busca = (string) ($input['busca'] ?? '');
            json_response(mix_fiscal_confronto($limit, $cid, $emp, $only, $filtro, $busca));

        case 'mix_fiscal_empresas':
            require_once __DIR__ . '/app/mix_fiscal.php';
            $cid = (int) ($input['connection_id'] ?? 0) ?: null;
            json_response(mix_fiscal_empresas($cid));

        case 'mix_fiscal_aplicar':
            require_once __DIR__ . '/app/mix_fiscal.php';
            $cid = (int) ($input['connection_id'] ?? 0) ?: null;
            $emp = (int) ($input['empresa_codigo'] ?? 0) ?: null;
            $codigos = $input['produtos'] ?? $input['codigos'] ?? [];
            if (!is_array($codigos)) {
                $codigos = [];
            }
            $campos = $input['campos'] ?? [];
            if (!is_array($campos)) {
                $campos = [];
            }
            $aplicarVazios = !empty($input['aplicar_vazios']);
            json_response(mix_fiscal_aplicar_correcao($codigos, $campos, $cid, $emp, current_user(), $aplicarVazios));

        case 'mix_fiscal_alteracoes':
            require_once __DIR__ . '/app/mix_fiscal.php';
            $cid = (int) ($input['connection_id'] ?? 0) ?: null;
            $emp = (int) ($input['empresa_codigo'] ?? 0) ?: null;
            $limit = (int) ($input['limit'] ?? 80);
            $desde = trim((string) ($input['desde'] ?? '')) ?: null;
            json_response(mix_fiscal_alteracoes_recentes($cid, $emp, $limit, $desde));

        case 'mix_fiscal_consulta':
            require_once __DIR__ . '/app/mix_fiscal.php';
            $cfg = mix_fiscal_config();
            if (!(int) $cfg['enabled']) {
                json_response(['ok' => false, 'error' => 'Integração Mix Fiscal desativada.'], 422);
            }
            if (!mix_fiscal_has_method($cfg, 'api')) {
                json_response(['ok' => false, 'error' => 'Método API não está ativo nesta integração.'], 422);
            }
            $tipo = (string) ($input['tipo'] ?? 'pis');
            $ean = trim((string) ($input['ean'] ?? ''));
            $descricao = trim((string) ($input['descricao'] ?? ''));
            $query = array_filter([
                'ean' => $ean !== '' ? $ean : null,
                'descricao' => $descricao !== '' ? $descricao : null,
                'cnpj_empresa' => $cfg['cnpj_empresa'] ?: null,
                'ufEntrada' => $cfg['uf_entrada'] ?: null,
                'ufSaida' => $cfg['uf_saida'] ?: null,
            ], static fn ($v) => $v !== null && $v !== '');
            $path = match ($tipo) {
                'icms' => '/consultas/produtos_mix/icms/v2',
                'cbs_ibs' => '/consultas/produtos_mix/cbs_ibs',
                default => '/consultas/produtos_mix/pis',
            };
            $res = mix_fiscal_api_request('GET', $path, $query, null, $cfg);
            json_response([
                'ok' => $res['ok'],
                'status' => $res['status'],
                'time_ms' => $res['time_ms'],
                'data' => $res['body'],
                'error' => $res['error'],
            ], $res['ok'] ? 200 : 200);

        case 'mix_fiscal_consulta_rapida':
            require_once __DIR__ . '/app/mix_fiscal.php';
            $cid = (int) ($input['connection_id'] ?? 0) ?: null;
            $emp = (int) ($input['empresa_codigo'] ?? 0) ?: null;
            $busca = trim((string) ($input['busca'] ?? $input['q'] ?? ''));
            json_response(mix_fiscal_consulta_rapida($busca, $cid, $emp));

        case 'mix_fiscal_imagens_buscar':
            require_once __DIR__ . '/app/mix_fiscal.php';
            $produtos = $input['produtos'] ?? [];
            if (!is_array($produtos)) {
                $produtos = [];
            }
            json_response(mix_fiscal_buscar_imagens_api($produtos));

        case 'mix_fiscal_imagens_importar':
            require_once __DIR__ . '/app/mix_fiscal.php';
            $cid = (int) ($input['connection_id'] ?? 0) ?: null;
            $itens = $input['itens'] ?? $input['produtos'] ?? [];
            if (!is_array($itens)) {
                $itens = [];
            }
            $substituir = !empty($input['substituir']);
            json_response(mix_fiscal_importar_imagens($itens, $cid, $substituir));

        case 'install_report_package':
            api_admin();
            require_once __DIR__ . '/app/report_packages.php';
            $cid = (int) ($input['connection_id'] ?? 0);
            $package = trim((string) ($input['package'] ?? 'mycommerce'));
            if ($cid <= 0) {
                json_response(['ok' => false, 'error' => 'Informe a conexão.'], 422);
            }
            json_response(install_report_package($package, $cid));

        case 'report_run':
            $id = (int) ($input['id'] ?? 0);
            $stmt = db()->prepare('SELECT * FROM reports WHERE id = ?');
            $stmt->execute([$id]);
            $report = $stmt->fetch();
            if (!$report) {
                json_response(['ok' => false, 'error' => 'Relatório não encontrado.'], 404);
            }
            $tabSlug = trim((string) ($input['tab'] ?? ''));
            $tabSql = null;
            if ($tabSlug !== '') {
                $tab = report_tab($id, $tabSlug);
                if (!$tab) {
                    json_response(['ok' => false, 'error' => 'Aba não encontrada.'], 404);
                }
                $tabSql = $tab['sql_query'];
            }
            $query = is_array($input['query'] ?? null) ? $input['query'] : [];
            if ($tabSlug !== '') {
                $query['tab'] = $tabSlug;
            }
            $request = report_request($report, $query, $tabSql);
            $limit = min(20000, max(100, (int) ($input['limit'] ?? REPORT_VIEW_LIMIT)));
            $result = run_report($request['sql'], $request, $limit);
            json_response([
                'ok' => true,
                'tab' => $tabSlug,
                'columns' => $result['columns'],
                'rows' => $result['rows'],
                'time_ms' => $result['time_ms'],
                'sources' => $result['sources'],
            ]);

        case 'consultor_config_save':
            api_admin();
            require_once __DIR__ . '/app/consultor.php';
            $cfg = consultor_save_config($input, (int) (current_user()['id'] ?? 0));
            json_response([
                'ok' => true,
                'config' => [
                    'enabled' => $cfg['enabled'],
                    'has_api_key' => $cfg['has_api_key'],
                    'model' => $cfg['model'],
                ],
            ]);

        case 'consultor_test':
            api_admin();
            require_once __DIR__ . '/app/consultor.php';
            if (!empty($input['api_key'])) {
                consultor_save_config([
                    'api_key' => $input['api_key'],
                    'enabled' => !empty($input['enabled']),
                    'model' => $input['model'] ?? null,
                ], (int) (current_user()['id'] ?? 0));
            }
            json_response(consultor_test_api());

        case 'consultor_chat':
            require_once __DIR__ . '/app/consultor.php';
            $msg = trim((string) ($input['message'] ?? ''));
            if ($msg === '') {
                json_response(['ok' => false, 'error' => 'Digite uma mensagem.'], 422);
            }
            $history = is_array($input['history'] ?? null) ? $input['history'] : [];
            $history = array_slice($history, -12);
            $cleanHistory = [];
            foreach ($history as $h) {
                if (!is_array($h)) {
                    continue;
                }
                $cleanHistory[] = [
                    'role' => (($h['role'] ?? '') === 'assistant') ? 'assistant' : 'user',
                    'content' => mb_substr(trim((string) ($h['content'] ?? '')), 0, 8000),
                ];
            }
            $uid = (int) (current_user()['id'] ?? 0);
            $threadId = (int) ($input['thread_id'] ?? 0);
            if ($threadId <= 0) {
                $threadId = consultor_create_thread($uid, mb_substr($msg, 0, 60));
            }
            $reportContext = is_array($input['report_context'] ?? null) ? $input['report_context'] : null;
            if ($reportContext) {
                $reportContext = [
                    'id' => (int) ($reportContext['id'] ?? 0),
                    'title' => mb_substr(trim((string) ($reportContext['title'] ?? '')), 0, 200),
                    'tab' => mb_substr(trim((string) ($reportContext['tab'] ?? '')), 0, 80),
                    'category' => mb_substr(trim((string) ($reportContext['category'] ?? '')), 0, 80),
                    'filters' => array_slice(array_values(array_map('strval', (array) ($reportContext['filters'] ?? []))), 0, 30),
                    'query' => is_array($reportContext['query'] ?? null) ? $reportContext['query'] : [],
                ];
                if ($reportContext['id'] <= 0) {
                    $reportContext = null;
                }
            }
            consultor_save_message($threadId, 'user', $msg);
            $result = consultor_chat($cleanHistory, $msg, $reportContext);
            if (!empty($result['ok'])) {
                consultor_save_message(
                    $threadId,
                    'assistant',
                    (string) ($result['reply'] ?? ''),
                    is_array($result['artifacts'] ?? null) ? $result['artifacts'] : []
                );
            }
            $result['thread_id'] = $threadId;
            json_response($result);

        case 'consulta_produto_buscar':
            require_once __DIR__ . '/app/consulta_produto.php';
            $busca = trim((string) ($input['busca'] ?? $input['q'] ?? ''));
            $cids = $input['connections'] ?? $input['b'] ?? null;
            if (is_array($cids)) {
                $cids = array_values(array_filter(array_map('intval', $cids)));
            } else {
                $cids = null;
            }
            $limit = (int) ($input['limit'] ?? 40);
            json_response(consulta_produto_search($busca, $cids, $limit));

        case 'consulta_produto_detalhe':
            require_once __DIR__ . '/app/consulta_produto.php';
            $cid = (int) ($input['connection_id'] ?? $input['c'] ?? 0);
            $codigo = (int) ($input['codigo'] ?? $input['produto'] ?? $input['p'] ?? 0);
            json_response(consulta_produto_detalhe($cid, $codigo));

        default:
            json_response(['ok' => false, 'error' => 'Ação inválida.'], 400);
    }
} catch (PDOException $e) {
    json_response(['ok' => false, 'error' => friendly_db_error($e)], 200);
} catch (Throwable $e) {
    json_response(['ok' => false, 'error' => $e->getMessage()], 500);
}
