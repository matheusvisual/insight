<?php
/**
 * Consultor IA (Anthropic Claude) — leitura dos relatórios existentes.
 * Não executa SQL livre: só relatórios cadastrados, com limite de linhas.
 */

const CONSULTOR_MAX_ROWS = 150;
const CONSULTOR_MAX_TOOL_ROUNDS = 6;
const CONSULTOR_DEFAULT_MODEL = 'claude-sonnet-4-5';

function consultor_ensure_schema(): void
{
    $pdo = db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS consultor_config (
        id INTEGER PRIMARY KEY CHECK (id = 1),
        enabled INTEGER NOT NULL DEFAULT 0,
        api_key_enc TEXT NOT NULL DEFAULT '',
        model TEXT NOT NULL DEFAULT 'claude-sonnet-4-5',
        updated_at TEXT,
        updated_by INTEGER
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS consultor_threads (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL,
        title TEXT NOT NULL DEFAULT 'Consulta',
        created_at TEXT NOT NULL DEFAULT (datetime('now','localtime')),
        updated_at TEXT NOT NULL DEFAULT (datetime('now','localtime'))
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS consultor_messages (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        thread_id INTEGER NOT NULL,
        role TEXT NOT NULL,
        content TEXT NOT NULL DEFAULT '',
        artifacts TEXT NOT NULL DEFAULT '',
        created_at TEXT NOT NULL DEFAULT (datetime('now','localtime'))
    )");
    $exists = (int) $pdo->query('SELECT COUNT(*) FROM consultor_config WHERE id = 1')->fetchColumn();
    if ($exists === 0) {
        $pdo->exec("INSERT INTO consultor_config (id, enabled, model) VALUES (1, 0, 'claude-sonnet-4-5')");
    }
}

function consultor_config(): array
{
    consultor_ensure_schema();
    $row = db()->query('SELECT * FROM consultor_config WHERE id = 1')->fetch(PDO::FETCH_ASSOC) ?: [];
    return [
        'enabled' => (int) ($row['enabled'] ?? 0) === 1,
        'api_key_enc' => (string) ($row['api_key_enc'] ?? ''),
        'model' => trim((string) ($row['model'] ?? '')) ?: CONSULTOR_DEFAULT_MODEL,
        'has_api_key' => ((string) ($row['api_key_enc'] ?? '')) !== '',
        'updated_at' => $row['updated_at'] ?? null,
    ];
}

function consultor_api_key(?array $config = null): string
{
    $config ??= consultor_config();
    $enc = (string) ($config['api_key_enc'] ?? '');
    return $enc !== '' ? decrypt_secret($enc) : '';
}

function consultor_save_config(array $data, ?int $userId = null): array
{
    consultor_ensure_schema();
    $current = consultor_config();
    $apiKey = trim((string) ($data['api_key'] ?? ''));
    $apiKeyEnc = $current['api_key_enc'];
    if ($apiKey !== '') {
        $apiKeyEnc = encrypt_secret($apiKey);
    } elseif (!empty($data['clear_api_key'])) {
        $apiKeyEnc = '';
    }
    $enabled = !empty($data['enabled']) ? 1 : 0;
    $model = trim((string) ($data['model'] ?? $current['model'])) ?: CONSULTOR_DEFAULT_MODEL;

    db()->prepare("UPDATE consultor_config SET
        enabled = :enabled,
        api_key_enc = :api_key_enc,
        model = :model,
        updated_at = datetime('now','localtime'),
        updated_by = :uid
        WHERE id = 1")->execute([
        'enabled' => $enabled,
        'api_key_enc' => $apiKeyEnc,
        'model' => $model,
        'uid' => $userId,
    ]);
    return consultor_config();
}

function consultor_system_prompt(): string
{
    return <<<'TXT'
Você é o Consultor Insight — especialista em administração, estratégia comercial e finanças para empresas brasileiras (ERP/varejo/atacado/indústria leve).

Objetivo: ajudar o gestor a melhorar a empresa com base em dados reais do Insight (relatórios MyCommerce).

Regras:
1. Use as ferramentas para consultar dados antes de afirmar números. Não invente métricas.
2. Só leitura: nunca peça ou sugira alterar o banco, excluir dados ou executar SQL livre.
3. Responda em português do Brasil, objetivo e acionável (diagnóstico → evidência → recomendação).
4. Quando fizer sentido, peça para a interface montar gráfico ou planilha via artefatos estruturados no texto final.
5. Contextualize período, conexão e limitações (amostra limitada de linhas).
6. Foque em: margem, ticket, curva ABC, receitas×despesas, inadimplência, eficiência de estoque, mix, vendedores e clientes.
7. Se faltar relatório ou dado, diga o que falta e como obter no Insight.

Formato de resposta ao usuário:
- Resumo executivo (3–6 linhas)
- Achados com números
- Recomendações priorizadas (curto/médio prazo)

Quando houver dados tabulares úteis, ao final inclua um ou mais blocos:

```insight-table
{"title":"Título","columns":["Col1","Col2"],"rows":[["a",1],["b",2]]}
```

```insight-chart
{"title":"Título","type":"bar","labels":["A","B"],"datasets":[{"label":"Valor","data":[10,20]}]}
```

Tipos de gráfico: bar, line, doughnut, pie. Use no máximo 2 artefatos por resposta.
TXT;
}

/**
 * @return list<array<string,mixed>>
 */
function consultor_tools_schema(): array
{
    return [
        [
            'name' => 'listar_relatorios',
            'description' => 'Lista relatórios disponíveis no Insight (id, título, categoria, abas).',
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'categoria' => [
                        'type' => 'string',
                        'description' => 'Filtrar por categoria (ex.: Vendas, Financeiro). Vazio = todos.',
                    ],
                ],
            ],
        ],
        [
            'name' => 'listar_conexoes',
            'description' => 'Lista conexões/bancos disponíveis (id e nome).',
            'input_schema' => [
                'type' => 'object',
                'properties' => (object) [],
            ],
        ],
        [
            'name' => 'consultar_relatorio',
            'description' => 'Executa um relatório existente (somente leitura) e devolve colunas + linhas (amostra).',
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'report_id' => ['type' => 'integer', 'description' => 'ID do relatório'],
                    'tab' => ['type' => 'string', 'description' => 'Slug da aba (opcional)'],
                    'data_inicio' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                    'data_fim' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                    'connection_ids' => [
                        'type' => 'array',
                        'items' => ['type' => 'integer'],
                        'description' => 'IDs de conexão; vazio = todas do relatório',
                    ],
                    'periodo_label' => [
                        'type' => 'string',
                        'description' => 'Rótulo do campo de período do relatório, se houver escolha',
                    ],
                    'limit' => [
                        'type' => 'integer',
                        'description' => 'Máximo de linhas (até 150)',
                    ],
                ],
                'required' => ['report_id', 'data_inicio', 'data_fim'],
            ],
        ],
    ];
}

function consultor_tool_listar_relatorios(array $input): array
{
    $cat = trim((string) ($input['categoria'] ?? ''));
    $sql = 'SELECT r.id, r.title, r.category, r.description, r.package_key
            FROM reports r ORDER BY r.category COLLATE NOCASE, r.title COLLATE NOCASE';
    $rows = db()->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    $out = [];
    foreach ($rows as $r) {
        if ($cat !== '' && mb_stripos((string) $r['category'], $cat) === false) {
            continue;
        }
        $tabs = report_tabs((int) $r['id']);
        $out[] = [
            'id' => (int) $r['id'],
            'titulo' => $r['title'],
            'categoria' => $r['category'],
            'descricao' => mb_substr((string) ($r['description'] ?? ''), 0, 180),
            'abas' => array_map(static fn ($t) => [
                'slug' => $t['slug'],
                'title' => $t['title'],
            ], $tabs),
        ];
    }
    return ['ok' => true, 'total' => count($out), 'relatorios' => $out];
}

function consultor_tool_listar_conexoes(): array
{
    $rows = db()->query('SELECT id, name, sistema FROM connections ORDER BY name COLLATE NOCASE')->fetchAll(PDO::FETCH_ASSOC);
    return [
        'ok' => true,
        'conexoes' => array_map(static fn ($c) => [
            'id' => (int) $c['id'],
            'nome' => $c['name'],
            'sistema' => $c['sistema'] ?? '',
        ], $rows),
    ];
}

function consultor_tool_consultar_relatorio(array $input): array
{
    $id = (int) ($input['report_id'] ?? 0);
    $stmt = db()->prepare('SELECT * FROM reports WHERE id = ?');
    $stmt->execute([$id]);
    $report = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$report) {
        return ['ok' => false, 'error' => 'Relatório não encontrado.'];
    }

    $tabSlug = trim((string) ($input['tab'] ?? ''));
    $tabSql = null;
    if ($tabSlug !== '') {
        $tab = report_tab($id, $tabSlug);
        if (!$tab) {
            return ['ok' => false, 'error' => 'Aba não encontrada.'];
        }
        $tabSql = $tab['sql_query'];
    }

    $inicio = trim((string) ($input['data_inicio'] ?? ''));
    $fim = trim((string) ($input['data_fim'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $inicio) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fim)) {
        return ['ok' => false, 'error' => 'Informe data_inicio e data_fim em YYYY-MM-DD.'];
    }

    $cids = [];
    if (!empty($input['connection_ids']) && is_array($input['connection_ids'])) {
        $cids = array_values(array_filter(array_map('intval', $input['connection_ids'])));
    }

    $query = [
        'p' => ['data_inicio' => $inicio, 'data_fim' => $fim],
        'c' => [],
        'b' => $cids,
    ];
    $periodoLabel = trim((string) ($input['periodo_label'] ?? ''));
    if ($periodoLabel !== '') {
        $query['c']['periodo'] = $periodoLabel;
    }
    if ($tabSlug !== '') {
        $query['tab'] = $tabSlug;
    }

    try {
        $request = report_request($report, $query, $tabSql);
        $limit = min(CONSULTOR_MAX_ROWS, max(20, (int) ($input['limit'] ?? CONSULTOR_MAX_ROWS)));
        $result = run_report($request['sql'], $request, $limit);
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => $e->getMessage()];
    }

    $cols = $result['columns'] ?? [];
    $rows = $result['rows'] ?? [];
    // Remove flags internas Exibe*
    $keep = [];
    foreach ($cols as $i => $name) {
        if (preg_match('/^Exibe/i', (string) $name)) {
            continue;
        }
        $keep[] = $i;
    }
    $columns = array_map(static fn ($i) => $cols[$i], $keep);
    $slimRows = array_map(static function ($r) use ($keep) {
        return array_map(static fn ($i) => $r[$i] ?? null, $keep);
    }, $rows);

    $errors = [];
    foreach ($result['sources'] ?? [] as $s) {
        if (!empty($s['error'])) {
            $errors[] = ($s['name'] ?? 'banco') . ': ' . $s['error'];
        }
    }

    return [
        'ok' => true,
        'report_id' => $id,
        'titulo' => $report['title'],
        'tab' => $tabSlug,
        'periodo' => [$inicio, $fim],
        'columns' => $columns,
        'rows' => $slimRows,
        'row_count' => count($slimRows),
        'truncated' => count($slimRows) >= CONSULTOR_MAX_ROWS,
        'time_ms' => $result['time_ms'] ?? null,
        'errors' => $errors,
    ];
}

function consultor_dispatch_tool(string $name, array $input): array
{
    return match ($name) {
        'listar_relatorios' => consultor_tool_listar_relatorios($input),
        'listar_conexoes' => consultor_tool_listar_conexoes(),
        'consultar_relatorio' => consultor_tool_consultar_relatorio($input),
        default => ['ok' => false, 'error' => 'Ferramenta desconhecida: ' . $name],
    };
}

/**
 * @return array{ok:bool,status?:int,body?:mixed,raw?:string,error?:string}
 */
function consultor_http_claude(array $payload, string $apiKey, int $timeout = 120): array
{
    $url = 'https://api.anthropic.com/v1/messages';
    $headers = [
        'Content-Type: application/json',
        'x-api-key: ' . $apiKey,
        'anthropic-version: 2023-06-01',
    ];
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return ['ok' => false, 'error' => 'Falha ao montar JSON da requisição.'];
    }

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => $json,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $raw = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($err !== '') {
            return ['ok' => false, 'status' => $status, 'raw' => $raw, 'error' => $err];
        }
    } else {
        $ctx = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => implode("\r\n", $headers),
                'content' => $json,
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

    $body = json_decode($raw, true);
    $ok = $status >= 200 && $status < 300;
    return [
        'ok' => $ok,
        'status' => $status,
        'body' => $body,
        'raw' => $raw,
        'error' => $ok ? null : (is_array($body) ? ($body['error']['message'] ?? $raw) : $raw),
    ];
}

function consultor_extract_text(array $contentBlocks): string
{
    $parts = [];
    foreach ($contentBlocks as $block) {
        if (($block['type'] ?? '') === 'text') {
            $parts[] = (string) ($block['text'] ?? '');
        }
    }
    return trim(implode("\n", $parts));
}

/**
 * Extrai blocos JSON de artefato opcionais da resposta do modelo.
 * Formato: ```insight-chart ... ``` ou ```insight-table ... ```
 *
 * @return array{text:string,artifacts:list<array<string,mixed>>}
 */
function consultor_parse_artifacts(string $text): array
{
    $artifacts = [];
    $clean = preg_replace_callback(
        '/```insight-(chart|table)\s*([\s\S]*?)```/i',
        static function (array $m) use (&$artifacts): string {
            $type = strtolower($m[1]);
            $json = json_decode(trim($m[2]), true);
            if (is_array($json)) {
                $artifacts[] = ['type' => $type, 'data' => $json];
            }
            return '';
        },
        $text
    );
    return ['text' => trim((string) $clean), 'artifacts' => $artifacts];
}

/**
 * @param list<array{role:string,content:string}> $history
 * @param array<string,mixed>|null $reportContext Contexto do relatório aberto (id, title, tab, query, filters)
 * @return array{ok:bool,reply?:string,artifacts?:list,usage?:array,error?:string,tool_trace?:list}
 */
function consultor_chat(array $history, string $userMessage, ?array $reportContext = null): array
{
    $config = consultor_config();
    if (!$config['enabled']) {
        return ['ok' => false, 'error' => 'Consultor desativado. Ative em Configurações do Consultor.'];
    }
    $apiKey = consultor_api_key($config);
    if ($apiKey === '') {
        return ['ok' => false, 'error' => 'Configure a chave API da Anthropic (admin).'];
    }

    $system = consultor_system_prompt();
    if ($reportContext && !empty($reportContext['id'])) {
        $rid = (int) $reportContext['id'];
        $title = (string) ($reportContext['title'] ?? '');
        $tab = (string) ($reportContext['tab'] ?? '');
        $cat = (string) ($reportContext['category'] ?? '');
        $filters = $reportContext['filters'] ?? [];
        $filtersTxt = is_array($filters) ? implode(' · ', array_map('strval', $filters)) : '';
        $query = is_array($reportContext['query'] ?? null) ? $reportContext['query'] : [];
        $p = is_array($query['p'] ?? null) ? $query['p'] : [];
        $inicio = (string) ($p['data_inicio'] ?? '');
        $fim = (string) ($p['data_fim'] ?? '');
        $periodoLabel = (string) (($query['c']['periodo'] ?? '') ?: '');
        $cids = is_array($query['b'] ?? null) ? array_values(array_map('intval', $query['b'])) : [];
        $system .= "\n\nCONTEXTO DO RELATÓRIO ABERTO (prioridade máxima):\n"
            . "- report_id={$rid}\n"
            . "- título={$title}\n"
            . "- categoria={$cat}\n"
            . "- aba={$tab}\n"
            . "- filtros da tela: {$filtersTxt}\n"
            . "- data_inicio={$inicio} data_fim={$fim} periodo_label={$periodoLabel}\n"
            . '- connection_ids=' . json_encode($cids, JSON_UNESCAPED_UNICODE) . "\n"
            . "Ao responder, foque neste relatório. Prefira a tool consultar_relatorio com este report_id, "
            . "a aba atual (se houver), as datas e conexões acima. Só use outros relatórios se o usuário pedir comparação.";
    }

    $messages = [];
    foreach ($history as $h) {
        $role = ($h['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
        $content = trim((string) ($h['content'] ?? ''));
        if ($content === '') {
            continue;
        }
        $messages[] = ['role' => $role, 'content' => $content];
    }
    $messages[] = ['role' => 'user', 'content' => $userMessage];

    $toolTrace = [];
    $rounds = 0;
    $usageTotal = ['input_tokens' => 0, 'output_tokens' => 0];

    while ($rounds < CONSULTOR_MAX_TOOL_ROUNDS) {
        $rounds++;
        $payload = [
            'model' => $config['model'],
            'max_tokens' => 4096,
            'system' => $system,
            'tools' => consultor_tools_schema(),
            'messages' => $messages,
        ];
        $res = consultor_http_claude($payload, $apiKey);
        if (!$res['ok']) {
            return ['ok' => false, 'error' => $res['error'] ?? 'Falha na API Anthropic.', 'tool_trace' => $toolTrace];
        }
        $body = is_array($res['body']) ? $res['body'] : [];
        $usage = $body['usage'] ?? [];
        $usageTotal['input_tokens'] += (int) ($usage['input_tokens'] ?? 0);
        $usageTotal['output_tokens'] += (int) ($usage['output_tokens'] ?? 0);

        $content = $body['content'] ?? [];
        if (!is_array($content)) {
            return ['ok' => false, 'error' => 'Resposta inválida da Anthropic.', 'tool_trace' => $toolTrace];
        }

        $stop = (string) ($body['stop_reason'] ?? '');
        $toolUses = array_values(array_filter($content, static fn ($b) => ($b['type'] ?? '') === 'tool_use'));

        if ($toolUses && $stop === 'tool_use') {
            $messages[] = ['role' => 'assistant', 'content' => $content];
            $toolResults = [];
            foreach ($toolUses as $tu) {
                $name = (string) ($tu['name'] ?? '');
                $toolInput = is_array($tu['input'] ?? null) ? $tu['input'] : [];
                $toolId = (string) ($tu['id'] ?? '');
                $result = consultor_dispatch_tool($name, $toolInput);
                $toolTrace[] = ['tool' => $name, 'input' => $toolInput, 'ok' => !empty($result['ok'])];
                $toolResults[] = [
                    'type' => 'tool_result',
                    'tool_use_id' => $toolId,
                    'content' => json_encode($result, JSON_UNESCAPED_UNICODE),
                ];
            }
            $messages[] = ['role' => 'user', 'content' => $toolResults];
            continue;
        }

        $text = consultor_extract_text($content);
        $parsed = consultor_parse_artifacts($text);
        return [
            'ok' => true,
            'reply' => $parsed['text'] !== '' ? $parsed['text'] : $text,
            'artifacts' => $parsed['artifacts'],
            'usage' => $usageTotal,
            'tool_trace' => $toolTrace,
            'model' => $config['model'],
        ];
    }

    return ['ok' => false, 'error' => 'Limite de consultas internas atingido. Reformule a pergunta.', 'tool_trace' => $toolTrace];
}

function consultor_test_api(): array
{
    $config = consultor_config();
    $apiKey = consultor_api_key($config);
    if ($apiKey === '') {
        return ['ok' => false, 'error' => 'Informe a chave API.'];
    }
    $res = consultor_http_claude([
        'model' => $config['model'],
        'max_tokens' => 64,
        'messages' => [
            ['role' => 'user', 'content' => 'Responda só: OK'],
        ],
    ], $apiKey, 45);
    if (!$res['ok']) {
        return ['ok' => false, 'error' => $res['error'] ?? 'Falha no teste.', 'status' => $res['status'] ?? 0];
    }
    $text = consultor_extract_text($res['body']['content'] ?? []);
    return ['ok' => true, 'reply' => $text, 'model' => $config['model']];
}

function consultor_create_thread(int $userId, string $title = 'Nova consulta'): int
{
    consultor_ensure_schema();
    db()->prepare('INSERT INTO consultor_threads (user_id, title) VALUES (?, ?)')->execute([$userId, mb_substr($title, 0, 120)]);
    return (int) db()->lastInsertId();
}

function consultor_save_message(int $threadId, string $role, string $content, array $artifacts = []): void
{
    consultor_ensure_schema();
    db()->prepare('INSERT INTO consultor_messages (thread_id, role, content, artifacts) VALUES (?, ?, ?, ?)')
        ->execute([$threadId, $role, $content, json_encode($artifacts, JSON_UNESCAPED_UNICODE)]);
    db()->prepare("UPDATE consultor_threads SET updated_at = datetime('now','localtime') WHERE id = ?")->execute([$threadId]);
}

function consultor_thread_messages(int $threadId, int $userId): array
{
    consultor_ensure_schema();
    $st = db()->prepare('SELECT id FROM consultor_threads WHERE id = ? AND user_id = ?');
    $st->execute([$threadId, $userId]);
    if (!$st->fetchColumn()) {
        return [];
    }
    $st = db()->prepare('SELECT role, content, artifacts, created_at FROM consultor_messages WHERE thread_id = ? ORDER BY id');
    $st->execute([$threadId]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    return array_map(static function ($r) {
        $arts = json_decode((string) ($r['artifacts'] ?? ''), true);
        return [
            'role' => $r['role'],
            'content' => $r['content'],
            'artifacts' => is_array($arts) ? $arts : [],
            'created_at' => $r['created_at'],
        ];
    }, $rows);
}
