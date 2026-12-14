<?php
$__insightRoot = is_file(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php')
    ? dirname(__DIR__)
    : dirname(__DIR__, 2);
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) {
    require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';
}
require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'report_packages.php';

/**
 * Provisão / Fluxo de Contas
 * Espelha o relatório ERP: saldo das contas correntes + lançamentos diários
 * (receber / pagar) com saldo projetado. Filtro: em aberto, quitadas ou todas.
 */
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) { require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php'; }

$dateFields = encode_date_fields([
    'Vencimento' => 'DataRef',
]);

$statusExpr = "{{status_fluxo|Em aberto (a pagar/receber)=COALESCE(raw.Quitado,0)=0|Quitadas (pagas/recebidas)=raw.Quitado=1|Todas=1=1}}";
$valorExpr = "{{base_valor|Valor pendente=COALESCE(ValorPendente,0)|Valor título=COALESCE(Valor,0)|Valor pago/recebido=COALESCE(ValorPago,0)}}";

$sql = <<<SQL
SELECT
    'CONTA' AS TipoLinha,
    NULL AS DataRef,
    contascorrentes.Codigo AS CodigoConta,
    IFNULL(NULLIF(TRIM(contascorrentes.Apelido), ''), contascorrentes.Banco) AS NomeConta,
    contascorrentes.Agencia,
    contascorrentes.ContaCorrente AS NumeroConta,
    COALESCE(contascorrentes.Saldo, 0) AS SaldoConta,
    0 AS Receber,
    0 AS ChqReceb,
    0 AS Credito,
    0 AS Pagar,
    0 AS ChqEmit,
    0 AS Debito,
    0 AS CartaoEmit,
    1 AS ExibeFluxoContas
FROM contascorrentes
WHERE contascorrentes.Empresa IN ({{empresas}})
  AND COALESCE(contascorrentes.Excluido, 0) = 0

UNION ALL

SELECT
    'FLUXO' AS TipoLinha,
    fluxo.DataRef,
    NULL AS CodigoConta,
    NULL AS NomeConta,
    NULL AS Agencia,
    NULL AS NumeroConta,
    NULL AS SaldoConta,
    fluxo.Receber,
    fluxo.ChqReceb,
    (fluxo.Receber + fluxo.ChqReceb) AS Credito,
    fluxo.Pagar,
    fluxo.ChqEmit,
    (fluxo.Pagar - fluxo.ChqEmit) AS Debito,
    fluxo.CartaoEmit,
    1 AS ExibeFluxoContas
FROM (
    SELECT
        raw.DataRef,
        SUM(raw.Receber) AS Receber,
        SUM(raw.ChqReceb) AS ChqReceb,
        SUM(raw.Pagar) AS Pagar,
        SUM(raw.ChqEmit) AS ChqEmit,
        SUM(raw.CartaoEmit) AS CartaoEmit
    FROM (
        SELECT
            contasareceber.Vencimento AS DataRef,
            CASE
                WHEN UPPER(IFNULL(contasareceber.Modalidade, '')) LIKE '%CHEQUE%'
                THEN 0
                ELSE ({$valorExpr})
            END AS Receber,
            CASE
                WHEN UPPER(IFNULL(contasareceber.Modalidade, '')) LIKE '%CHEQUE%'
                THEN ({$valorExpr})
                ELSE 0
            END AS ChqReceb,
            0 AS Pagar,
            0 AS ChqEmit,
            0 AS CartaoEmit,
            contasareceber.Quitado AS Quitado
        FROM contasareceber
        WHERE contasareceber.Cancelada IS NULL
          AND contasareceber.Empresa IN ({{empresas}})

        UNION ALL

        SELECT
            contasapagar.Vencimento AS DataRef,
            0 AS Receber,
            0 AS ChqReceb,
            CASE
                WHEN UPPER(IFNULL(contasapagar.Modalidade, '')) LIKE '%CHEQUE%'
                THEN 0
                ELSE ({$valorExpr})
            END AS Pagar,
            CASE
                WHEN UPPER(IFNULL(contasapagar.Modalidade, '')) LIKE '%CHEQUE%'
                THEN ({$valorExpr})
                ELSE 0
            END AS ChqEmit,
            CASE
                WHEN UPPER(IFNULL(contasapagar.Modalidade, '')) LIKE '%CARTAO%'
                  OR UPPER(IFNULL(contasapagar.Modalidade, '')) LIKE '%CARTÃO%'
                THEN ({$valorExpr})
                ELSE 0
            END AS CartaoEmit,
            contasapagar.Quitado AS Quitado
        FROM contasapagar
        WHERE contasapagar.Cancelada IS NULL
          AND contasapagar.Empresa IN ({{empresas}})
    ) AS raw
    WHERE {$statusExpr}
    GROUP BY raw.DataRef
) AS fluxo
WHERE {{periodo}}

ORDER BY TipoLinha, DataRef, CodigoConta
SQL;

$sql = sql_clean($sql);
if ($err = sql_validate($sql)) {
    fwrite(STDERR, "validação: {$err}\n");
    if (!empty($GLOBALS['SEED_CONNECTION_ID'])) { return; }
    exit(1);
}

$pdo = db();
$userId = (int) $pdo->query("SELECT id FROM users WHERE email = 'teste@teste.com'")->fetchColumn();
$connIds = seed_target_connection_ids();
if (!$connIds) {
    if (!seed_quiet()) {
        fwrite(STDERR, "nenhuma conexão\n");
    }
    return;
}

$title = 'Fluxo de Contas';
$existing = $pdo->query('SELECT id FROM reports WHERE title = ' . $pdo->quote($title))->fetchColumn();
$data = [
    'title' => $title,
    'description' => 'Provisão de fluxo: saldo das contas correntes e lançamentos diários a receber/pagar, com filtro em aberto, quitadas ou todas.',
    'category' => 'Financeiro',
    'connection_id' => (int) ($connIds[0] ?? 0),
    'sql_query' => $sql,
    'date_fields' => $dateFields,
];

if ($existing) {
    $id = (int) $existing;
    $data['id'] = $id;
    $pdo->prepare("UPDATE reports SET title=:title, description=:description, category=:category, connection_id=:connection_id,
        sql_query=:sql_query, date_fields=:date_fields, updated_at=datetime('now','localtime') WHERE id=:id")->execute($data);
} else {
    $data['created_by'] = $userId ?: null;
    $pdo->prepare('INSERT INTO reports (title, description, category, connection_id, sql_query, date_fields, created_by)
        VALUES (:title, :description, :category, :connection_id, :sql_query, :date_fields, :created_by)')->execute($data);
    $id = (int) $pdo->lastInsertId();
}

if (!empty($GLOBALS['SEED_CONNECTION_ID'])) {
    $link = $pdo->prepare('INSERT OR IGNORE INTO report_connections (report_id, connection_id) VALUES (?, ?)');
    foreach ($connIds as $cid) {
        $link->execute([$id, (int) $cid]);
    }
} else {
    $pdo->prepare('DELETE FROM report_connections WHERE report_id = ?')->execute([$id]);
    $link = $pdo->prepare('INSERT INTO report_connections (report_id, connection_id) VALUES (?, ?)');
    foreach ($connIds as $cid) {
        $link->execute([$id, $cid]);
    }
}

if ($id > 0) {
    db()->prepare('UPDATE reports SET package_key = ? WHERE id = ? AND (package_key = \'\' OR package_key IS NULL)')->execute(['mycommerce:fluxo_contas', $id]);
    db()->prepare('UPDATE reports SET package_key = ? WHERE id = ?')->execute(['mycommerce:fluxo_contas', $id]);
}
echo "relatório id={$id}\n";
$report = $pdo->query("SELECT * FROM reports WHERE id = {$id}")->fetch();
$req = report_request($report, [
    'c' => [
        'periodo' => 'Vencimento',
        'status_fluxo' => 'Em aberto (a pagar/receber)',
        'base_valor' => 'Valor pendente',
    ],
    'p' => ['data_inicio' => '2026-12-07', 'data_fim' => '2027-01-31'],
    'b' => [(int) ($connIds[0] ?? 1)],
]);
$res = run_report($req['sql'], $req, 5000);
echo 'linhas: ', count($res['rows']), " · {$res['time_ms']} ms\n";
foreach ($res['sources'] as $s) {
    echo "  {$s['name']}: {$s['rows']}", $s['error'] ? " ERRO {$s['error']}" : '', "\n";
}
if (!empty($res['error'])) {
    echo "ERRO: {$res['error']}\n";
}
$c = array_flip($res['columns'] ?? []);
$contas = 0; $fluxo = 0; $saldo = 0;
foreach ($res['rows'] as $r) {
    if (($r[$c['TipoLinha']] ?? '') === 'CONTA') {
        $contas++;
        $saldo += (float) $r[$c['SaldoConta']];
    } else {
        $fluxo++;
    }
}
echo "contas={$contas} saldo={$saldo} dias_fluxo={$fluxo}\n";
if ($res['rows']) {
    echo 'cols: ', implode(', ', $res['columns']), "\n";
}
