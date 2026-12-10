<?php
/**
 * Mix Fiscal – integração API + banco (MyCommerce).
 * API: https://integracao.mixfiscal.com.br/v1 (X-API-Key)
 * BD: views mxf_vw_* (leitura ERP) + tmp mxf_tmp_* (ajustes Mix → ERP)
 */

const MIX_FISCAL_API_DEFAULT = 'https://integracao.mixfiscal.com.br/v1';

const MIX_FISCAL_DB_OBJECTS = [
    'mxf_vw_pis_cofins' => ['tipo' => 'view', 'label' => 'PIS/COFINS (visão)'],
    'mxf_vw_icms' => ['tipo' => 'view', 'label' => 'ICMS saída (visão)'],
    'mxf_vw_icms_entrada' => ['tipo' => 'view', 'label' => 'ICMS entrada (visão)'],
    'mxf_tmp_pis_cofins' => ['tipo' => 'tmp', 'label' => 'PIS/COFINS (ajustes)'],
    'mxf_tmp_icms_saida' => ['tipo' => 'tmp', 'label' => 'ICMS saída (ajustes)'],
    'mxf_tmp_icms_entrada' => ['tipo' => 'tmp', 'label' => 'ICMS entrada (ajustes)'],
];

function mix_fiscal_ensure_schema(): void
{
    $pdo = db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS mix_fiscal_config (
        id INTEGER PRIMARY KEY CHECK (id = 1),
        enabled INTEGER NOT NULL DEFAULT 0,
        methods TEXT NOT NULL DEFAULT 'database',
        connection_id INTEGER,
        empresa_codigo INTEGER,
        sistema TEXT NOT NULL DEFAULT 'mycommerce',
        api_base_url TEXT NOT NULL DEFAULT 'https://integracao.mixfiscal.com.br/v1',
        api_key_enc TEXT NOT NULL DEFAULT '',
        cnpj_empresa TEXT NOT NULL DEFAULT '',
        uf_entrada TEXT NOT NULL DEFAULT '',
        uf_saida TEXT NOT NULL DEFAULT '',
        updated_at TEXT NOT NULL DEFAULT (datetime('now','localtime')),
        updated_by INTEGER
    )");
    $cols = array_column($pdo->query('PRAGMA table_info(mix_fiscal_config)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!in_array('empresa_codigo', $cols, true)) {
        $pdo->exec('ALTER TABLE mix_fiscal_config ADD COLUMN empresa_codigo INTEGER');
    }
    $exists = (int) $pdo->query('SELECT COUNT(*) FROM mix_fiscal_config WHERE id = 1')->fetchColumn();
    if ($exists === 0) {
        $pdo->exec("INSERT INTO mix_fiscal_config (id, enabled, methods, sistema, api_base_url)
            VALUES (1, 0, 'database', 'mycommerce', 'https://integracao.mixfiscal.com.br/v1')");
    }
}

function mix_fiscal_config(): array
{
    mix_fiscal_ensure_schema();
    $row = db()->query('SELECT * FROM mix_fiscal_config WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
    return $row ?: [
        'id' => 1,
        'enabled' => 0,
        'methods' => 'database',
        'connection_id' => null,
        'empresa_codigo' => null,
        'sistema' => 'mycommerce',
        'api_base_url' => MIX_FISCAL_API_DEFAULT,
        'api_key_enc' => '',
        'cnpj_empresa' => '',
        'uf_entrada' => '',
        'uf_saida' => '',
    ];
}

function mix_fiscal_methods_list(string $methods): array
{
    return match ($methods) {
        'api' => ['api'],
        'database' => ['database'],
        'both' => ['api', 'database'],
        default => ['database'],
    };
}

function mix_fiscal_has_method(array $config, string $method): bool
{
    return in_array($method, mix_fiscal_methods_list((string) ($config['methods'] ?? 'database')), true);
}

/**
 * @param array<string, mixed> $data
 */
function mix_fiscal_save_config(array $data, ?int $userId = null): array
{
    mix_fiscal_ensure_schema();
    $current = mix_fiscal_config();

    $methods = (string) ($data['methods'] ?? $current['methods']);
    if (!in_array($methods, ['api', 'database', 'both'], true)) {
        $methods = 'database';
    }

    $apiKey = trim((string) ($data['api_key'] ?? ''));
    $apiKeyEnc = $current['api_key_enc'];
    if ($apiKey !== '') {
        $apiKeyEnc = encrypt_secret($apiKey);
    } elseif (!empty($data['clear_api_key'])) {
        $apiKeyEnc = '';
    }

    $payload = [
        'enabled' => !empty($data['enabled']) ? 1 : 0,
        'methods' => $methods,
        'connection_id' => ($cid = (int) ($data['connection_id'] ?? 0)) > 0 ? $cid : null,
        'empresa_codigo' => ($emp = (int) ($data['empresa_codigo'] ?? 0)) > 0 ? $emp : null,
        'sistema' => trim((string) ($data['sistema'] ?? 'mycommerce')) ?: 'mycommerce',
        'api_base_url' => rtrim(trim((string) ($data['api_base_url'] ?? MIX_FISCAL_API_DEFAULT)) ?: MIX_FISCAL_API_DEFAULT, '/'),
        'api_key_enc' => $apiKeyEnc,
        'cnpj_empresa' => preg_replace('/\D+/', '', (string) ($data['cnpj_empresa'] ?? '')) ?: '',
        'uf_entrada' => strtoupper(substr(trim((string) ($data['uf_entrada'] ?? '')), 0, 2)),
        'uf_saida' => strtoupper(substr(trim((string) ($data['uf_saida'] ?? '')), 0, 2)),
        'updated_by' => $userId,
    ];

    db()->prepare('UPDATE mix_fiscal_config SET
        enabled = :enabled,
        methods = :methods,
        connection_id = :connection_id,
        empresa_codigo = :empresa_codigo,
        sistema = :sistema,
        api_base_url = :api_base_url,
        api_key_enc = :api_key_enc,
        cnpj_empresa = :cnpj_empresa,
        uf_entrada = :uf_entrada,
        uf_saida = :uf_saida,
        updated_at = datetime(\'now\',\'localtime\'),
        updated_by = :updated_by
        WHERE id = 1')->execute($payload);

    return mix_fiscal_config();
}

function mix_fiscal_api_key(?array $config = null): string
{
    $config ??= mix_fiscal_config();
    $enc = (string) ($config['api_key_enc'] ?? '');
    return $enc !== '' ? decrypt_secret($enc) : '';
}

/**
 * @param array<string, scalar|null> $query
 * @return array{ok:bool,status:int,body:mixed,raw:string,time_ms:float,error?:string}
 */
function mix_fiscal_api_request(string $method, string $path, array $query = [], ?array $body = null, ?array $config = null): array
{
    $config ??= mix_fiscal_config();
    $base = rtrim((string) ($config['api_base_url'] ?: MIX_FISCAL_API_DEFAULT), '/');
    $url = $base . '/' . ltrim($path, '/');
    if ($query) {
        $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($query);
    }

    $apiKey = mix_fiscal_api_key($config);
    if ($apiKey === '') {
        return ['ok' => false, 'status' => 0, 'body' => null, 'raw' => '', 'time_ms' => 0, 'error' => 'Informe a API Key (X-API-Key) do Mix Fiscal.'];
    }

    $headers = [
        'Accept: application/json',
        'X-API-Key: ' . $apiKey,
    ];
    $payload = null;
    if ($body !== null) {
        $payload = json_encode($body, JSON_UNESCAPED_UNICODE);
        $headers[] = 'Content-Type: application/json';
    }

    $start = microtime(true);
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 45,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        if ($payload !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        }
        $raw = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $cerr = curl_error($ch);
        curl_close($ch);
        if ($cerr !== '') {
            return ['ok' => false, 'status' => $status, 'body' => null, 'raw' => $raw, 'time_ms' => round((microtime(true) - $start) * 1000, 1), 'error' => $cerr];
        }
    } else {
        $ctx = stream_context_create([
            'http' => [
                'method' => strtoupper($method),
                'header' => implode("\r\n", $headers),
                'content' => $payload ?? '',
                'timeout' => 45,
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
        'time_ms' => round((microtime(true) - $start) * 1000, 1),
        'error' => $ok ? null : (is_array($decoded) ? (string) ($decoded['message'] ?? $decoded['error'] ?? "HTTP {$status}") : "HTTP {$status}"),
    ];
}

/**
 * @return array{ok:bool,time_ms:float,error?:string,sample?:mixed}
 */
function mix_fiscal_api_test(?array $config = null): array
{
    $config ??= mix_fiscal_config();
    // Cenários é leve e autentica a chave
    $res = mix_fiscal_api_request('GET', '/cenarios', ['page' => 1], null, $config);
    if ($res['ok']) {
        return ['ok' => true, 'time_ms' => $res['time_ms'], 'sample' => $res['body']];
    }
    // Fallback: consulta PIS sem ean (pode 400, mas 401/403 = chave inválida)
    $res2 = mix_fiscal_api_request('GET', '/consultas/produtos_mix/pis', [], null, $config);
    if ($res2['status'] === 401 || $res2['status'] === 403) {
        return ['ok' => false, 'time_ms' => $res2['time_ms'], 'error' => 'API Key inválida ou sem permissão (' . $res2['status'] . ').'];
    }
    if ($res2['ok'] || in_array($res2['status'], [400, 422], true)) {
        return ['ok' => true, 'time_ms' => $res2['time_ms'], 'sample' => $res2['body']];
    }
    return ['ok' => false, 'time_ms' => $res['time_ms'], 'error' => $res['error'] ?: $res2['error'] ?: 'Falha ao contactar a API Mix Fiscal.'];
}

/**
 * @return array{ok:bool,objects:array<int,array<string,mixed>>,produtos?:int,error?:string,connection?:string}
 */
function mix_fiscal_db_status(?int $connectionId = null): array
{
    $config = mix_fiscal_config();
    $connectionId = $connectionId ?: (int) ($config['connection_id'] ?? 0);
    $conn = $connectionId ? find_connection($connectionId) : null;
    if (!$conn) {
        // fallback: primeira conexão
        $conn = db()->query('SELECT * FROM connections ORDER BY id LIMIT 1')->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    if (!$conn) {
        return ['ok' => false, 'objects' => [], 'error' => 'Nenhuma conexão MyCommerce selecionada.'];
    }

    try {
        $pdo = mysql_pdo($conn);
        $objects = [];
        foreach (MIX_FISCAL_DB_OBJECTS as $table => $meta) {
            try {
                $count = (int) $pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
                $objects[] = [
                    'name' => $table,
                    'label' => $meta['label'],
                    'tipo' => $meta['tipo'],
                    'exists' => true,
                    'rows' => $count,
                ];
            } catch (Throwable $e) {
                $objects[] = [
                    'name' => $table,
                    'label' => $meta['label'],
                    'tipo' => $meta['tipo'],
                    'exists' => false,
                    'rows' => 0,
                    'error' => $e->getMessage(),
                ];
            }
        }
        $produtos = (int) $pdo->query('SELECT COUNT(*) FROM produtos')->fetchColumn();
        return [
            'ok' => true,
            'objects' => $objects,
            'produtos' => $produtos,
            'connection' => $conn['name'],
            'connection_id' => (int) $conn['id'],
        ];
    } catch (Throwable $e) {
        return ['ok' => false, 'objects' => [], 'error' => $e->getMessage(), 'connection' => $conn['name'] ?? ''];
    }
}

/**
 * Empresas do MyCommerce com regime tributário (CRT / Simples).
 *
 * @return array{ok:bool,empresas:array<int,array<string,mixed>>,error?:string}
 */
function mix_fiscal_empresas(?int $connectionId = null): array
{
    $status = mix_fiscal_db_status($connectionId);
    if (!$status['ok']) {
        return ['ok' => false, 'empresas' => [], 'error' => $status['error'] ?? 'Falha no banco'];
    }
    $conn = find_connection((int) $status['connection_id']);
    if (!$conn) {
        return ['ok' => false, 'empresas' => [], 'error' => 'Conexão inválida'];
    }
    try {
        $pdo = mysql_pdo($conn);
        $rows = $pdo->query("SELECT Codigo, RazaoSocial, NomeFantasia, CNPJ,
            COALESCE(CRT, 0) AS CRT,
            COALESCE(RegimeFiscalSimples, 0) AS RegimeFiscalSimples,
            COALESCE(RegFisParaSimples, 0) AS RegFisParaSimples,
            COALESCE(RegimeEspecialTributacao, 0) AS RegimeEspecialTributacao,
            UPPER(TRIM(IFNULL(TipoLucro, ''))) AS TipoLucro
            FROM empresas ORDER BY Codigo")->fetchAll(PDO::FETCH_ASSOC);
        $empresas = array_map(static function (array $e): array {
            $regime = mix_fiscal_regime_from_empresa($e);
            return $e + $regime;
        }, $rows);
        return ['ok' => true, 'empresas' => $empresas, 'connection_id' => (int) $status['connection_id']];
    } catch (Throwable $e) {
        return ['ok' => false, 'empresas' => [], 'error' => $e->getMessage()];
    }
}

/**
 * @param array<string,mixed> $empresa
 * @return array{regime:string,regime_label:string,is_simples:bool,is_presumido:bool,is_real:bool,crt:int,tipo_lucro:string}
 */
function mix_fiscal_regime_from_empresa(array $empresa): array
{
    $crt = (int) ($empresa['CRT'] ?? 0);
    $tipoLucro = strtoupper(trim((string) ($empresa['TipoLucro'] ?? '')));
    $simplesFlag = (int) ($empresa['RegimeFiscalSimples'] ?? 0) === 1;
    $isSimples = $simplesFlag || in_array($crt, [1, 2], true);
    if ($isSimples) {
        $label = $crt === 2
            ? 'Simples Nacional (excesso sublimite)'
            : 'Simples Nacional';
        return [
            'regime' => 'simples',
            'regime_label' => $label,
            'is_simples' => true,
            'is_presumido' => false,
            'is_real' => false,
            'crt' => $crt,
            'tipo_lucro' => $tipoLucro,
        ];
    }
    // TipoLucro: LP = Lucro Presumido · LR = Lucro Real
    $isPresumido = $tipoLucro === 'LP' || $tipoLucro === 'P';
    $isReal = $tipoLucro === 'LR' || $tipoLucro === 'R';
    if (!$isPresumido && !$isReal) {
        // Sem TipoLucro: trata como presumido (campos *_LP são o padrão MyCommerce fora do Simples)
        $isPresumido = true;
    }
    if ($isPresumido) {
        return [
            'regime' => 'presumido',
            'regime_label' => 'Lucro Presumido',
            'is_simples' => false,
            'is_presumido' => true,
            'is_real' => false,
            'crt' => $crt,
            'tipo_lucro' => $tipoLucro ?: 'LP',
        ];
    }
    return [
        'regime' => 'real',
        'regime_label' => 'Lucro Real',
        'is_simples' => false,
        'is_presumido' => false,
        'is_real' => true,
        'crt' => $crt,
        'tipo_lucro' => $tipoLucro ?: 'LR',
    ];
}

/**
 * Confronto tributação do sistema (produtos) × Mix Fiscal (views),
 * respeitando o regime da empresa (Simples → CSOSN; Normal → ICMS alíquota/base).
 *
 * @return array{ok:bool,rows:array,total:int,resumo:array,regime:array,empresa?:array,filtro?:string,error?:string}
 */
function mix_fiscal_confronto(int $limit = 80, ?int $connectionId = null, ?int $empresaCodigo = null, string $somenteDivergentes = '1', string $filtro = '', string $busca = ''): array
{
    $config = mix_fiscal_config();
    $connectionId = $connectionId ?: (int) ($config['connection_id'] ?? 0) ?: null;
    $empresaCodigo = $empresaCodigo ?: (int) ($config['empresa_codigo'] ?? 0) ?: null;
    $filtro = strtolower(trim($filtro));
    $busca = trim($busca);
    if (mb_strlen($busca) > 80) {
        $busca = mb_substr($busca, 0, 80);
    }
    if (!in_array($filtro, ['', 'all', 'ncm', 'cest', 'pis', 'cofins', 'csosn', 'icms', 'ipi', 'reforma', 'cbs', 'ibs', 'is'], true)) {
        $filtro = '';
    }
    if ($filtro === 'all') {
        $filtro = '';
    }

    $empresas = mix_fiscal_empresas($connectionId);
    if (!$empresas['ok']) {
        return ['ok' => false, 'rows' => [], 'total' => 0, 'resumo' => [], 'regime' => [], 'error' => $empresas['error'] ?? ''];
    }
    $empresa = null;
    foreach ($empresas['empresas'] as $e) {
        if ($empresaCodigo && (int) $e['Codigo'] === (int) $empresaCodigo) {
            $empresa = $e;
            break;
        }
    }
    if (!$empresa) {
        $empresa = $empresas['empresas'][0] ?? null;
    }
    if (!$empresa) {
        return ['ok' => false, 'rows' => [], 'total' => 0, 'resumo' => [], 'regime' => [], 'error' => 'Nenhuma empresa encontrada.'];
    }

    $regime = mix_fiscal_regime_from_empresa($empresa);
    $conn = find_connection((int) ($empresas['connection_id'] ?? 0));
    if (!$conn) {
        return ['ok' => false, 'rows' => [], 'total' => 0, 'resumo' => [], 'regime' => $regime, 'error' => 'Conexão inválida'];
    }

    $limit = max(1, min(500, $limit));
    $onlyDiv = $somenteDivergentes !== '0';

    // Normalizações:
    // - NCM/CEST: remove pontos
    // - CSOSN: remove zeros à esquerda (0102 ≡ 102)
    // - Base ICMS sistema = % base; Mix sac_rbc = % redução → base Mix equiv. = 100 - rbc
    // - Simples: Cst_*_Simples / Aliq_*_Simples / CST_Simples / IPI
    // - Presumido: Cst_*_LP / Aliq_*_LP / CodigoCF / CBS/IBS/IS
    // - Real: CST_PIS / CST_COFINS / AliquotaICMS
    // - Reforma/CBS/IBS/IS: sistema via cbs/ibs/is_parametrizacao; Mix via API
    $isSimples = !empty($regime['is_simples']);
    $isPresumido = !empty($regime['is_presumido']);
    if ($isSimples) {
        $pisCstSys = "IFNULL(p.Cst_Pis_Simples, '')";
        $pisAlqSys = 'ROUND(COALESCE(p.Aliq_Pis_Simples, 0), 3)';
        $cofCstSys = "IFNULL(p.Cst_Cofins_Simples, '')";
        $cofAlqSys = 'ROUND(COALESCE(p.Aliq_Cofins_Simples, 0), 3)';
        $camposSistema = 'CST_Simples, Cst_Pis_Simples, Aliq_Pis_Simples, Cst_Cofins_Simples, Aliq_Cofins_Simples, Cst_IPI_Simples, IPI, AliquotaICMS, BaseCalculoICMS';
    } elseif ($isPresumido) {
        $pisCstSys = "IFNULL(p.Cst_Pis_LP, '')";
        $pisAlqSys = 'ROUND(COALESCE(p.Aliq_Pis_LP, 0), 3)';
        $cofCstSys = "IFNULL(p.Cst_Cofins_LP, '')";
        $cofAlqSys = 'ROUND(COALESCE(p.Aliq_Cofins_LP, 0), 3)';
        $camposSistema = 'Cst_Pis_LP, Aliq_Pis_LP, Cst_Cofins_LP, Aliq_Cofins_LP, AliquotaICMS, BaseCalculoICMS, CodigoCF, perfil fiscal CBS/IBS';
    } else {
        $pisCstSys = "IFNULL(p.CST_PIS, '')";
        $pisAlqSys = 'ROUND(COALESCE(p.Aliq_PIS, 0), 3)';
        $cofCstSys = "IFNULL(p.CST_COFINS, '')";
        $cofAlqSys = 'ROUND(COALESCE(p.Aliq_COFINS, 0), 3)';
        $camposSistema = 'CST_PIS, Aliq_PIS, CST_COFINS, Aliq_COFINS, AliquotaICMS, BaseCalculoICMS, CodigoCF, perfil fiscal CBS/IBS';
    }
    if ($isSimples) {
        $camposSistema .= ', perfil fiscal CBS/IBS';
    }

    $empCodigo = (int) ($empresa['Codigo'] ?? 0);

    // Reforma CBS/IBS via produtos_perfilfiscal + detalhes (1 linha por produto: menor COI)
    $sql = <<<SQL
SELECT
    p.Codigo AS codigo_produto,
    CAST(IFNULL(p.Descricao, '') AS CHAR) AS descricao,
    CAST(IFNULL(p.Referencia, '') AS CHAR) AS referencia,
    CAST(IFNULL(p.CodigoBarras, '') AS CHAR) AS codigo_barras,
    (SELECT img.Codigo FROM imgprodutos img
        WHERE img.CodigoProduto = p.Codigo
          AND IFNULL(img.Img_Excluida, 0) = 0
          AND img.Imagem IS NOT NULL
        ORDER BY COALESCE(img.ordem_imagem, img.Codigo) ASC
        LIMIT 1) AS imagem_sistema_id,
    REPLACE(IFNULL(p.NCM, ''), '.', '') AS ncm_sistema,
    IFNULL(v.ncm, '') AS ncm_mix,
    REPLACE(IFNULL(p.Cest, ''), '.', '') AS cest_sistema,
    REPLACE(IFNULL(i.cest, ''), '.', '') AS cest_mix,
    {$pisCstSys} AS pis_cst_sistema,
    IFNULL(v.pis_cst_s, '') AS pis_cst_mix,
    {$pisAlqSys} AS pis_alq_sistema,
    CASE
        WHEN IFNULL(v.pis_cst_s, '') = '' AND v.pis_alq_s IS NULL THEN NULL
        ELSE ROUND(COALESCE(v.pis_alq_s, 0), 3)
    END AS pis_alq_mix,
    {$cofCstSys} AS cofins_cst_sistema,
    IFNULL(v.cofins_cst_s, '') AS cofins_cst_mix,
    {$cofAlqSys} AS cofins_alq_sistema,
    CASE
        WHEN IFNULL(v.cofins_cst_s, '') = '' AND v.cofins_alq_s IS NULL THEN NULL
        ELSE ROUND(COALESCE(v.cofins_alq_s, 0), 3)
    END AS cofins_alq_mix,
    IFNULL(v.cod_natureza_receita, '') AS natureza_mix,
    IFNULL(p.CodNaturezaPis, '') AS natureza_sistema,
    TRIM(LEADING '0' FROM IFNULL(p.CST_Simples, '')) AS csosn_sistema,
    TRIM(LEADING '0' FROM IFNULL(i.sss_csosn, '')) AS csosn_mix,
    IFNULL(p.CST_Simples, '') AS csosn_sistema_raw,
    IFNULL(i.sss_csosn, '') AS csosn_mix_raw,
    IFNULL(i.sac_cst, '') AS icms_cst_mix,
    ROUND(COALESCE(p.AliquotaICMS, 0), 3) AS icms_alq_sistema,
    ROUND(COALESCE(i.sac_alq, 0), 3) AS icms_alq_mix,
    ROUND(COALESCE(p.BaseCalculoICMS, 0), 3) AS icms_base_sistema,
    ROUND(100 - COALESCE(i.sac_rbc, 0), 3) AS icms_base_mix,
    ROUND(COALESCE(i.sac_rbc, 0), 3) AS icms_rbc_mix,
    TRIM(LEADING '0' FROM IFNULL(p.Cst_IPI_Simples, IFNULL(p.CSt_IPI, ''))) AS ipi_cst_sistema,
    '' AS ipi_cst_mix,
    ROUND(COALESCE(p.IPI, 0), 3) AS ipi_alq_sistema,
    NULL AS ipi_alq_mix,
    IFNULL(p.CodigoCF, '') AS cf_sistema,
    '' AS cf_mix,
    CAST(IFNULL(p.SituacaoTributaria, '') AS CHAR) AS origem_sistema,
    IFNULL(i.sas_cst, '') AS icms_st_cst_mix,
    ROUND(COALESCE(i.sac_alqst, 0), 3) AS icms_alqst_mix,
    IFNULL(ppf.ppf_CodigoPerfilFiscal, 0) AS perfil_fiscal,
    IFNULL(pf.pf_Descricao, '') AS perfil_descricao,
    IFNULL(cbs.cbs_Sequencia, IFNULL(p.p_CodigoCBS, 0)) AS cbs_codigo_sistema,
    IFNULL(ibs.ibs_Sequencia, IFNULL(p.p_CodigoIBS, 0)) AS ibs_codigo_sistema,
    IFNULL(p.p_CodigoIS, 0) AS is_codigo_sistema,
    IFNULL(cst_cbs.cst_cbs_ibs_Codigo, IFNULL(cst_ibs.cst_cbs_ibs_Codigo, '')) AS reforma_cst_sistema,
    '' AS reforma_cst_mix,
    IFNULL(cbs.cbs_cClassTrib, '') AS cbs_cclass_sistema,
    '' AS cbs_cclass_mix,
    ROUND(COALESCE(cbs.cbs_pAliquotaNormal, 0), 4) AS cbs_alq_sistema,
    NULL AS cbs_alq_mix,
    ROUND(COALESCE(cbs.cbs_pReducao, 0), 4) AS cbs_rbc_sistema,
    NULL AS cbs_rbc_mix,
    IFNULL(ibs.ibs_cClassTrib, '') AS ibs_cclass_sistema,
    '' AS ibs_cclass_mix,
    ROUND(COALESCE(ibs.ibs_pAliquotaNormal, 0), 4) AS ibs_alq_sistema,
    NULL AS ibs_alq_mix,
    ROUND(COALESCE(ibs.ibs_pReducao, 0), 4) AS ibs_rbc_sistema,
    NULL AS ibs_rbc_mix,
    ROUND(COALESCE(ibs.ibs_pAliqEfetRegIBSUF, 0), 4) AS ibs_alq_uf_sistema,
    NULL AS ibs_alq_uf_mix,
    ROUND(COALESCE(ibs.ibs_pAliqEfetRegIBSMun, 0), 4) AS ibs_alq_mun_sistema,
    NULL AS ibs_alq_mun_mix,
    IFNULL(pfd_cbs.pfd_COI, IFNULL(pfd_ibs.pfd_COI, NULL)) AS reforma_coi,
    IFNULL(cst_is.cst_is_Codigo, '') AS is_cst_sistema,
    '' AS is_cst_mix,
    IFNULL(CAST(isp.is_cClassTrib AS CHAR), IFNULL(cclass_is.cclasstrib_is_Codigo, '')) AS is_cclass_sistema,
    '' AS is_cclass_mix,
    ROUND(COALESCE(isp.is_pIS, 0), 4) AS is_alq_sistema,
    NULL AS is_alq_mix,
    ROUND(COALESCE(isp.is_pISEspec, 0), 4) AS is_alq_espec_sistema,
    NULL AS is_alq_espec_mix,
    (v.codigo_produto IS NOT NULL) AS tem_mix
FROM produtos p
__MIX_JOIN_PIS__
LEFT JOIN mxf_vw_icms i ON i.codigo_produto = p.Codigo
LEFT JOIN produtos_perfilfiscal ppf
    ON ppf.ppf_CodigoProduto = p.Codigo
   AND ppf.ppf_CodigoEmpresa = {$empCodigo}
LEFT JOIN perfilfiscal_reformatributaria pf
    ON pf.pf_Codigo = ppf.ppf_CodigoPerfilFiscal
LEFT JOIN perfilfiscaldetalhes_reformatributaria pfd_cbs
    ON pfd_cbs.pfd_CodigoPerfilFiscal = ppf.ppf_CodigoPerfilFiscal
   AND pfd_cbs.pfd_TipoTributo = 'CBS'
   AND pfd_cbs.pfd_COI = (
        SELECT MIN(x.pfd_COI)
        FROM perfilfiscaldetalhes_reformatributaria x
        WHERE x.pfd_CodigoPerfilFiscal = ppf.ppf_CodigoPerfilFiscal
          AND x.pfd_TipoTributo = 'CBS'
   )
LEFT JOIN cbs
    ON cbs.cbs_Sequencia = pfd_cbs.pfd_CodigoTributo
   AND IFNULL(cbs.cbs_Excluido, 0) = 0
LEFT JOIN cst_cbs_ibs_reformatributaria cst_cbs
    ON cst_cbs.cst_cbs_ibs_Id = cbs.cbs_ID_CST
LEFT JOIN perfilfiscaldetalhes_reformatributaria pfd_ibs
    ON pfd_ibs.pfd_CodigoPerfilFiscal = ppf.ppf_CodigoPerfilFiscal
   AND pfd_ibs.pfd_TipoTributo = 'IBS'
   AND pfd_ibs.pfd_COI = (
        SELECT MIN(y.pfd_COI)
        FROM perfilfiscaldetalhes_reformatributaria y
        WHERE y.pfd_CodigoPerfilFiscal = ppf.ppf_CodigoPerfilFiscal
          AND y.pfd_TipoTributo = 'IBS'
   )
LEFT JOIN ibs
    ON ibs.ibs_Sequencia = pfd_ibs.pfd_CodigoTributo
   AND IFNULL(ibs.ibs_Excluido, 0) = 0
LEFT JOIN cst_cbs_ibs_reformatributaria cst_ibs
    ON cst_ibs.cst_cbs_ibs_Id = ibs.ibs_ID_CST
LEFT JOIN is_parametrizacao isp ON isp.is_Sequencia = p.p_CodigoIS AND IFNULL(isp.is_Excluido, 0) = 0
LEFT JOIN cst_is ON cst_is.cst_is_Sequencia = isp.is_ID_CST
LEFT JOIN cclasstrib_is cclass_is ON cclass_is.cclasstrib_is_Sequencia = isp.is_cClassTrib
SQL;

    $whereCommon = <<<SQL
    REPLACE(IFNULL(p.NCM, ''), '.', '') <> IFNULL(v.ncm, '')
    OR REPLACE(IFNULL(p.Cest, ''), '.', '') <> REPLACE(IFNULL(i.cest, ''), '.', '')
    OR {$pisCstSys} <> IFNULL(v.pis_cst_s, '')
    OR {$pisAlqSys} <> ROUND(COALESCE(v.pis_alq_s, 0), 3)
    OR {$cofCstSys} <> IFNULL(v.cofins_cst_s, '')
    OR {$cofAlqSys} <> ROUND(COALESCE(v.cofins_alq_s, 0), 3)
SQL;
    // Regime: Simples → CSOSN (+ campos *_Simples já no whereCommon); Normal → ICMS alíquota/base
    $whereCsosn = "TRIM(LEADING '0' FROM IFNULL(p.CST_Simples, '')) <> TRIM(LEADING '0' FROM IFNULL(i.sss_csosn, ''))";
    $whereIcms = "(ROUND(COALESCE(p.AliquotaICMS, 0), 3) <> ROUND(COALESCE(i.sac_alq, 0), 3)
           OR (
                ROUND(COALESCE(p.AliquotaICMS, 0), 3) <> 0
                AND ROUND(COALESCE(i.sac_alq, 0), 3) <> 0
                AND ROUND(COALESCE(p.BaseCalculoICMS, 0), 3) <> ROUND(100 - COALESCE(i.sac_rbc, 0), 3)
           ))";
    $whereRegime = $isSimples ? $whereCsosn : $whereIcms;
    $whereNcm = "REPLACE(IFNULL(p.NCM, ''), '.', '') <> IFNULL(v.ncm, '')";
    $whereCest = "REPLACE(IFNULL(p.Cest, ''), '.', '') <> REPLACE(IFNULL(i.cest, ''), '.', '')";
    $wherePis = "{$pisCstSys} <> IFNULL(v.pis_cst_s, '') OR {$pisAlqSys} <> ROUND(COALESCE(v.pis_alq_s, 0), 3)";
    $whereCofins = "{$cofCstSys} <> IFNULL(v.cofins_cst_s, '') OR {$cofAlqSys} <> ROUND(COALESCE(v.cofins_alq_s, 0), 3)";

    // Chip ativo: restringe SQL ao tipo (reforma/CBS/IBS/IS/IPI filtrados depois no PHP)
    $whereByFiltro = match ($filtro) {
        'ncm' => $whereNcm,
        'cest' => $whereCest,
        'pis' => $wherePis,
        'cofins' => $whereCofins,
        'csosn' => $isSimples ? $whereCsosn : '0=1',
        'icms' => !$isSimples ? $whereIcms : '0=1',
        default => null,
    };
    $whereAllDiv = "({$whereCommon} OR {$whereRegime})";
    $whereDiv = $whereByFiltro !== null ? "({$whereByFiltro})" : $whereAllDiv;
    $sqlNeedsWhere = $onlyDiv || $whereByFiltro !== null;
    $flagFiltro = match ($filtro) {
        'ncm' => 'NCM',
        'cest' => 'CEST',
        'pis' => 'PIS',
        'cofins' => 'COFINS',
        'csosn' => 'CSOSN',
        'icms' => 'ICMS',
        'ipi' => 'IPI',
        'reforma' => 'Reforma',
        'cbs' => 'CBS',
        'ibs' => 'IBS',
        'is' => 'IS',
        default => '',
    };
    // Tipos sem WHERE SQL dedicado: busca divergentes gerais e filtra pelas flags
    $filtroPos = in_array($filtro, ['ipi', 'reforma', 'cbs', 'ibs', 'is'], true);
    if ($filtroPos) {
        $whereDiv = $whereAllDiv;
        $sqlNeedsWhere = true;
    }

    // Busca por produto: filtra cadastro (código/descrição/referência/barras) e mantém LEFT JOIN
    $whereBusca = '';
    $buscaParams = [];
    if ($busca !== '') {
        $like = '%' . $busca . '%';
        $whereBusca = "(CAST(p.Codigo AS CHAR) LIKE ? OR IFNULL(p.Descricao,'') LIKE ? OR IFNULL(p.Referencia,'') LIKE ? OR IFNULL(p.CodigoBarras,'') LIKE ?)";
        $buscaParams = [$like, $like, $like, $like];
        // Na busca, prioriza achar o produto mesmo sem Mix / sem divergência
        if ($filtro === '') {
            $sqlNeedsWhere = false;
            $whereDiv = '1=1';
        }
    }

    try {
        $pdo = mysql_pdo($conn);
        $mixJoin = $busca !== ''
            ? 'LEFT JOIN mxf_vw_pis_cofins v ON v.codigo_produto = p.Codigo'
            : 'INNER JOIN mxf_vw_pis_cofins v ON v.codigo_produto = p.Codigo';
        $sql = str_replace('__MIX_JOIN_PIS__', $mixJoin, $sql);
        $fromJoins = "FROM produtos p
            {$mixJoin}
            LEFT JOIN mxf_vw_icms i ON i.codigo_produto = p.Codigo";

        $whereParts = [];
        if ($sqlNeedsWhere) {
            $whereParts[] = $whereDiv;
        }
        if ($whereBusca !== '') {
            $whereParts[] = $whereBusca;
        }
        $whereSql = $whereParts ? (' WHERE ' . implode(' AND ', $whereParts)) : '';

        $totalGeralSql = "SELECT COUNT(*) FROM produtos p
            INNER JOIN mxf_vw_pis_cofins v ON v.codigo_produto = p.Codigo
            LEFT JOIN mxf_vw_icms i ON i.codigo_produto = p.Codigo
            WHERE {$whereAllDiv}";
        $totalGeral = (int) $pdo->query($totalGeralSql)->fetchColumn();

        if ($buscaParams) {
            $countStmt = $pdo->prepare("SELECT COUNT(*) {$fromJoins}{$whereSql}");
            $countStmt->execute($buscaParams);
            $total = (int) $countStmt->fetchColumn();
            $pairedStmt = $pdo->prepare($sql . $whereSql . " ORDER BY p.Codigo LIMIT {$limit}");
            $pairedStmt->execute($buscaParams);
            $rawRows = $pairedStmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $total = (int) $pdo->query("SELECT COUNT(*) {$fromJoins}{$whereSql}")->fetchColumn();
            $rawRows = $pdo->query($sql . $whereSql . " ORDER BY p.Codigo LIMIT {$limit}")->fetchAll(PDO::FETCH_ASSOC);
        }

        // Enriquece CBS/IBS do Mix via API quando disponível (views mxf_* não trazem reforma)
        $mixIbsCbs = mix_fiscal_api_ibs_cbs_map($config, $limit);
        $apiIbsCbsUsed = !empty($mixIbsCbs['ok']);
        $apiIbsCbsNote = $mixIbsCbs['note'] ?? null;

        $resumo = [
            'ncm' => 0, 'cest' => 0, 'pis' => 0, 'cofins' => 0, 'csosn' => 0, 'icms' => 0,
            'ipi' => 0, 'is' => 0, 'cbs' => 0, 'ibs' => 0, 'reforma' => 0, 'ok' => 0,
        ];
        $rows = [];
        foreach ($rawRows as $r) {
            $r['regime'] = (string) ($regime['regime'] ?? 'presumido');
            $cod = (string) $r['codigo_produto'];
            if ($apiIbsCbsUsed && isset($mixIbsCbs['map'][$cod])) {
                $m = $mixIbsCbs['map'][$cod];
                $r['reforma_cst_mix'] = (string) ($m['reforma_cst'] ?? '');
                $r['cbs_cclass_mix'] = (string) ($m['cbs_cclass'] ?? '');
                $r['cbs_alq_mix'] = $m['cbs_alq'] ?? null;
                $r['cbs_rbc_mix'] = $m['cbs_rbc'] ?? null;
                $r['ibs_cclass_mix'] = (string) ($m['ibs_cclass'] ?? $m['cbs_cclass'] ?? '');
                $r['ibs_alq_mix'] = $m['ibs_alq'] ?? null;
                $r['ibs_rbc_mix'] = $m['ibs_rbc'] ?? null;
                $r['ibs_alq_uf_mix'] = $m['ibs_alq_uf'] ?? null;
                $r['ibs_alq_mun_mix'] = $m['ibs_alq_mun'] ?? null;
                $r['is_cclass_mix'] = (string) ($m['is_cclass'] ?? '');
                $r['is_cst_mix'] = (string) ($m['is_cst'] ?? '');
                $r['is_alq_mix'] = $m['is_alq'] ?? null;
                $r['is_alq_espec_mix'] = $m['is_alq_espec'] ?? null;
            }

            $flags = [];
            $temMix = !empty($r['tem_mix']);
            if (!$temMix) {
                $flags[] = 'Sem Mix';
            } else {
            if ((string) $r['ncm_sistema'] !== (string) $r['ncm_mix']) {
                $flags[] = 'NCM';
                $resumo['ncm']++;
            }
            if ((string) $r['cest_sistema'] !== (string) $r['cest_mix']) {
                $flags[] = 'CEST';
                $resumo['cest']++;
            }
            if ((string) $r['pis_cst_sistema'] !== (string) $r['pis_cst_mix']
                || (float) $r['pis_alq_sistema'] !== (float) ($r['pis_alq_mix'] ?? 0)) {
                $flags[] = 'PIS';
                $resumo['pis']++;
            }
            if ((string) $r['cofins_cst_sistema'] !== (string) $r['cofins_cst_mix']
                || (float) $r['cofins_alq_sistema'] !== (float) ($r['cofins_alq_mix'] ?? 0)) {
                $flags[] = 'COFINS';
                $resumo['cofins']++;
            }
            if ($isSimples && (string) $r['csosn_sistema'] !== (string) $r['csosn_mix']) {
                $flags[] = 'CSOSN';
                $resumo['csosn']++;
            }
            if ($isSimples) {
                // IPI só no sistema (Mix views não expõem); marca divergência se Mix tiver CST e diferir
                $ipiMix = (string) ($r['ipi_cst_mix'] ?? '');
                if ($ipiMix !== '' && (string) $r['ipi_cst_sistema'] !== $ipiMix) {
                    $flags[] = 'IPI';
                    $resumo['ipi']++;
                }
            }
            if (!$isSimples) {
                $alqDiff = (float) $r['icms_alq_sistema'] !== (float) $r['icms_alq_mix'];
                $baseDiff = (float) $r['icms_alq_sistema'] !== 0.0
                    && (float) $r['icms_alq_mix'] !== 0.0
                    && (float) $r['icms_base_sistema'] !== (float) $r['icms_base_mix'];
                if ($alqDiff || $baseDiff) {
                    $flags[] = 'ICMS';
                    $resumo['icms']++;
                }
            }

            // Reforma/CBS/IBS: sistema via perfil fiscal; só marca divergência se Mix trouxe dado (ou API ativa e faltou no Mix)
            $sysReforma = (string) ($r['reforma_cst_sistema'] ?? '') !== '';
            $sysCbs = (string) ($r['cbs_cclass_sistema'] ?? '') !== '' || (float) ($r['cbs_alq_sistema'] ?? 0) !== 0.0;
            $sysIbs = (string) ($r['ibs_cclass_sistema'] ?? '') !== '' || (float) ($r['ibs_alq_sistema'] ?? 0) !== 0.0;
            $mixHasReforma = ($r['reforma_cst_mix'] ?? '') !== ''
                || ($r['cbs_cclass_mix'] ?? '') !== ''
                || ($r['ibs_cclass_mix'] ?? '') !== ''
                || $r['cbs_alq_mix'] !== null
                || $r['ibs_alq_mix'] !== null;
            if ($mixHasReforma || ($apiIbsCbsUsed && ($sysReforma || $sysCbs || $sysIbs))) {
                if ((string) ($r['reforma_cst_sistema'] ?? '') !== (string) ($r['reforma_cst_mix'] ?? '')) {
                    $flags[] = 'Reforma';
                    $resumo['reforma']++;
                }
                $cbsDiff = (string) ($r['cbs_cclass_sistema'] ?? '') !== (string) ($r['cbs_cclass_mix'] ?? '')
                    || ($r['cbs_alq_mix'] !== null && (float) $r['cbs_alq_sistema'] !== (float) $r['cbs_alq_mix'])
                    || ($apiIbsCbsUsed && $sysCbs && ($r['cbs_cclass_mix'] ?? '') === '' && $r['cbs_alq_mix'] === null);
                if ($cbsDiff && ($sysCbs || ($r['cbs_cclass_mix'] ?? '') !== '' || $r['cbs_alq_mix'] !== null)) {
                    $flags[] = 'CBS';
                    $resumo['cbs']++;
                }
                $ibsDiff = (string) ($r['ibs_cclass_sistema'] ?? '') !== (string) ($r['ibs_cclass_mix'] ?? '')
                    || ($r['ibs_alq_mix'] !== null && (float) $r['ibs_alq_sistema'] !== (float) $r['ibs_alq_mix'])
                    || ($apiIbsCbsUsed && $sysIbs && ($r['ibs_cclass_mix'] ?? '') === '' && $r['ibs_alq_mix'] === null);
                if ($ibsDiff && ($sysIbs || ($r['ibs_cclass_mix'] ?? '') !== '' || $r['ibs_alq_mix'] !== null)) {
                    $flags[] = 'IBS';
                    $resumo['ibs']++;
                }
            }
            $mixHasIs = ($r['is_cclass_mix'] ?? '') !== '' || ($r['is_cst_mix'] ?? '') !== '' || $r['is_alq_mix'] !== null;
            $sysIs = (string) ($r['is_cclass_sistema'] ?? '') !== '' || (float) ($r['is_alq_sistema'] ?? 0) !== 0.0;
            if ($mixHasIs || ($apiIbsCbsUsed && $sysIs)) {
                $isDiff = (string) ($r['is_cclass_sistema'] ?? '') !== (string) ($r['is_cclass_mix'] ?? '')
                    || ($r['is_alq_mix'] !== null && (float) $r['is_alq_sistema'] !== (float) $r['is_alq_mix']);
                if ($isDiff) {
                    $flags[] = 'IS';
                    $resumo['is']++;
                }
            }
            } // tem Mix

            if (!$flags) {
                $resumo['ok']++;
            }
            $r['divergencias'] = $flags;
            $r['tem_divergencia'] = $flags ? 1 : 0;
            $imgId = (int) ($r['imagem_sistema_id'] ?? 0);
            $r['tem_imagem_sistema'] = $imgId > 0 ? 1 : 0;
            $r['imagem_sistema_id'] = $imgId ?: null;
            $r['imagem_mix_url'] = '';
            if ($flagFiltro !== '' && !in_array($flagFiltro, $flags, true)) {
                continue;
            }
            $rows[] = $r;
        }

        if ($filtroPos) {
            $total = count($rows);
        } elseif ($whereByFiltro !== null) {
            // total já é o COUNT do filtro SQL
        }

        // Totais reais de divergência (sempre globais nos chips) — PIS/COFINS conforme regime
        $pisWhere = "{$pisCstSys} <> IFNULL(v.pis_cst_s,'') OR {$pisAlqSys} <> ROUND(COALESCE(v.pis_alq_s,0),3)";
        $cofWhere = "{$cofCstSys} <> IFNULL(v.cofins_cst_s,'') OR {$cofAlqSys} <> ROUND(COALESCE(v.cofins_alq_s,0),3)";
        $resumoTotais = [
            'ncm' => (int) $pdo->query("SELECT COUNT(*) FROM produtos p INNER JOIN mxf_vw_pis_cofins v ON v.codigo_produto=p.Codigo LEFT JOIN mxf_vw_icms i ON i.codigo_produto=p.Codigo WHERE REPLACE(IFNULL(p.NCM,''),'.','') <> IFNULL(v.ncm,'')")->fetchColumn(),
            'cest' => (int) $pdo->query("SELECT COUNT(*) FROM produtos p INNER JOIN mxf_vw_pis_cofins v ON v.codigo_produto=p.Codigo LEFT JOIN mxf_vw_icms i ON i.codigo_produto=p.Codigo WHERE REPLACE(IFNULL(p.Cest,''),'.','') <> REPLACE(IFNULL(i.cest,''),'.','')")->fetchColumn(),
            'pis' => (int) $pdo->query("SELECT COUNT(*) FROM produtos p INNER JOIN mxf_vw_pis_cofins v ON v.codigo_produto=p.Codigo WHERE {$pisWhere}")->fetchColumn(),
            'cofins' => (int) $pdo->query("SELECT COUNT(*) FROM produtos p INNER JOIN mxf_vw_pis_cofins v ON v.codigo_produto=p.Codigo WHERE {$cofWhere}")->fetchColumn(),
            'csosn' => (int) $pdo->query("SELECT COUNT(*) FROM produtos p LEFT JOIN mxf_vw_icms i ON i.codigo_produto=p.Codigo INNER JOIN mxf_vw_pis_cofins v ON v.codigo_produto=p.Codigo WHERE TRIM(LEADING '0' FROM IFNULL(p.CST_Simples,'')) <> TRIM(LEADING '0' FROM IFNULL(i.sss_csosn,''))")->fetchColumn(),
            'icms' => (int) $pdo->query("SELECT COUNT(*) FROM produtos p LEFT JOIN mxf_vw_icms i ON i.codigo_produto=p.Codigo INNER JOIN mxf_vw_pis_cofins v ON v.codigo_produto=p.Codigo WHERE ROUND(COALESCE(p.AliquotaICMS,0),3) <> ROUND(COALESCE(i.sac_alq,0),3) OR (ROUND(COALESCE(p.AliquotaICMS,0),3) <> 0 AND ROUND(COALESCE(i.sac_alq,0),3) <> 0 AND ROUND(COALESCE(p.BaseCalculoICMS,0),3) <> ROUND(100-COALESCE(i.sac_rbc,0),3))")->fetchColumn(),
            'ipi' => (int) ($resumo['ipi'] ?? 0),
            'is' => (int) ($resumo['is'] ?? 0),
            'cbs' => (int) ($resumo['cbs'] ?? 0),
            'ibs' => (int) ($resumo['ibs'] ?? 0),
            'reforma' => (int) ($resumo['reforma'] ?? 0),
            'total_divergentes' => $totalGeral,
            'campos_sistema' => $camposSistema,
            'ibs_cbs_fonte' => $apiIbsCbsUsed ? 'api' : 'pendente',
        ];

        return [
            'ok' => true,
            'rows' => $rows,
            'total' => ($busca !== '' || $filtro !== '') ? $total : $totalGeral,
            'filtro' => $filtro,
            'busca' => $busca,
            'resumo' => $resumoTotais,
            'regime' => $regime,
            'ibs_cbs_note' => $apiIbsCbsNote,
            'empresa' => [
                'Codigo' => $empresa['Codigo'],
                'RazaoSocial' => $empresa['RazaoSocial'],
                'NomeFantasia' => $empresa['NomeFantasia'],
                'CNPJ' => $empresa['CNPJ'],
                'CRT' => $empresa['CRT'],
                'RegimeFiscalSimples' => $empresa['RegimeFiscalSimples'],
            ],
        ];
    } catch (Throwable $e) {
        return ['ok' => false, 'rows' => [], 'total' => 0, 'resumo' => [], 'regime' => $regime, 'error' => $e->getMessage()];
    }
}

/**
 * Mapa código_produto → CBS/IBS do Mix (API /divergencia/ibs_cbs).
 * Views mxf_vw_* ainda não expõem reforma tributária.
 *
 * @return array{ok:bool,map:array<string,array<string,mixed>>,note?:string}
 */
function mix_fiscal_api_ibs_cbs_map(array $config, int $limit = 100): array
{
    if (!mix_fiscal_has_method($config, 'api') || mix_fiscal_api_key($config) === '') {
        return [
            'ok' => false,
            'map' => [],
            'note' => 'CBS/IBS Mix: informe API Key (método API/Ambos). Views mxf_* não trazem reforma.',
        ];
    }

    $cenario = trim((string) ($config['cenario'] ?? '')) ?: 'PADRAO';
    // tenta cenários comuns se PADRAO falhar
    $tentativas = array_values(array_unique([$cenario, 'PADRAO', '1', 'ALL']));
    $lastError = '';
    foreach ($tentativas as $cen) {
        $res = mix_fiscal_api_request('GET', '/divergencia/ibs_cbs', [
            'cenario' => $cen,
            'page' => 1,
            'limit' => max(1, min(500, $limit)),
            'soDivergencia' => 'N',
            'responseVersion' => 'v2',
        ], null, $config);
        if (!$res['ok']) {
            $lastError = (string) ($res['error'] ?? 'HTTP ' . $res['status']);
            continue;
        }
        $list = $res['body'];
        if (is_array($list) && isset($list['listDivergencias']) && is_array($list['listDivergencias'])) {
            $list = $list['listDivergencias'];
        }
        if (!is_array($list)) {
            $lastError = 'Resposta IBS/CBS inválida';
            continue;
        }
        $map = [];
        foreach ($list as $item) {
            if (!is_array($item)) {
                continue;
            }
            $cod = (string) ($item['codigo_interno_do_produto']
                ?? $item['cod_item']
                ?? $item['codItem']
                ?? '');
            if ($cod === '') {
                continue;
            }
            $map[$cod] = [
                'reforma_cst' => (string) ($item['mxf_ibs_cbs_cst'] ?? $item['cst_cbs_ibs'] ?? $item['cst_ibs_cbs'] ?? ''),
                'cbs_cclass' => (string) ($item['mxf_cclass_trib'] ?? $item['cclasstrib'] ?? ''),
                'cbs_alq' => isset($item['mxf_cbs_alq']) ? (float) $item['mxf_cbs_alq'] : (isset($item['alq_cbs']) ? (float) $item['alq_cbs'] : null),
                'cbs_rbc' => isset($item['mxf_cbs_alq_rbc']) ? (float) $item['mxf_cbs_alq_rbc'] : (isset($item['rbc_cbs']) ? (float) $item['rbc_cbs'] : null),
                'ibs_cclass' => (string) ($item['mxf_cclass_trib'] ?? $item['cclasstrib'] ?? ''),
                'ibs_alq' => isset($item['mxf_ibs_uf_alq']) ? (float) $item['mxf_ibs_uf_alq'] : (isset($item['alq_ibs']) ? (float) $item['alq_ibs'] : null),
                'ibs_rbc' => isset($item['mxf_ibs_uf_alq_rbc']) ? (float) $item['mxf_ibs_uf_alq_rbc'] : (isset($item['rbc_ibs']) ? (float) $item['rbc_ibs'] : null),
                'ibs_alq_uf' => isset($item['mxf_ibs_uf_alq']) ? (float) $item['mxf_ibs_uf_alq'] : (isset($item['alq_ibs']) ? (float) $item['alq_ibs'] : null),
                'ibs_alq_mun' => isset($item['mxf_ibs_mun_alq']) ? (float) $item['mxf_ibs_mun_alq'] : (isset($item['alq_ibs_mun']) ? (float) $item['alq_ibs_mun'] : null),
                'is_cclass' => (string) ($item['mxf_is_cclass_trib'] ?? $item['cclasstrib_is'] ?? ''),
                'is_cst' => (string) ($item['mxf_cst_is'] ?? $item['cst_is'] ?? ''),
                'is_alq' => isset($item['mxf_is_alq']) ? (float) $item['mxf_is_alq'] : (isset($item['alq_is']) ? (float) $item['alq_is'] : null),
                'is_alq_espec' => isset($item['mxf_is_alq_espec']) ? (float) $item['mxf_is_alq_espec'] : (isset($item['alq_is_espec']) ? (float) $item['alq_is_espec'] : null),
            ];
        }
        return [
            'ok' => true,
            'map' => $map,
            'note' => 'CBS/IBS Mix via API (cenário ' . $cen . ', ' . count($map) . ' itens).',
        ];
    }

    return [
        'ok' => false,
        'map' => [],
        'note' => 'CBS/IBS Mix indisponível: ' . ($lastError ?: 'sem cenário válido'),
    ];
}

/** @deprecated use mix_fiscal_confronto */
function mix_fiscal_db_divergencias(int $limit = 50, ?int $connectionId = null): array
{
    return mix_fiscal_confronto($limit, $connectionId, null, '1');
}

/**
 * @return array{ok:bool,pendentes:array<string,int>,error?:string}
 */
function mix_fiscal_db_pendencias(?int $connectionId = null): array
{
    $status = mix_fiscal_db_status($connectionId);
    if (!$status['ok']) {
        return ['ok' => false, 'pendentes' => [], 'error' => $status['error'] ?? ''];
    }
    $pendentes = [];
    foreach ($status['objects'] as $obj) {
        if (($obj['tipo'] ?? '') === 'tmp' && !empty($obj['exists'])) {
            $pendentes[$obj['name']] = (int) ($obj['rows'] ?? 0);
        }
    }
    return ['ok' => true, 'pendentes' => $pendentes];
}

/** Formata NCM Mix (8 dígitos) para o padrão do ERP ####.##.## */
function mix_fiscal_format_ncm(string $ncm): string
{
    $d = preg_replace('/\D+/', '', $ncm) ?? '';
    if (strlen($d) === 8) {
        return substr($d, 0, 4) . '.' . substr($d, 4, 2) . '.' . substr($d, 6, 2);
    }
    return trim($ncm);
}

/** Valor de log no estilo do ERP (alíquotas com vírgula). */
function mix_fiscal_log_valor(mixed $val, bool $numerico = false): string
{
    if ($val === null) {
        return '';
    }
    if ($numerico) {
        $n = (float) $val;
        if (abs($n - round($n)) < 0.0000001) {
            return (string) (int) round($n);
        }
        $s = rtrim(rtrim(number_format($n, 4, '.', ''), '0'), '.');
        return str_replace('.', ',', $s);
    }
    return trim((string) $val);
}

function mix_fiscal_usuario_log(?array $user = null): string
{
    $user = $user ?? current_user();
    $name = trim((string) ($user['name'] ?? ''));
    if ($name !== '') {
        $parts = preg_split('/\s+/', $name) ?: [$name];
        return mb_substr((string) $parts[0], 0, 45);
    }
    $email = (string) ($user['email'] ?? 'insight');
    return mb_substr((string) (explode('@', $email)[0] ?: 'insight'), 0, 45);
}

/**
 * Aplica valores Mix → produtos nos campos escolhidos; grava UltimaAlteracao + log_alteracao_produtos.
 *
 * @param list<int|string> $codigos
 * @param list<string> $campos ncm|cest|pis|cofins|csosn|icms|ipi|natureza|all
 * @param bool $aplicarVazios se true, grava CST Mix vazio (limpa o sistema). Default false — Mix sem sugestão não sobrescreve.
 * @return array{ok:bool,atualizados:int,alteracoes:int,erros:list<string>,detalhes:list<array>,error?:string}
 */
function mix_fiscal_aplicar_correcao(
    array $codigos,
    array $campos,
    ?int $connectionId = null,
    ?int $empresaCodigo = null,
    ?array $user = null,
    bool $aplicarVazios = false
): array {
    $user = $user ?? current_user();
    $usuarioLog = mix_fiscal_usuario_log($user);
    $terminal = 'Insight';
    $tela = 'Insight_AjustesFiscais';
    $operacao = 'Ajuste - Mix Fiscal';

    $allowed = ['ncm', 'cest', 'pis', 'cofins', 'csosn', 'icms', 'ipi', 'natureza', 'all'];
    $campos = array_values(array_unique(array_filter(array_map(
        static fn ($c) => strtolower(trim((string) $c)),
        $campos
    ), static fn ($c) => in_array($c, $allowed, true))));
    if (!$campos) {
        return ['ok' => false, 'atualizados' => 0, 'alteracoes' => 0, 'erros' => [], 'detalhes' => [], 'error' => 'Selecione ao menos um campo (PIS, COFINS, NCM…).'];
    }
    if (in_array('all', $campos, true)) {
        $campos = ['ncm', 'cest', 'pis', 'cofins', 'csosn', 'icms', 'ipi', 'natureza'];
    }

    $codigos = array_values(array_unique(array_filter(array_map('intval', $codigos), static fn ($c) => $c > 0)));
    if (!$codigos) {
        return ['ok' => false, 'atualizados' => 0, 'alteracoes' => 0, 'erros' => [], 'detalhes' => [], 'error' => 'Selecione ao menos um produto.'];
    }
    if (count($codigos) > 300) {
        return ['ok' => false, 'atualizados' => 0, 'alteracoes' => 0, 'erros' => [], 'detalhes' => [], 'error' => 'Limite de 300 produtos por aplicação.'];
    }

    $empresas = mix_fiscal_empresas($connectionId);
    if (!$empresas['ok']) {
        return ['ok' => false, 'atualizados' => 0, 'alteracoes' => 0, 'erros' => [], 'detalhes' => [], 'error' => $empresas['error'] ?? 'Falha ao carregar empresas'];
    }
    $empresa = null;
    foreach ($empresas['empresas'] as $e) {
        if ($empresaCodigo && (int) $e['Codigo'] === (int) $empresaCodigo) {
            $empresa = $e;
            break;
        }
    }
    if (!$empresa) {
        $empresa = $empresas['empresas'][0] ?? null;
    }
    if (!$empresa) {
        return ['ok' => false, 'atualizados' => 0, 'alteracoes' => 0, 'erros' => [], 'detalhes' => [], 'error' => 'Nenhuma empresa encontrada.'];
    }
    $empCodigo = (int) $empresa['Codigo'];
    $regime = mix_fiscal_regime_from_empresa($empresa);
    $isSimples = !empty($regime['is_simples']);
    $isPresumido = !empty($regime['is_presumido']);
    $conn = find_connection((int) ($empresas['connection_id'] ?? 0));
    if (!$conn) {
        return ['ok' => false, 'atualizados' => 0, 'alteracoes' => 0, 'erros' => [], 'detalhes' => [], 'error' => 'Conexão inválida'];
    }

    // Colunas PIS/COFINS conforme regime
    if ($isSimples) {
        $pisCstCol = 'Cst_Pis_Simples';
        $pisAlqCol = 'Aliq_Pis_Simples';
        $cofCstCol = 'Cst_Cofins_Simples';
        $cofAlqCol = 'Aliq_Cofins_Simples';
        $ipiCstCol = 'Cst_IPI_Simples';
    } elseif ($isPresumido) {
        $pisCstCol = 'Cst_Pis_LP';
        $pisAlqCol = 'Aliq_Pis_LP';
        $cofCstCol = 'Cst_Cofins_LP';
        $cofAlqCol = 'Aliq_Cofins_LP';
        $ipiCstCol = 'CSt_IPI';
    } else {
        $pisCstCol = 'CST_PIS';
        $pisAlqCol = 'Aliq_PIS';
        $cofCstCol = 'CST_COFINS';
        $cofAlqCol = 'Aliq_COFINS';
        $ipiCstCol = 'CSt_IPI';
    }

    try {
        $pdo = mysql_pdo($conn);
        $in = implode(',', array_fill(0, count($codigos), '?'));
        $sql = "SELECT
            p.Codigo,
            IFNULL(p.NCM, '') AS NCM,
            IFNULL(p.Cest, '') AS Cest,
            IFNULL(p.{$pisCstCol}, '') AS pis_cst,
            ROUND(COALESCE(p.{$pisAlqCol}, 0), 4) AS pis_alq,
            IFNULL(p.{$cofCstCol}, '') AS cof_cst,
            ROUND(COALESCE(p.{$cofAlqCol}, 0), 4) AS cof_alq,
            IFNULL(p.CST_Simples, '') AS CST_Simples,
            ROUND(COALESCE(p.AliquotaICMS, 0), 4) AS AliquotaICMS,
            ROUND(COALESCE(p.BaseCalculoICMS, 0), 4) AS BaseCalculoICMS,
            IFNULL(p.{$ipiCstCol}, '') AS ipi_cst,
            ROUND(COALESCE(p.IPI, 0), 4) AS IPI,
            IFNULL(p.CodNaturezaPis, '') AS CodNaturezaPis,
            IFNULL(v.ncm, '') AS mix_ncm,
            IFNULL(i.cest, '') AS mix_cest,
            IFNULL(v.pis_cst_s, '') AS mix_pis_cst,
            CASE
                WHEN IFNULL(v.pis_cst_s, '') = '' AND v.pis_alq_s IS NULL THEN NULL
                ELSE ROUND(COALESCE(v.pis_alq_s, 0), 4)
            END AS mix_pis_alq,
            IFNULL(v.cofins_cst_s, '') AS mix_cof_cst,
            CASE
                WHEN IFNULL(v.cofins_cst_s, '') = '' AND v.cofins_alq_s IS NULL THEN NULL
                ELSE ROUND(COALESCE(v.cofins_alq_s, 0), 4)
            END AS mix_cof_alq,
            IFNULL(i.sss_csosn, '') AS mix_csosn,
            ROUND(COALESCE(i.sac_alq, 0), 4) AS mix_icms_alq,
            ROUND(100 - COALESCE(i.sac_rbc, 0), 4) AS mix_icms_base,
            IFNULL(v.cod_natureza_receita, '') AS mix_natureza
        FROM produtos p
        INNER JOIN mxf_vw_pis_cofins v ON v.codigo_produto = p.Codigo
        LEFT JOIN mxf_vw_icms i ON i.codigo_produto = p.Codigo
        WHERE p.Codigo IN ({$in})";
        $st = $pdo->prepare($sql);
        $st->execute($codigos);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        $byCod = [];
        foreach ($rows as $r) {
            $byCod[(int) $r['Codigo']] = $r;
        }

        $logIns = $pdo->prepare(
            'INSERT INTO log_alteracao_produtos
            (CodigoProduto, Campo, De, Para, Usuario, DataHora, Terminal, Tela, Operacao, CodigoEmpresa)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        $atualizados = 0;
        $alteracoes = 0;
        $erros = [];
        $detalhes = [];
        $agora = date('Y-m-d H:i:s');

        $normStr = static fn ($v) => trim((string) $v);
        $normNum = static fn ($v) => round((float) $v, 4);
        $sameStr = static fn ($a, $b) => $normStr($a) === $normStr($b);
        $sameNum = static fn ($a, $b) => abs($normNum($a) - $normNum($b)) < 0.0001;

        foreach ($codigos as $cod) {
            if (!isset($byCod[$cod])) {
                $erros[] = "Produto {$cod}: sem dados Mix (view).";
                continue;
            }
            $r = $byCod[$cod];
            /** @var array<string,array{de:mixed,para:mixed,num?:bool}> $changes */
            $changes = [];

            $want = static fn (string $k) => in_array($k, $campos, true);

            if ($want('ncm') && $normStr($r['mix_ncm']) !== '') {
                $para = mix_fiscal_format_ncm((string) $r['mix_ncm']);
                $deDigits = preg_replace('/\D+/', '', (string) $r['NCM']) ?? '';
                $paraDigits = preg_replace('/\D+/', '', $para) ?? '';
                if ($deDigits !== $paraDigits) {
                    $changes['NCM'] = ['de' => $r['NCM'], 'para' => $para];
                }
            }
            if ($want('cest') && $normStr($r['mix_cest']) !== '') {
                $para = preg_replace('/\D+/', '', (string) $r['mix_cest']) ?? '';
                $de = preg_replace('/\D+/', '', (string) $r['Cest']) ?? '';
                if ($para !== '' && $de !== $para) {
                    $changes['Cest'] = ['de' => $r['Cest'], 'para' => $para];
                }
            }
            $mixPisVazio = $normStr($r['mix_pis_cst']) === '';
            $mixCofVazio = $normStr($r['mix_cof_cst']) === '';
            $pendenciasMixVazio = [];

            if ($want('pis')) {
                $podePis = !$mixPisVazio || $aplicarVazios;
                if (!$sameStr($r['pis_cst'], $r['mix_pis_cst'])) {
                    if ($podePis) {
                        $changes[$pisCstCol] = ['de' => $r['pis_cst'], 'para' => $normStr($r['mix_pis_cst'])];
                    } elseif ($normStr($r['pis_cst']) !== '') {
                        $pendenciasMixVazio[] = "PIS CST sistema={$normStr($r['pis_cst'])} × Mix vazio";
                    }
                }
                if ($podePis && !$mixPisVazio) {
                    $paraAlq = ($r['mix_pis_alq'] === null || $r['mix_pis_alq'] === '') ? 0.0 : $normNum($r['mix_pis_alq']);
                    if (!$sameNum($r['pis_alq'], $paraAlq)) {
                        $changes[$pisAlqCol] = ['de' => $r['pis_alq'], 'para' => $paraAlq, 'num' => true];
                    }
                } elseif ($podePis && $mixPisVazio && isset($changes[$pisCstCol]) && !$sameNum($r['pis_alq'], 0)) {
                    $changes[$pisAlqCol] = ['de' => $r['pis_alq'], 'para' => 0.0, 'num' => true];
                }
            }
            if ($want('cofins')) {
                $podeCof = !$mixCofVazio || $aplicarVazios;
                if (!$sameStr($r['cof_cst'], $r['mix_cof_cst'])) {
                    if ($podeCof) {
                        $changes[$cofCstCol] = ['de' => $r['cof_cst'], 'para' => $normStr($r['mix_cof_cst'])];
                    } elseif ($normStr($r['cof_cst']) !== '') {
                        $pendenciasMixVazio[] = "COFINS CST sistema={$normStr($r['cof_cst'])} × Mix vazio";
                    }
                }
                if ($podeCof && !$mixCofVazio) {
                    $paraAlq = ($r['mix_cof_alq'] === null || $r['mix_cof_alq'] === '') ? 0.0 : $normNum($r['mix_cof_alq']);
                    if (!$sameNum($r['cof_alq'], $paraAlq)) {
                        $changes[$cofAlqCol] = ['de' => $r['cof_alq'], 'para' => $paraAlq, 'num' => true];
                    }
                } elseif ($podeCof && $mixCofVazio && isset($changes[$cofCstCol]) && !$sameNum($r['cof_alq'], 0)) {
                    $changes[$cofAlqCol] = ['de' => $r['cof_alq'], 'para' => 0.0, 'num' => true];
                }
            }
            if ($want('csosn') && $isSimples && $normStr($r['mix_csosn']) !== '') {
                $de = ltrim($normStr($r['CST_Simples']), '0');
                $paraRaw = $normStr($r['mix_csosn']);
                $paraCmp = ltrim($paraRaw, '0');
                if ($de !== $paraCmp) {
                    $changes['CST_Simples'] = ['de' => $r['CST_Simples'], 'para' => $paraRaw];
                }
            }
            if ($want('icms')) {
                if (!$sameNum($r['AliquotaICMS'], $r['mix_icms_alq'])) {
                    $changes['AliquotaICMS'] = ['de' => $r['AliquotaICMS'], 'para' => $normNum($r['mix_icms_alq']), 'num' => true];
                }
                // Base só se Mix trouxe ICMS (alíquota ou RBC implícito)
                if (($r['mix_icms_alq'] !== null) && !$sameNum($r['BaseCalculoICMS'], $r['mix_icms_base'])) {
                    $changes['BaseCalculoICMS'] = ['de' => $r['BaseCalculoICMS'], 'para' => $normNum($r['mix_icms_base']), 'num' => true];
                }
            }
            if ($want('ipi') && $isSimples) {
                // Views ainda não trazem IPI Mix de forma estável — só aplica se vier no futuro
            }
            if ($want('natureza') && $normStr($r['mix_natureza']) !== '' && !$sameStr($r['CodNaturezaPis'], $r['mix_natureza'])) {
                $changes['CodNaturezaPis'] = ['de' => $r['CodNaturezaPis'], 'para' => $normStr($r['mix_natureza'])];
            }

            if (!$changes) {
                $motivo = $pendenciasMixVazio
                    ? ('Divergente, mas Mix sem CST para gravar: ' . implode('; ', $pendenciasMixVazio)
                        . '. Marque “Aplicar mesmo com Mix vazio” para limpar o sistema, ou complete o PIS/COFINS no Mix Fiscal.')
                    : ('Já igual ao Mix nos campos escolhidos para o regime ' . ($regime['regime_label'] ?? ''));
                $detalhes[] = [
                    'codigo' => $cod,
                    'alteracoes' => 0,
                    'campos' => [],
                    'motivo' => $motivo,
                    'mix_vazio' => $pendenciasMixVazio ? 1 : 0,
                ];
                continue;
            }

            try {
                $pdo->beginTransaction();
                $sets = ['UltimaAlteracao = ?', 'Usuario = ?'];
                $params = [$agora, $usuarioLog];
                $logLinhas = [];
                foreach ($changes as $campo => $ch) {
                    $sets[] = "`{$campo}` = ?";
                    $params[] = $ch['para'];
                    $logLinhas[] = [
                        'campo' => $campo,
                        'de' => mix_fiscal_log_valor($ch['de'], !empty($ch['num'])),
                        'para' => mix_fiscal_log_valor($ch['para'], !empty($ch['num'])),
                    ];
                }
                $params[] = $cod;
                $pdo->prepare('UPDATE produtos SET ' . implode(', ', $sets) . ' WHERE Codigo = ?')->execute($params);

                foreach ($logLinhas as $ln) {
                    $logIns->execute([
                        $cod,
                        $ln['campo'],
                        $ln['de'],
                        $ln['para'],
                        $usuarioLog,
                        $agora,
                        $terminal,
                        $tela,
                        $operacao,
                        $empCodigo,
                    ]);
                    $alteracoes++;
                }
                $pdo->commit();
                $atualizados++;
                $detalhes[] = [
                    'codigo' => $cod,
                    'alteracoes' => count($changes),
                    'campos' => array_keys($changes),
                    'logs' => $logLinhas,
                    'descricao' => '',
                ];
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $erros[] = "Produto {$cod}: " . $e->getMessage();
            }
        }

        // Enriquece descrição dos alterados
        $codsOk = array_values(array_map(static fn ($d) => (int) $d['codigo'], array_filter($detalhes, static fn ($d) => ($d['alteracoes'] ?? 0) > 0)));
        if ($codsOk) {
            $inOk = implode(',', array_fill(0, count($codsOk), '?'));
            $stDesc = $pdo->prepare("SELECT Codigo, CAST(IFNULL(Descricao,'') AS CHAR) AS Descricao FROM produtos WHERE Codigo IN ({$inOk})");
            $stDesc->execute($codsOk);
            $descMap = [];
            foreach ($stDesc->fetchAll(PDO::FETCH_ASSOC) as $dr) {
                $descMap[(int) $dr['Codigo']] = (string) $dr['Descricao'];
            }
            foreach ($detalhes as &$d) {
                if (($d['alteracoes'] ?? 0) > 0) {
                    $d['descricao'] = $descMap[(int) $d['codigo']] ?? '';
                }
            }
            unset($d);
        }

        $avisos = [];
        $qMixVazio = count(array_filter($detalhes, static fn ($d) => !empty($d['mix_vazio'])));
        if (in_array('csosn', $campos, true) && !$isSimples) {
            $avisos[] = 'CSOSN só é aplicado no Simples Nacional. Empresa atual: ' . ($regime['regime_label'] ?? '');
        }
        if (in_array('icms', $campos, true) && $isSimples) {
            $avisos[] = 'ICMS (alíquota/base) no Simples não é o foco; use CSOSN.';
        }
        if ($qMixVazio > 0) {
            $avisos[] = "{$qMixVazio} produto(s) divergente(s) com Mix sem CST (PIS/COFINS vazio). "
                . 'Há diferença Sistema × Mix, mas não há valor do Mix para copiar. '
                . 'Marque “Aplicar mesmo com Mix vazio” se quiser limpar o CST no sistema, ou atualize o Mix Fiscal.';
        } elseif ($atualizados === 0 && !$erros) {
            $avisos[] = 'Nada a gravar nos campos marcados (já iguais ao Mix ou sem valor Mix aplicável).';
        }

        return [
            'ok' => $atualizados > 0 || !$erros,
            'atualizados' => $atualizados,
            'alteracoes' => $alteracoes,
            'erros' => $erros,
            'avisos' => $avisos,
            'detalhes' => $detalhes,
            'usuario' => $usuarioLog,
            'empresa' => $empCodigo,
            'empresa_nome' => (string) (($empresa['NomeFantasia'] ?: $empresa['RazaoSocial']) ?? ''),
            'campos' => $campos,
            'regime' => $regime,
            'data_hora' => $agora,
        ];
    } catch (Throwable $e) {
        return ['ok' => false, 'atualizados' => 0, 'alteracoes' => 0, 'erros' => [], 'detalhes' => [], 'error' => $e->getMessage()];
    }
}

/**
 * Últimas alterações gravadas pelo Insight (log_alteracao_produtos).
 *
 * @return array{ok:bool,rows:list<array>,total:int,error?:string}
 */
function mix_fiscal_alteracoes_recentes(
    ?int $connectionId = null,
    ?int $empresaCodigo = null,
    int $limit = 80,
    ?string $desde = null
): array {
    $limit = max(1, min(300, $limit));
    $empresas = mix_fiscal_empresas($connectionId);
    if (!$empresas['ok']) {
        return ['ok' => false, 'rows' => [], 'total' => 0, 'error' => $empresas['error'] ?? ''];
    }
    $conn = find_connection((int) ($empresas['connection_id'] ?? 0));
    if (!$conn) {
        return ['ok' => false, 'rows' => [], 'total' => 0, 'error' => 'Conexão inválida'];
    }
    try {
        $pdo = mysql_pdo($conn);
        $where = ["l.Tela = 'Insight_AjustesFiscais'"];
        $params = [];
        if ($empresaCodigo) {
            $where[] = 'l.CodigoEmpresa = ?';
            $params[] = $empresaCodigo;
        }
        if ($desde) {
            $where[] = 'l.DataHora >= ?';
            $params[] = $desde;
        }
        $sqlWhere = implode(' AND ', $where);
        $st = $pdo->prepare("SELECT l.IdLog, l.CodigoProduto, l.Campo, l.De, l.Para, l.Usuario, l.DataHora,
            l.Terminal, l.Tela, l.Operacao, l.CodigoEmpresa,
            CAST(IFNULL(p.Descricao,'') AS CHAR) AS Descricao
            FROM log_alteracao_produtos l
            LEFT JOIN produtos p ON p.Codigo = l.CodigoProduto
            WHERE {$sqlWhere}
            ORDER BY l.IdLog DESC
            LIMIT {$limit}");
        $st->execute($params);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        $stCount = $pdo->prepare("SELECT COUNT(*) FROM log_alteracao_produtos l WHERE {$sqlWhere}");
        $stCount->execute($params);
        return [
            'ok' => true,
            'rows' => $rows,
            'total' => (int) $stCount->fetchColumn(),
            'connection_id' => (int) ($empresas['connection_id'] ?? 0),
            'empresa_codigo' => $empresaCodigo,
        ];
    } catch (Throwable $e) {
        return ['ok' => false, 'rows' => [], 'total' => 0, 'error' => $e->getMessage()];
    }
}

/**
 * Normaliza lista retornada pelas consultas Mix (array puro ou envelope).
 *
 * @param mixed $body
 * @return list<array<string,mixed>>
 */
function mix_fiscal_api_list_items(mixed $body): array
{
    if (!is_array($body)) {
        return [];
    }
    if ($body === []) {
        return [];
    }
    if (array_is_list($body)) {
        return array_values(array_filter($body, 'is_array'));
    }
    foreach (['data', 'items', 'produtos', 'list', 'resultado', 'results'] as $key) {
        if (isset($body[$key]) && is_array($body[$key])) {
            return mix_fiscal_api_list_items($body[$key]);
        }
    }
    // objeto único
    if (isset($body['cod_item']) || isset($body['descr_item']) || isset($body['ean']) || isset($body['codigo_produto'])) {
        return [$body];
    }
    return [];
}

/**
 * Consulta rápida na API Mix (PIS + ICMS + CBS/IBS) por EAN ou descrição.
 * Usa a empresa selecionada para CNPJ/regime (ICMS).
 *
 * @return array{ok:bool,rows:array,total:int,regime?:array,empresa?:array,query?:array,meta?:array,error?:string}
 */
function mix_fiscal_consulta_rapida(string $busca, ?int $connectionId = null, ?int $empresaCodigo = null): array
{
    $config = mix_fiscal_config();
    $busca = trim($busca);
    if ($busca === '') {
        return ['ok' => false, 'rows' => [], 'total' => 0, 'error' => 'Informe código de barras ou descrição.'];
    }
    if (!(int) ($config['enabled'] ?? 0)) {
        return ['ok' => false, 'rows' => [], 'total' => 0, 'error' => 'Integração Mix Fiscal desativada.'];
    }
    if (!mix_fiscal_has_method($config, 'api')) {
        return ['ok' => false, 'rows' => [], 'total' => 0, 'error' => 'Ative o método API (ou Ambos) em Mix Fiscal.'];
    }
    if (mix_fiscal_api_key($config) === '') {
        return ['ok' => false, 'rows' => [], 'total' => 0, 'error' => 'Informe a API Key do Mix Fiscal.'];
    }

    $connectionId = $connectionId ?: (int) ($config['connection_id'] ?? 0) ?: null;
    $empresaCodigo = $empresaCodigo ?: (int) ($config['empresa_codigo'] ?? 0) ?: null;
    $empresas = mix_fiscal_empresas($connectionId);
    if (!$empresas['ok']) {
        return ['ok' => false, 'rows' => [], 'total' => 0, 'error' => $empresas['error'] ?? 'Falha ao carregar empresas'];
    }
    $empresa = null;
    foreach ($empresas['empresas'] as $e) {
        if ($empresaCodigo && (int) $e['Codigo'] === (int) $empresaCodigo) {
            $empresa = $e;
            break;
        }
    }
    if (!$empresa) {
        $empresa = $empresas['empresas'][0] ?? null;
    }
    if (!$empresa) {
        return ['ok' => false, 'rows' => [], 'total' => 0, 'error' => 'Nenhuma empresa encontrada.'];
    }
    $regime = mix_fiscal_regime_from_empresa($empresa);
    $cnpj = preg_replace('/\D+/', '', (string) ($empresa['CNPJ'] ?? '')) ?: (string) ($config['cnpj_empresa'] ?? '');
    $ufEntrada = strtoupper(trim((string) ($config['uf_entrada'] ?? ''))) ?: null;
    $ufSaida = strtoupper(trim((string) ($config['uf_saida'] ?? ''))) ?: null;

    $ean = '';
    $descricao = '';
    $codigoInterno = '';
    $digits = preg_replace('/\D+/', '', $busca) ?? '';
    if (preg_match('/^\d{8,14}$/', $digits) && preg_match('/^\d+$/', trim($busca))) {
        $ean = $digits;
    } elseif (preg_match('/^\d{1,7}$/', trim($busca))) {
        $codigoInterno = trim($busca);
        // tenta resolver EAN/descrição no ERP
        $conn = find_connection((int) ($empresas['connection_id'] ?? 0));
        if ($conn) {
            try {
                $pdo = mysql_pdo($conn);
                $st = $pdo->prepare("SELECT Codigo, Descricao, CodigoBarras, Referencia
                    FROM produtos WHERE Codigo = ? OR CodigoBarras = ? LIMIT 1");
                $st->execute([$codigoInterno, $codigoInterno]);
                $p = $st->fetch(PDO::FETCH_ASSOC);
                if ($p) {
                    $codigoInterno = (string) $p['Codigo'];
                    $ean = preg_replace('/\D+/', '', (string) ($p['CodigoBarras'] ?? '')) ?: '';
                    $descricao = (string) ($p['Descricao'] ?? '');
                    if (strlen($ean) < 8) {
                        $ean = '';
                    }
                } else {
                    $descricao = $busca;
                }
            } catch (Throwable $e) {
                $descricao = $busca;
            }
        } else {
            $descricao = $busca;
        }
    } else {
        $descricao = $busca;
    }

    $queryBase = array_filter([
        'ean' => $ean !== '' ? $ean : null,
        'descricao' => ($ean === '' && $descricao !== '') ? $descricao : null,
        'codigosInternos' => ($ean === '' && $descricao === '' && $codigoInterno !== '') ? $codigoInterno : null,
    ], static fn ($v) => $v !== null && $v !== '');

    if (!$queryBase) {
        // fallback: manda descrição mesmo se vazia após resolução
        $queryBase['descricao'] = $busca;
    }

    $queryIcms = $queryBase + array_filter([
        'cnpj_empresa' => $cnpj !== '' ? $cnpj : null,
        'ufEntrada' => $ufEntrada,
        'ufSaida' => $ufSaida,
        'withPisCofins' => 'true',
    ], static fn ($v) => $v !== null && $v !== '');

    $t0 = microtime(true);
    $pisRes = mix_fiscal_api_request('GET', '/consultas/produtos_mix/pis', $queryBase, null, $config);
    $icmsRes = mix_fiscal_api_request('GET', '/consultas/produtos_mix/icms/v2', $queryIcms, null, $config);
    $cbsRes = mix_fiscal_api_request('GET', '/consultas/produtos_mix/cbs_ibs', $queryBase, null, $config);
    $timeMs = round((microtime(true) - $t0) * 1000, 1);

    $anyOk = $pisRes['ok'] || $icmsRes['ok'] || $cbsRes['ok'];
    if (!$anyOk) {
        $err = $pisRes['error'] ?: ($icmsRes['error'] ?: ($cbsRes['error'] ?: 'Falha na API Mix Fiscal'));
        return ['ok' => false, 'rows' => [], 'total' => 0, 'error' => $err, 'meta' => [
            'time_ms' => $timeMs,
            'pis_status' => $pisRes['status'],
            'icms_status' => $icmsRes['status'],
            'cbs_status' => $cbsRes['status'],
        ]];
    }

    $pisItems = mix_fiscal_api_list_items($pisRes['ok'] ? $pisRes['body'] : []);
    $icmsItems = mix_fiscal_api_list_items($icmsRes['ok'] ? $icmsRes['body'] : []);
    $cbsItems = mix_fiscal_api_list_items($cbsRes['ok'] ? $cbsRes['body'] : []);

    $rowKey = static function (array $item): string {
        $cod = (string) ($item['cod_item'] ?? $item['codigo_produto'] ?? $item['codigo'] ?? '');
        $eanK = preg_replace('/\D+/', '', (string) ($item['ean'] ?? $item['cod_barra'] ?? '')) ?: '';
        $desc = mb_strtolower(trim((string) ($item['descr_item'] ?? $item['descritivo_produto'] ?? $item['descricao'] ?? '')));
        if ($cod !== '') {
            return 'c:' . $cod;
        }
        if ($eanK !== '') {
            return 'e:' . $eanK;
        }
        if ($desc !== '') {
            return 'd:' . $desc;
        }
        return 'x:' . md5(json_encode($item));
    };

    /** @var array<string,array<string,mixed>> $map */
    $map = [];
    $ensure = static function (string $key) use (&$map): void {
        if (!isset($map[$key])) {
            $map[$key] = [
                'codigo' => '',
                'descricao' => '',
                'ean' => '',
                'ncm' => '',
                'cest' => '',
                'imagem' => '',
                'descricao_externa' => '',
                'pis_cst' => '',
                'pis_alq' => null,
                'cofins_cst' => '',
                'cofins_alq' => null,
                'natureza' => '',
                'cst_icms' => '',
                'csosn' => '',
                'aliq_icms' => null,
                'red_base_icms' => null,
                'base_icms' => null,
                'aliq_st' => null,
                'mva' => null,
                'tipo_mva' => '',
                'cbenef' => '',
                'reforma_cst' => '',
                'cbs_cclass' => '',
                'cbs_alq' => null,
                'cbs_rbc' => null,
                'ibs_alq' => null,
                'ibs_rbc' => null,
                'ibs_alq_mun' => null,
                'is_cclass' => '',
                'is_alq' => null,
                'fundamento_cbs' => '',
                'fundamento_ibs' => '',
            ];
        }
    };

    foreach ($pisItems as $item) {
        $k = $rowKey($item);
        $ensure($k);
        $map[$k]['codigo'] = (string) ($item['cod_item'] ?? $map[$k]['codigo']);
        $map[$k]['descricao'] = (string) ($item['descr_item'] ?? $map[$k]['descricao']);
        $map[$k]['ncm'] = (string) ($item['cod_ncm'] ?? $map[$k]['ncm']);
        $map[$k]['cest'] = (string) ($item['cest'] ?? $map[$k]['cest']);
        $map[$k]['imagem'] = (string) ($item['url_imagem'] ?? $map[$k]['imagem']);
        $map[$k]['descricao_externa'] = (string) ($item['descricao_externa'] ?? $map[$k]['descricao_externa']);
        $map[$k]['pis_cst'] = (string) ($item['cst_saida_pis'] ?? $item['cst_entrada_pis'] ?? '');
        $map[$k]['pis_alq'] = isset($item['aliq_saida_pis']) ? (float) $item['aliq_saida_pis']
            : (isset($item['aliq_entrada_pis']) ? (float) $item['aliq_entrada_pis'] : null);
        $map[$k]['cofins_cst'] = (string) ($item['cst_saida_cofins'] ?? $item['cst_entrada_cofins'] ?? '');
        $map[$k]['cofins_alq'] = isset($item['aliq_saida_cofins']) ? (float) $item['aliq_saida_cofins']
            : (isset($item['aliq_entrada_cofins']) ? (float) $item['aliq_entrada_cofins'] : null);
        $map[$k]['natureza'] = (string) ($item['nat_rec'] ?? '');
    }

    foreach ($icmsItems as $item) {
        $k = $rowKey($item);
        $ensure($k);
        $map[$k]['codigo'] = (string) ($item['cod_item'] ?? $map[$k]['codigo']);
        $map[$k]['descricao'] = (string) ($item['descr_item'] ?? $map[$k]['descricao']);
        $map[$k]['ncm'] = (string) ($item['cod_ncm'] ?? $map[$k]['ncm']);
        $map[$k]['cest'] = (string) ($item['cest'] ?? $map[$k]['cest']);
        $map[$k]['imagem'] = (string) ($item['url_imagem'] ?? $map[$k]['imagem']);
        $map[$k]['descricao_externa'] = (string) ($item['descricao_externa'] ?? $map[$k]['descricao_externa']);
        $map[$k]['cst_icms'] = (string) ($item['cst_icms'] ?? '');
        $map[$k]['csosn'] = (string) ($item['csosn'] ?? $item['csosn_sn'] ?? $item['csosn_sn_nfe_entrada'] ?? '');
        $map[$k]['aliq_icms'] = isset($item['aliq_icms']) ? (float) $item['aliq_icms'] : null;
        $map[$k]['red_base_icms'] = isset($item['red_base_icms']) ? (float) $item['red_base_icms'] : null;
        if ($map[$k]['red_base_icms'] !== null) {
            $map[$k]['base_icms'] = round(100 - (float) $map[$k]['red_base_icms'], 3);
        }
        $map[$k]['aliq_st'] = isset($item['aliq_st']) ? (float) $item['aliq_st'] : null;
        $map[$k]['mva'] = isset($item['mva']) ? (float) $item['mva'] : null;
        $map[$k]['tipo_mva'] = (string) ($item['tipo_mva'] ?? '');
        $map[$k]['cbenef'] = (string) ($item['cBenef'] ?? $item['cbenef'] ?? '');
        if ($map[$k]['natureza'] === '' && isset($item['nat_rec'])) {
            $map[$k]['natureza'] = (string) $item['nat_rec'];
        }
        // ICMS v2 com withPisCofins pode trazer PIS
        if ($map[$k]['pis_cst'] === '' && isset($item['cst_saida_pis'])) {
            $map[$k]['pis_cst'] = (string) $item['cst_saida_pis'];
            $map[$k]['pis_alq'] = isset($item['aliq_saida_pis']) ? (float) $item['aliq_saida_pis'] : null;
            $map[$k]['cofins_cst'] = (string) ($item['cst_saida_cofins'] ?? '');
            $map[$k]['cofins_alq'] = isset($item['aliq_saida_cofins']) ? (float) $item['aliq_saida_cofins'] : null;
        }
    }

    foreach ($cbsItems as $item) {
        $k = $rowKey($item);
        $ensure($k);
        $map[$k]['codigo'] = (string) ($item['codigo_produto'] ?? $item['cod_item'] ?? $map[$k]['codigo']);
        $map[$k]['descricao'] = (string) ($item['descritivo_produto'] ?? $item['descr_item'] ?? $map[$k]['descricao']);
        $map[$k]['ean'] = preg_replace('/\D+/', '', (string) ($item['ean'] ?? '')) ?: $map[$k]['ean'];
        $map[$k]['ncm'] = (string) ($item['ncm'] ?? $item['cod_ncm'] ?? $map[$k]['ncm']);
        $map[$k]['imagem'] = (string) ($item['url_imagem'] ?? $map[$k]['imagem']);
        $map[$k]['descricao_externa'] = (string) ($item['descricao_externa'] ?? $map[$k]['descricao_externa']);
        $map[$k]['reforma_cst'] = (string) ($item['cst_cbs_ibs'] ?? $item['cst_ibs_cbs'] ?? '');
        $map[$k]['cbs_cclass'] = (string) ($item['cclasstrib'] ?? '');
        $map[$k]['cbs_alq'] = isset($item['alq_cbs']) ? (float) $item['alq_cbs'] : null;
        $map[$k]['cbs_rbc'] = isset($item['rbc_cbs']) ? (float) $item['rbc_cbs'] : null;
        $map[$k]['ibs_alq'] = isset($item['alq_ibs']) ? (float) $item['alq_ibs'] : null;
        $map[$k]['ibs_rbc'] = isset($item['rbc_ibs']) ? (float) $item['rbc_ibs'] : null;
        $map[$k]['ibs_alq_mun'] = isset($item['alq_ibs_mun']) ? (float) $item['alq_ibs_mun'] : null;
        $map[$k]['is_cclass'] = (string) ($item['cclasstrib_is'] ?? '');
        $map[$k]['is_alq'] = isset($item['alq_is']) ? (float) $item['alq_is'] : null;
        $map[$k]['fundamento_cbs'] = (string) ($item['cbs_fundamento_legal'] ?? '');
        $map[$k]['fundamento_ibs'] = (string) ($item['ibs_fundamento_legal'] ?? '');
    }

    if ($ean !== '' && $map) {
        foreach ($map as &$row) {
            if ($row['ean'] === '') {
                $row['ean'] = $ean;
            }
        }
        unset($row);
    }

    $rows = array_values($map);
    usort($rows, static fn ($a, $b) => strnatcasecmp((string) $a['codigo'], (string) $b['codigo']));

    return [
        'ok' => true,
        'rows' => $rows,
        'total' => count($rows),
        'regime' => $regime,
        'empresa' => [
            'Codigo' => $empresa['Codigo'],
            'RazaoSocial' => $empresa['RazaoSocial'],
            'NomeFantasia' => $empresa['NomeFantasia'],
            'CNPJ' => $empresa['CNPJ'],
            'CRT' => $empresa['CRT'],
        ],
        'query' => [
            'busca' => $busca,
            'ean' => $ean,
            'descricao' => $descricao,
            'codigo_interno' => $codigoInterno,
            'cnpj' => $cnpj,
        ],
        'meta' => [
            'time_ms' => $timeMs,
            'pis_ok' => $pisRes['ok'],
            'icms_ok' => $icmsRes['ok'],
            'cbs_ok' => $cbsRes['ok'],
            'pis_status' => $pisRes['status'],
            'icms_status' => $icmsRes['status'],
            'cbs_status' => $cbsRes['status'],
            'pis_count' => count($pisItems),
            'icms_count' => count($icmsItems),
            'cbs_count' => count($cbsItems),
        ],
    ];
}


/**
 * Busca url_imagem na API Mix (consulta PIS por EAN) para uma lista de produtos.
 *
 * @param list<array{codigo?:int|string,ean?:string,codigo_barras?:string}> $produtos
 * @return array{ok:bool,map:array<string,array{url:string,descricao?:string}>,error?:string,meta?:array}
 */
function mix_fiscal_buscar_imagens_api(array $produtos, ?array $config = null): array
{
    $config ??= mix_fiscal_config();
    if (!(int) ($config['enabled'] ?? 0) || !mix_fiscal_has_method($config, 'api')) {
        return ['ok' => false, 'map' => [], 'error' => 'API Mix Fiscal n�o est� ativa.'];
    }
    if (mix_fiscal_api_key($config) === '') {
        return ['ok' => false, 'map' => [], 'error' => 'Informe a API Key do Mix Fiscal.'];
    }

    $map = [];
    $okCount = 0;
    $failCount = 0;
    $seenEan = [];
    $limit = 0;
    foreach ($produtos as $p) {
        if ($limit >= 50) {
            break;
        }
        $codigo = (string) ($p['codigo'] ?? $p['codigo_produto'] ?? '');
        $ean = preg_replace('/\D+/', '', (string) ($p['ean'] ?? $p['codigo_barras'] ?? '')) ?: '';
        if ($ean === '' || strlen($ean) < 8) {
            continue;
        }
        if (isset($seenEan[$ean])) {
            if ($codigo !== '' && isset($map[$seenEan[$ean]])) {
                $map[$codigo] = $map[$seenEan[$ean]];
            }
            continue;
        }
        $limit++;
        $res = mix_fiscal_api_request('GET', '/consultas/produtos_mix/pis', ['ean' => $ean], null, $config);
        if (!$res['ok']) {
            $failCount++;
            continue;
        }
        $items = mix_fiscal_api_list_items($res['body']);
        $url = '';
        $desc = '';
        foreach ($items as $item) {
            $url = trim((string) ($item['url_imagem'] ?? ''));
            if ($url !== '') {
                $desc = (string) ($item['descr_item'] ?? $item['descricao_externa'] ?? '');
                break;
            }
        }
        $seenEan[$ean] = $codigo !== '' ? $codigo : $ean;
        if ($url === '') {
            $failCount++;
            continue;
        }
        $payload = ['url' => $url, 'descricao' => $desc, 'ean' => $ean];
        if ($codigo !== '') {
            $map[$codigo] = $payload;
        }
        $map['ean:' . $ean] = $payload;
        $okCount++;
    }

    return [
        'ok' => true,
        'map' => $map,
        'meta' => [
            'encontradas' => $okCount,
            'sem_imagem' => $failCount,
            'consultadas' => $limit,
        ],
    ];
}

/**
 * Baixa bytes de uma URL de imagem.
 *
 * @return array{ok:bool,bytes?:string,mime?:string,error?:string}
 */
function mix_fiscal_download_imagem(string $url): array
{
    $url = trim($url);
    if ($url === '' || !preg_match('#^https?://#i', $url)) {
        return ['ok' => false, 'error' => 'URL de imagem inv�lida.'];
    }
    $raw = '';
    $mime = '';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_USERAGENT => 'Reltorios-MixFiscal/1.0',
        ]);
        $raw = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $ctype = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($err !== '') {
            return ['ok' => false, 'error' => $err];
        }
        if ($status < 200 || $status >= 300 || $raw === '') {
            return ['ok' => false, 'error' => "Falha ao baixar imagem (HTTP {$status})."];
        }
        $mime = strtolower(trim(explode(';', $ctype)[0] ?? ''));
    } else {
        $raw = (string) @file_get_contents($url);
        if ($raw === '') {
            return ['ok' => false, 'error' => 'Falha ao baixar imagem.'];
        }
    }

    if ($mime === '' || !str_starts_with($mime, 'image/')) {
        $mime = mix_fiscal_detect_image_mime($raw) ?: 'image/jpeg';
    }
    if (!str_starts_with($mime, 'image/')) {
        return ['ok' => false, 'error' => 'Conte�do baixado n�o � imagem.'];
    }
    if (strlen($raw) > 8 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Imagem maior que 8 MB.'];
    }
    return ['ok' => true, 'bytes' => $raw, 'mime' => $mime];
}

function mix_fiscal_detect_image_mime(string $bytes): ?string
{
    if (str_starts_with($bytes, "\xFF\xD8\xFF")) {
        return 'image/jpeg';
    }
    if (str_starts_with($bytes, "\x89PNG\r\n\x1A\n")) {
        return 'image/png';
    }
    if (str_starts_with($bytes, 'GIF87a') || str_starts_with($bytes, 'GIF89a')) {
        return 'image/gif';
    }
    if (str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP') {
        return 'image/webp';
    }
    return null;
}

/**
 * Importa imagens Mix para imgprodutos (BLOB no MyCommerce).
 *
 * @param list<array{codigo:int|string,url:string,ean?:string,descricao?:string}> $itens
 * @return array{ok:bool,importados:int,pulados:int,erros:list<string>,rows?:list<array>}
 */
function mix_fiscal_importar_imagens(array $itens, ?int $connectionId = null, bool $substituir = false): array
{
    $config = mix_fiscal_config();
    $connectionId = $connectionId ?: (int) ($config['connection_id'] ?? 0) ?: null;
    $conn = $connectionId ? find_connection($connectionId) : null;
    if (!$conn) {
        return ['ok' => false, 'importados' => 0, 'pulados' => 0, 'erros' => ['Conex�o inv�lida.']];
    }

    try {
        $pdo = mysql_pdo($conn);
    } catch (Throwable $e) {
        return ['ok' => false, 'importados' => 0, 'pulados' => 0, 'erros' => [$e->getMessage()]];
    }

    $importados = 0;
    $pulados = 0;
    $erros = [];
    $rowsOut = [];

    foreach ($itens as $item) {
        $codigo = (int) ($item['codigo'] ?? $item['codigo_produto'] ?? 0);
        $url = trim((string) ($item['url'] ?? $item['imagem_mix_url'] ?? ''));
        if ($codigo <= 0 || $url === '') {
            $pulados++;
            continue;
        }

        $extKey = substr(hash('sha256', $url), 0, 40);
        $existsExt = $pdo->prepare("SELECT Codigo FROM imgprodutos
            WHERE CodigoProduto = ? AND CodigoImportadoExterno = ? AND IFNULL(Img_Excluida,0)=0
            LIMIT 1");
        $existsExt->execute([$codigo, $extKey]);
        if ($existsExt->fetchColumn()) {
            $pulados++;
            $rowsOut[] = ['codigo' => $codigo, 'status' => 'ja_importada'];
            continue;
        }

        if (!$substituir) {
            $existsAny = $pdo->prepare("SELECT Codigo FROM imgprodutos
                WHERE CodigoProduto = ? AND IFNULL(Img_Excluida,0)=0 AND Imagem IS NOT NULL
                LIMIT 1");
            $existsAny->execute([$codigo]);
            if ($existsAny->fetchColumn()) {
                $pulados++;
                $rowsOut[] = ['codigo' => $codigo, 'status' => 'ja_tem_imagem'];
                continue;
            }
        }

        $dl = mix_fiscal_download_imagem($url);
        if (!$dl['ok']) {
            $erros[] = "Produto {$codigo}: " . ($dl['error'] ?? 'falha download');
            continue;
        }

        $ean = preg_replace('/\D+/', '', (string) ($item['ean'] ?? '')) ?: '';
        $desc = trim((string) ($item['descricao'] ?? ''));
        $descritivo = mb_substr(trim(($ean !== '' ? $ean . ' ' : '') . ($desc !== '' ? $desc : 'Mix Fiscal')), 0, 150);
        $pesoKb = (int) ceil(strlen($dl['bytes']) / 1024);
        $urlDb = mb_substr($url, 0, 200);

        $seqSt = $pdo->prepare('SELECT COALESCE(MAX(Sequencia), 0) + 1 FROM imgprodutos WHERE CodigoProduto = ?');
        $seqSt->execute([$codigo]);
        $seq = (int) $seqSt->fetchColumn();

        $ins = $pdo->prepare('INSERT INTO imgprodutos
            (CodigoProduto, Sequencia, Imagem, Descritivo, Url, Img_Excluida, ordem_imagem, Peso_KB, Comprimido, CodigoImportadoExterno, PDF, ExibeNosDadosTecnicos, ip_PadraoTotem)
            VALUES (?, ?, ?, ?, ?, 0, ?, ?, 0, ?, 0, 0, 0)');
        $ins->execute([
            $codigo,
            $seq,
            $dl['bytes'],
            $descritivo,
            $urlDb,
            $seq,
            $pesoKb,
            $extKey,
        ]);
        $newId = (int) $pdo->lastInsertId();
        $importados++;
        $rowsOut[] = [
            'codigo' => $codigo,
            'status' => 'ok',
            'imagem_sistema_id' => $newId,
            'peso_kb' => $pesoKb,
        ];
    }

    return [
        'ok' => $importados > 0 || ($pulados > 0 && !$erros),
        'importados' => $importados,
        'pulados' => $pulados,
        'erros' => $erros,
        'rows' => $rowsOut,
    ];
}

/**
 * Retorna blob de imagem do produto (imgprodutos).
 *
 * @return array{ok:bool,bytes?:string,mime?:string,error?:string}
 */
function mix_fiscal_produto_imagem_blob(?int $connectionId, ?int $imagemId = null, ?int $codigoProduto = null): array
{
    $config = mix_fiscal_config();
    $connectionId = $connectionId ?: (int) ($config['connection_id'] ?? 0) ?: null;
    $conn = $connectionId ? find_connection($connectionId) : null;
    if (!$conn) {
        return ['ok' => false, 'error' => 'Conex�o inv�lida'];
    }
    try {
        $pdo = mysql_pdo($conn);
        if ($imagemId) {
            $st = $pdo->prepare('SELECT Imagem FROM imgprodutos WHERE Codigo = ? AND IFNULL(Img_Excluida,0)=0 LIMIT 1');
            $st->execute([$imagemId]);
        } elseif ($codigoProduto) {
            $st = $pdo->prepare('SELECT Imagem FROM imgprodutos
                WHERE CodigoProduto = ? AND IFNULL(Img_Excluida,0)=0 AND Imagem IS NOT NULL
                ORDER BY COALESCE(ordem_imagem, Codigo) ASC LIMIT 1');
            $st->execute([$codigoProduto]);
        } else {
            return ['ok' => false, 'error' => 'Informe o produto ou a imagem.'];
        }
        $blob = $st->fetchColumn();
        if ($blob === false || $blob === null || $blob === '') {
            return ['ok' => false, 'error' => 'Imagem n�o encontrada.'];
        }
        if (is_resource($blob)) {
            $blob = stream_get_contents($blob);
        }
        $bytes = (string) $blob;
        $mime = mix_fiscal_detect_image_mime($bytes) ?: 'image/jpeg';
        return ['ok' => true, 'bytes' => $bytes, 'mime' => $mime];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}


