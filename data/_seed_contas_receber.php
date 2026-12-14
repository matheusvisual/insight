<?php
$__insightRoot = is_file(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php')
    ? dirname(__DIR__)
    : dirname(__DIR__, 2);
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) {
    require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';
}
require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'report_packages.php';

/**
 * Contas a Receber
 * Espelha Contas a Pagar: filtro recebida/pendente, árvore plano→histórico→cliente,
 * inadimplência, clientes atrasados e total por modalidade.
 */
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) { require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php'; }

$dateFields = encode_date_fields([
    'Vencimento' => 'contasareceber.Vencimento',
    'Data de lançamento' => 'contasareceber.DataLancamento',
    'Data de quitação' => 'contasareceber.DataQuitacao',
    'Data de competência' => 'contasareceber.DataCompetencia',
]);

$status = "{{status_cr|Todas=1=1|A receber=COALESCE(contasareceber.Quitado,0)=0|Recebidas=contasareceber.Quitado=1}}";

$sql = <<<SQL
SELECT
    IF(COALESCE(contasareceber.Quitado, 0) = 1, 'Recebida', 'Pendente') AS Status,
    contasareceber.Sequencia,
    contasareceber.Empresa,
    contasareceber.Codigo AS CodigoCliente,
    contasareceber.RazaoSocial,
    clientes.NomeFantasia,
    contasareceber.NDocumento,
    contasareceber.Vencimento,
    contasareceber.VencimentoOriginal,
    contasareceber.DataLancamento,
    contasareceber.DataCompetencia,
    contasareceber.DataQuitacao,
    contasareceber.Valor,
    contasareceber.ValorOriginal,
    contasareceber.ValorPendente,
    contasareceber.ValorPago,
    contasareceber.Juro,
    contasareceber.Desconto,
    contasareceber.Quitado,
    contasareceber.Descricao,
    contasareceber.Npagamento AS NPagamento,
    contasareceber.QuantidadePagamentos,
    contasareceber.Modalidade,
    contasareceber.CodModalidade,
    contasareceber.Historico,
    UPPER(TRIM(IFNULL(plano_subcontas.Descricao, ''))) AS DescHistorico,
    UPPER(TRIM(IFNULL(plano_contas.Descricao, ''))) AS PlanoContasDescricao,
    plano_contas.ID AS PlanoContasId,
    (
        SELECT bt.Nomebanco
        FROM bloquetos_tamanho bt
        WHERE bt.Nbanco = contasareceber.Nbanco
          AND bt.Empresa = contasareceber.Empresa
        LIMIT 1
    ) AS NomeBanco,
    contasareceber.Nbanco,
    clientes.Cidade,
    clientes.UF,
    clientes.CPF,
    clientes.CNPJ,
    clientes.Telefone1,
    clientes.Telefone2,
    clientes.observacao AS ObservacaoCliente,
    clientes.CodigoVendedor AS CodigoVendedorCliente,
    clientes.Vendedor AS VendedorCliente,
    contasareceber.Observacao AS Obs,
    IF(
        contasareceber.NFAvulsa IS NULL,
        IFNULL(
            (
                SELECT ns.NF
                FROM notassaidas ns
                WHERE ns.nvenda = contasareceber.CodigoVenda
                  AND ns.cancelada IS NULL
                LIMIT 1
            ),
            (
                SELECT v2.NumeroNF
                FROM vendas v2
                WHERE v2.Codigo = contasareceber.CodigoVenda
                LIMIT 1
            )
        ),
        contasareceber.NFAvulsa
    ) AS NumeroNF,
    (
        SELECT ns.Data
        FROM notassaidas ns
        WHERE ns.nvenda = vendas.Codigo
          AND ns.cancelada IS NULL
        LIMIT 1
    ) AS DataFaturamento,
    (
        SELECT ns.DataSaida
        FROM notassaidas ns
        WHERE ns.nvenda = vendas.Codigo
          AND ns.cancelada IS NULL
        LIMIT 1
    ) AS DataSaida,
    (
        SELECT cx.Data
        FROM caixamovimentos cx
        WHERE cx.CodigoConta = contasareceber.Sequencia
        ORDER BY cx.Sequencia DESC
        LIMIT 1
    ) AS DataCx,
    contasareceber.CodigoVenda,
    vendas.CodigoVendedor,
    vendas.Vendedor,
    vendas.nserial AS NSerial,
    vendas.Observacao AS ObservacaoVenda,
    CASE
        WHEN COALESCE(contasareceber.Quitado, 0) = 0
             AND contasareceber.Vencimento < CURDATE()
        THEN GREATEST(DATEDIFF(CURDATE(), contasareceber.Vencimento), 0)
        ELSE 0
    END AS DiasAtraso,
    CASE
        WHEN COALESCE(contasareceber.Quitado, 0) = 0
             AND contasareceber.Vencimento < CURDATE()
        THEN 1
        ELSE 0
    END AS Inadimplente,
    1 AS ExibeContasReceber
FROM contasareceber
LEFT JOIN clientes ON clientes.Codigo = contasareceber.Codigo
LEFT JOIN plano_subcontas ON plano_subcontas.ID = contasareceber.Historico
LEFT JOIN plano_contas ON plano_contas.ID = plano_subcontas.IDConta
LEFT JOIN vendas ON vendas.Codigo = contasareceber.CodigoVenda
WHERE contasareceber.Empresa IN ({{empresas}})
  AND {$status}
  AND contasareceber.Cancelada IS NULL
  AND (vendas.Status <> 'a' OR vendas.Status IS NULL)
  AND {{periodo}}
ORDER BY contasareceber.Vencimento, contasareceber.Sequencia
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

$title = 'Contas a Receber';
$existing = $pdo->query('SELECT id FROM reports WHERE title = ' . $pdo->quote($title))->fetchColumn();
$data = [
    'title' => $title,
    'description' => 'Contas a receber com filtro recebida/a receber, inadimplência, clientes atrasados, modalidade e árvore plano→histórico→cliente.',
    'category' => 'Financeiro',
    'connection_id' => (int) ($connIds[1] ?? $connIds[0]),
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
    db()->prepare('UPDATE reports SET package_key = ? WHERE id = ? AND (package_key = \'\' OR package_key IS NULL)')->execute(['mycommerce:contas_receber', $id]);
    db()->prepare('UPDATE reports SET package_key = ? WHERE id = ?')->execute(['mycommerce:contas_receber', $id]);
}
echo "relatório id={$id}\n";
$report = $pdo->query("SELECT * FROM reports WHERE id = {$id}")->fetch();
$req = report_request($report, [
    'c' => [
        'periodo' => 'Vencimento',
        'status_cr' => 'A receber',
    ],
    'p' => ['data_inicio' => '2026-11-01', 'data_fim' => '2026-12-07'],
    'b' => [2],
]);
$res = run_report($req['sql'], $req, 3000);
echo 'linhas: ', count($res['rows']), " · {$res['time_ms']} ms\n";
foreach ($res['sources'] as $s) {
    echo "  {$s['name']}: {$s['rows']}", $s['error'] ? " ERRO {$s['error']}" : '', "\n";
}
if (!empty($res['error'])) {
    echo "ERRO: {$res['error']}\n";
}
if ($res['rows']) {
    $c = array_flip($res['columns']);
    $r = $res['rows'][0];
    echo 'ex: ', $r[$c['Status']], ' | ', $r[$c['RazaoSocial']],
        ' | venc=', $r[$c['Vencimento']],
        ' | valor=', $r[$c['Valor']],
        ' | mod=', $r[$c['Modalidade']],
        ' | atraso=', $r[$c['DiasAtraso']],
        ' | plano=', $r[$c['PlanoContasDescricao']], "\n";
}
echo 'cols: ', implode(', ', array_slice($res['columns'], 0, 20)), " ...\n";
