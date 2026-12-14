<?php
$__insightRoot = is_file(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php')
    ? dirname(__DIR__)
    : dirname(__DIR__, 2);
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) {
    require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';
}
require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'report_packages.php';

/**
 * Contas a Pagar
 * Filtro: pagas / a pagar / todas
 * Análise: plano de contas e histórico
 */
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) { require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php'; }

$dateFields = encode_date_fields([
    'Vencimento' => 'contasapagar.Vencimento',
    'Data de lançamento' => 'contasapagar.DataLancamento',
    'Data de quitação' => 'contasapagar.DataQuitacao',
    'Data de competência' => 'contasapagar.DataCompetencia',
]);

$status = "{{status_cp|Todas=1=1|A pagar=COALESCE(contasapagar.Quitado,0)=0|Pagas=contasapagar.Quitado=1}}";

$sql = <<<SQL
SELECT
    IF(COALESCE(contasapagar.Quitado, 0) = 1, 'Paga', 'Pendente') AS Status,
    contasapagar.Sequencia,
    contasapagar.Empresa,
    contasapagar.Codigo AS CodigoFornecedor,
    contasapagar.RazaoSocial,
    contasapagar.NDocumento,
    contasapagar.Vencimento,
    contasapagar.VencimentoOriginal,
    contasapagar.DataLancamento,
    contasapagar.DataCompetencia,
    contasapagar.DataQuitacao,
    contasapagar.Valor,
    contasapagar.ValorOriginal,
    contasapagar.ValorPendente,
    contasapagar.ValorPago,
    contasapagar.Juro,
    contasapagar.Desconto,
    contasapagar.Quitado,
    contasapagar.Descricao,
    contasapagar.NPagamento,
    contasapagar.QuantidadePagamentos,
    contasapagar.Modalidade,
    contasapagar.Historico,
    TRIM(IFNULL(plano_subcontas.Descricao, '')) AS DescHistorico,
    TRIM(IFNULL(plano_contas.Descricao, '')) AS PlanoContasDescricao,
    plano_contas.ID AS PlanoContasId,
    contascorrentes.Banco AS NomeBanco,
    contasapagar.CodigoContaCorrente,
    clientes.Cidade,
    clientes.UF,
    clientes.CPF,
    clientes.CNPJ,
    clientes.OBSERVACAO AS ObservacaoCliente,
    contasapagar.Obs,
    IFNULL(
        contasapagar.NFAVULSA,
        (
            SELECT e.NumeroNota
            FROM entradas e
            WHERE e.Codigo = contasapagar.CodigoEntrada
              AND contasapagar.OrigemCodigoEntrada IS NULL
            LIMIT 1
        )
    ) AS NumeroNF,
    contasapagar.CodigoEntrada,
    contasapagar.CodRenegociacao,
    renegociacoes.data AS DataRenegociacao,
    renegociacoes.primeirovcto AS RenegPrimeiroVcto,
    renegociacoes.ultimovcto AS RenegUltimoVcto,
    1 AS ExibeContasPagar
FROM contasapagar
LEFT JOIN clientes ON clientes.Codigo = contasapagar.Codigo
LEFT JOIN plano_subcontas ON plano_subcontas.ID = contasapagar.Historico
LEFT JOIN plano_contas ON plano_contas.ID = plano_subcontas.IDConta
LEFT JOIN renegociacoes ON renegociacoes.Sequencia = contasapagar.CodRenegociacao
LEFT JOIN contascorrentes ON contascorrentes.Codigo = contasapagar.CodigoContaCorrente
WHERE contasapagar.Empresa IN ({{empresas}})
  AND {$status}
  AND contasapagar.Cancelada IS NULL
  AND {{periodo}}
ORDER BY contasapagar.Vencimento, contasapagar.Sequencia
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

$title = 'Contas a Pagar';
$existing = $pdo->query('SELECT id FROM reports WHERE title = ' . $pdo->quote($title))->fetchColumn();
$data = [
    'title' => $title,
    'description' => 'Contas a pagar com filtro pagas/a pagar e análise por plano de contas e histórico.',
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
    db()->prepare('UPDATE reports SET package_key = ? WHERE id = ? AND (package_key = \'\' OR package_key IS NULL)')->execute(['mycommerce:contas_pagar', $id]);
    db()->prepare('UPDATE reports SET package_key = ? WHERE id = ?')->execute(['mycommerce:contas_pagar', $id]);
}
echo "relatório id={$id}\n";
$report = $pdo->query("SELECT * FROM reports WHERE id = {$id}")->fetch();
$req = report_request($report, [
    'c' => [
        'periodo' => 'Vencimento',
        'status_cp' => 'A pagar',
    ],
    'p' => ['data_inicio' => '2026-11-01', 'data_fim' => '2027-01-31'],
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
        ' | plano=', $r[$c['PlanoContasDescricao']],
        ' | hist=', $r[$c['DescHistorico']], "\n";
}
echo 'cols: ', implode(', ', array_slice($res['columns'], 0, 18)), " ...\n";
