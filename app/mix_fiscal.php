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
 * @return array{ok:bool,rows:array,total:int,resumo:array,regime:array,empresa?:array,error?:string}
 */
function mix_fiscal_confronto(int $limit = 80, ?int $connectionId = null, ?int $empresaCodigo = null, string $somenteDivergentes = '1'): array
{
    $config = mix_fiscal_config();
    $connectionId = $connectionId ?: (int) ($config['connection_id'] ?? 0) ?: null;
    $empresaCodigo = $empresaCodigo ?: (int) ($config['empresa_codigo'] ?? 0) ?: null;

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
        $camposSistema = 'Cst_Pis_LP, Aliq_Pis_LP, Cst_Cofins_LP, Aliq_Cofins_LP, AliquotaICMS, BaseCalculoICMS, CodigoCF, p_CodigoCBS, p_CodigoIBS, p_CodigoIS';
    } else {
        $pisCstSys = "IFNULL(p.CST_PIS, '')";
        $pisAlqSys = 'ROUND(COALESCE(p.Aliq_PIS, 0), 3)';
        $cofCstSys = "IFNULL(p.CST_COFINS, '')";
        $cofAlqSys = 'ROUND(COALESCE(p.Aliq_COFINS, 0), 3)';
        $camposSistema = 'CST_PIS, Aliq_PIS, CST_COFINS, Aliq_COFINS, AliquotaICMS, BaseCalculoICMS, CodigoCF, p_CodigoCBS, p_CodigoIBS, p_CodigoIS';
    }

    $sql = <<<SQL
SELECT
    p.Codigo AS codigo_produto,
    CAST(IFNULL(p.Descricao, '') AS CHAR) AS descricao,
    REPLACE(IFNULL(p.NCM, ''), '.', '') AS ncm_sistema,
    IFNULL(v.ncm, '') AS ncm_mix,
    REPLACE(IFNULL(p.Cest, ''), '.', '') AS cest_sistema,
    REPLACE(IFNULL(i.cest, ''), '.', '') AS cest_mix,
    {$pisCstSys} AS pis_cst_sistema,
    IFNULL(v.pis_cst_s, '') AS pis_cst_mix,
    {$pisAlqSys} AS pis_alq_sistema,
    ROUND(COALESCE(v.pis_alq_s, 0), 3) AS pis_alq_mix,
    {$cofCstSys} AS cofins_cst_sistema,
    IFNULL(v.cofins_cst_s, '') AS cofins_cst_mix,
    {$cofAlqSys} AS cofins_alq_sistema,
    ROUND(COALESCE(v.cofins_alq_s, 0), 3) AS cofins_alq_mix,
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
    IFNULL(p.p_CodigoCBS, 0) AS cbs_codigo_sistema,
    IFNULL(p.p_CodigoIBS, 0) AS ibs_codigo_sistema,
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
    IFNULL(cst_is.cst_is_Codigo, '') AS is_cst_sistema,
    '' AS is_cst_mix,
    IFNULL(CAST(isp.is_cClassTrib AS CHAR), IFNULL(cclass_is.cclasstrib_is_Codigo, '')) AS is_cclass_sistema,
    '' AS is_cclass_mix,
    ROUND(COALESCE(isp.is_pIS, 0), 4) AS is_alq_sistema,
    NULL AS is_alq_mix,
    ROUND(COALESCE(isp.is_pISEspec, 0), 4) AS is_alq_espec_sistema,
    NULL AS is_alq_espec_mix
FROM produtos p
INNER JOIN mxf_vw_pis_cofins v ON v.codigo_produto = p.Codigo
LEFT JOIN mxf_vw_icms i ON i.codigo_produto = p.Codigo
LEFT JOIN cbs ON cbs.cbs_Sequencia = p.p_CodigoCBS AND IFNULL(cbs.cbs_Excluido, 0) = 0
LEFT JOIN ibs ON ibs.ibs_Sequencia = p.p_CodigoIBS AND IFNULL(ibs.ibs_Excluido, 0) = 0
LEFT JOIN is_parametrizacao isp ON isp.is_Sequencia = p.p_CodigoIS AND IFNULL(isp.is_Excluido, 0) = 0
LEFT JOIN cst_is ON cst_is.cst_is_Sequencia = isp.is_ID_CST
LEFT JOIN cclasstrib_is cclass_is ON cclass_is.cclasstrib_is_Sequencia = isp.is_cClassTrib
LEFT JOIN cst_cbs_ibs_reformatributaria cst_cbs ON cst_cbs.cst_cbs_ibs_Id = cbs.cbs_ID_CST
LEFT JOIN cst_cbs_ibs_reformatributaria cst_ibs ON cst_ibs.cst_cbs_ibs_Id = ibs.ibs_ID_CST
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
    $whereRegime = $isSimples
        ? "TRIM(LEADING '0' FROM IFNULL(p.CST_Simples, '')) <> TRIM(LEADING '0' FROM IFNULL(i.sss_csosn, ''))"
        : "(ROUND(COALESCE(p.AliquotaICMS, 0), 3) <> ROUND(COALESCE(i.sac_alq, 0), 3)
           OR (
                ROUND(COALESCE(p.AliquotaICMS, 0), 3) <> 0
                AND ROUND(COALESCE(i.sac_alq, 0), 3) <> 0
                AND ROUND(COALESCE(p.BaseCalculoICMS, 0), 3) <> ROUND(100 - COALESCE(i.sac_rbc, 0), 3)
           ))";
    $whereDiv = "({$whereCommon} OR {$whereRegime})";

    try {
        $pdo = mysql_pdo($conn);
        $countSql = 'SELECT COUNT(*) FROM produtos p
            INNER JOIN mxf_vw_pis_cofins v ON v.codigo_produto = p.Codigo
            LEFT JOIN mxf_vw_icms i ON i.codigo_produto = p.Codigo'
            . ($onlyDiv ? " WHERE {$whereDiv}" : '');
        $total = (int) $pdo->query($countSql)->fetchColumn();

        $pairedSql = $sql . ($onlyDiv ? " WHERE {$whereDiv}" : '') . " ORDER BY p.Codigo LIMIT {$limit}";
        $rawRows = $pdo->query($pairedSql)->fetchAll(PDO::FETCH_ASSOC);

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
            if ((string) $r['ncm_sistema'] !== (string) $r['ncm_mix']) {
                $flags[] = 'NCM';
                $resumo['ncm']++;
            }
            if ((string) $r['cest_sistema'] !== (string) $r['cest_mix']) {
                $flags[] = 'CEST';
                $resumo['cest']++;
            }
            if ((string) $r['pis_cst_sistema'] !== (string) $r['pis_cst_mix']
                || (float) $r['pis_alq_sistema'] !== (float) $r['pis_alq_mix']) {
                $flags[] = 'PIS';
                $resumo['pis']++;
            }
            if ((string) $r['cofins_cst_sistema'] !== (string) $r['cofins_cst_mix']
                || (float) $r['cofins_alq_sistema'] !== (float) $r['cofins_alq_mix']) {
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

            $mixHasReforma = ($r['reforma_cst_mix'] ?? '') !== ''
                || ($r['cbs_cclass_mix'] ?? '') !== ''
                || ($r['ibs_cclass_mix'] ?? '') !== ''
                || $r['cbs_alq_mix'] !== null
                || $r['ibs_alq_mix'] !== null;
            if ($mixHasReforma || (string) ($r['reforma_cst_sistema'] ?? '') !== '') {
                if ((string) ($r['reforma_cst_sistema'] ?? '') !== (string) ($r['reforma_cst_mix'] ?? '')) {
                    $flags[] = 'Reforma';
                    $resumo['reforma']++;
                }
            }
            if ($mixHasReforma || (string) ($r['cbs_cclass_sistema'] ?? '') !== '' || (float) ($r['cbs_alq_sistema'] ?? 0) !== 0.0) {
                $cbsDiff = (string) ($r['cbs_cclass_sistema'] ?? '') !== (string) ($r['cbs_cclass_mix'] ?? '')
                    || ($r['cbs_alq_mix'] !== null && (float) $r['cbs_alq_sistema'] !== (float) $r['cbs_alq_mix']);
                if ($cbsDiff) {
                    $flags[] = 'CBS';
                    $resumo['cbs']++;
                }
            }
            if ($mixHasReforma || (string) ($r['ibs_cclass_sistema'] ?? '') !== '' || (float) ($r['ibs_alq_sistema'] ?? 0) !== 0.0) {
                $ibsDiff = (string) ($r['ibs_cclass_sistema'] ?? '') !== (string) ($r['ibs_cclass_mix'] ?? '')
                    || ($r['ibs_alq_mix'] !== null && (float) $r['ibs_alq_sistema'] !== (float) $r['ibs_alq_mix']);
                if ($ibsDiff) {
                    $flags[] = 'IBS';
                    $resumo['ibs']++;
                }
            }
            $mixHasIs = ($r['is_cclass_mix'] ?? '') !== '' || ($r['is_cst_mix'] ?? '') !== '' || $r['is_alq_mix'] !== null;
            if ($mixHasIs || (string) ($r['is_cclass_sistema'] ?? '') !== '' || (float) ($r['is_alq_sistema'] ?? 0) !== 0.0) {
                $isDiff = (string) ($r['is_cclass_sistema'] ?? '') !== (string) ($r['is_cclass_mix'] ?? '')
                    || ($r['is_alq_mix'] !== null && (float) $r['is_alq_sistema'] !== (float) $r['is_alq_mix']);
                if ($isDiff) {
                    $flags[] = 'IS';
                    $resumo['is']++;
                }
            }

            if (!$flags) {
                $resumo['ok']++;
            }
            $r['divergencias'] = $flags;
            $r['tem_divergencia'] = $flags ? 1 : 0;
            $rows[] = $r;
        }

        // Totais reais de divergência (não só da página) — PIS/COFINS conforme regime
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
            'total_divergentes' => $total,
            'campos_sistema' => $camposSistema,
            'ibs_cbs_fonte' => $apiIbsCbsUsed ? 'api' : 'pendente',
        ];

        return [
            'ok' => true,
            'rows' => $rows,
            'total' => $total,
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
