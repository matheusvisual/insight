<?php
$__insightRoot = is_file(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php')
    ? dirname(__DIR__)
    : dirname(__DIR__, 2);
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) {
    require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';
}
require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'report_packages.php';

/**
 * Notas Fiscais Emitidas
 * União de NF-e (produtos), CT-e e NFS-e com impostos e totais por CFOP/alíquota.
 */
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) { require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php'; }

$dateFields = encode_date_fields([
    'Emissão' => 'notassaidas.Data',
]);

$sql = <<<SQL
SELECT
    CAST(COALESCE(notassaidas_produtos.CFOP_prod, notassaidas.CFOP) AS CHAR CHARACTER SET utf8mb4) AS CFOP_PROD,
    notassaidas.Sequencia,
    notassaidas.NF,
    CAST(notassaidas.Serie AS CHAR CHARACTER SET utf8mb4) AS Serie,
    notassaidas.Data,
    notassaidas.TotalNF,
    notassaidas.TotalBaseCalculo,
    (notassaidas.TotalIcms + COALESCE(notassaidas.TotalFecop, 0)) AS TotalIcms,
    notassaidas.TotalDescontos,
    CAST(clientes.UF AS CHAR CHARACTER SET utf8mb4) AS UF,
    CAST(clientes.RazaoSocial AS CHAR CHARACTER SET utf8mb4) AS RazaoSocial,
    notassaidas_produtos.AliquotaIcms,
    SUM(notassaidas_produtos.BaseCalculoIcms) AS BaseCalculoIcms,
    SUM(notassaidas_produtos.ValorIcms + IFNULL(notassaidas_produtos.ValorFecop, 0)) AS ValorIcms,
    SUM(
        notassaidas_produtos.ValorTotal
        - COALESCE(notassaidas_produtos.BaseCalculoIcms, 0)
        - IF(COALESCE(notassaidas_produtos.ValorDesconto, 0) < 0, 0, COALESCE(notassaidas_produtos.ValorDesconto, 0))
    ) AS Isento,
    SUM(notassaidas_produtos.ValorTotal) AS ValorTotalProduto,
    SUM(COALESCE(notassaidas_produtos.ValorIpi, 0)) AS ValorIpi,
    SUM(COALESCE(notassaidas_produtos.Icms_St, 0)) AS ValorIcms_ST,
    SUM(COALESCE(notassaidas_produtos.ValorFrete, 0)) AS ValorFrete,
    SUM(COALESCE(notassaidas_produtos.Valor_Outros, 0)) AS ValorOutrasDespesas,
    SUM(COALESCE(notassaidas_produtos.ValorDesconto, 0)) AS ValorDesconto,
    CAST('NF' AS CHAR CHARACTER SET utf8mb4) AS TipoRegistro,
    CAST(IFNULL(notassaidas.ModalidadeCB, '') AS CHAR CHARACTER SET utf8mb4) AS ModalidadeCB,
    1 AS ExibeNotasFiscais
FROM notassaidas
LEFT JOIN clientes ON notassaidas.CodigoCliente = clientes.Codigo
INNER JOIN notassaidas_produtos
    ON notassaidas.Sequencia = notassaidas_produtos.SequenciaNota
LEFT JOIN coi ON coi.Codigo = notassaidas.Coi
WHERE notassaidas.Empresa IN ({{empresas}})
  AND notassaidas.Cancelada IS NULL
  AND (
        (IFNULL(notassaidas.Situacao, '') NOT IN ('DENEGADA', 'Rejeitada', 'Gerada'))
        OR notassaidas.Situacao IS NULL
      )
  AND notassaidas_produtos.Tipo IN ('V', 'S')
  AND notassaidas_produtos.Cancelado IS NULL
  AND notassaidas.Data >= :data_inicio
  AND notassaidas.Data < DATE_ADD(:data_fim, INTERVAL 1 DAY)
  AND (IFNULL(coi.Status, '') <> 'x' OR notassaidas.Coi = 0 OR notassaidas.Coi IS NULL)
GROUP BY
    notassaidas.Sequencia,
    COALESCE(notassaidas_produtos.CFOP_prod, notassaidas.CFOP),
    notassaidas_produtos.AliquotaIcms

UNION ALL

SELECT
    CAST(ctrc_saida.CFOP AS CHAR CHARACTER SET utf8mb4) AS CFOP_PROD,
    ctrc_saida.ID AS Sequencia,
    ctrc_saida.NumeroDoc AS NF,
    CAST(ctrc_saida.Serie AS CHAR CHARACTER SET utf8mb4) AS Serie,
    ctrc_saida.Data_Emissao AS Data,
    ctrc_saida.Total_Documento AS TotalNF,
    ctrc_saida.Base_Icms AS TotalBaseCalculo,
    ctrc_saida.Valor_Icms AS TotalIcms,
    ctrc_saida.Total_Desconto AS TotalDescontos,
    CAST(clientes.UF AS CHAR CHARACTER SET utf8mb4) AS UF,
    CAST(clientes.RazaoSocial AS CHAR CHARACTER SET utf8mb4) AS RazaoSocial,
    ctrc_saida.Aliq_Icms AS AliquotaIcms,
    ctrc_saida.Base_Icms AS BaseCalculoIcms,
    ctrc_saida.Valor_Icms AS ValorIcms,
    ctrc_saida.Total_NaoTributado AS Isento,
    ctrc_saida.Total_Prestacao AS ValorTotalProduto,
    0 AS ValorIpi,
    0 AS ValorIcms_ST,
    0 AS ValorFrete,
    0 AS ValorOutrasDespesas,
    0 AS ValorDesconto,
    CAST('CTE' AS CHAR CHARACTER SET utf8mb4) AS TipoRegistro,
    CAST('' AS CHAR CHARACTER SET utf8mb4) AS ModalidadeCB,
    1 AS ExibeNotasFiscais
FROM ctrc_saida
INNER JOIN clientes ON ctrc_saida.CodigoCliente = clientes.Codigo
WHERE IFNULL(ctrc_saida.Tipo_CTE, 0) <> 2
  AND ctrc_saida.Empresa IN ({{empresas}})
  AND ctrc_saida.Cancelado IS NULL
  AND ctrc_saida.Data_Emissao >= :data_inicio
  AND ctrc_saida.Data_Emissao < DATE_ADD(:data_fim, INTERVAL 1 DAY)

UNION ALL

SELECT
    CAST(nfs.CFOP AS CHAR CHARACTER SET utf8mb4) AS CFOP_PROD,
    nfs.Codigo AS Sequencia,
    nfs.NNota AS NF,
    CAST(nfs.Serie AS CHAR CHARACTER SET utf8mb4) AS Serie,
    nfs.DataEmissao AS Data,
    nfs.ValorNFs AS TotalNF,
    0 AS TotalBaseCalculo,
    0 AS TotalIcms,
    0 AS TotalDescontos,
    CAST(clientes.UF AS CHAR CHARACTER SET utf8mb4) AS UF,
    CAST(clientes.RazaoSocial AS CHAR CHARACTER SET utf8mb4) AS RazaoSocial,
    0 AS AliquotaIcms,
    0 AS BaseCalculoIcms,
    0 AS ValorIcms,
    0 AS Isento,
    0 AS ValorTotalProduto,
    0 AS ValorIpi,
    0 AS ValorIcms_ST,
    0 AS ValorFrete,
    0 AS ValorOutrasDespesas,
    0 AS ValorDesconto,
    CAST('NFS-E' AS CHAR CHARACTER SET utf8mb4) AS TipoRegistro,
    CAST('' AS CHAR CHARACTER SET utf8mb4) AS ModalidadeCB,
    1 AS ExibeNotasFiscais
FROM notafiscalservico AS nfs
INNER JOIN clientes ON nfs.IDCliente = clientes.Codigo
WHERE nfs.Tipo = 'S'
  AND nfs.Empresa IN ({{empresas}})
  AND nfs.Status = 'f'
  AND nfs.Cancelada IS NULL
  AND NOT IFNULL(nfs.NNota, 0) = 0
  AND nfs.DataEmissao >= :data_inicio
  AND nfs.DataEmissao < DATE_ADD(:data_fim, INTERVAL 1 DAY)

ORDER BY TipoRegistro DESC, NF, CFOP_PROD, AliquotaIcms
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

$title = 'Notas Fiscais Emitidas';
$existing = $pdo->query('SELECT id FROM reports WHERE title = ' . $pdo->quote($title))->fetchColumn();
$data = [
    'title' => $title,
    'description' => 'NF-e, CT-e e NFS-e emitidas com CFOP, ICMS, isentos, IPI, ST, frete e totais por documento.',
    'category' => 'Fiscal',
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
    db()->prepare('UPDATE reports SET package_key = ? WHERE id = ? AND (package_key = \'\' OR package_key IS NULL)')->execute(['mycommerce:notas_fiscais', $id]);
    db()->prepare('UPDATE reports SET package_key = ? WHERE id = ?')->execute(['mycommerce:notas_fiscais', $id]);
}
echo "relatório id={$id}\n";
$report = $pdo->query("SELECT * FROM reports WHERE id = {$id}")->fetch();
$req = report_request($report, [
    'c' => ['periodo' => 'Emissão'],
    'p' => ['data_inicio' => '2026-12-01', 'data_fim' => '2026-12-31'],
    'b' => [(int) ($connIds[0] ?? 1)],
]);
$res = run_report($req['sql'], $req, 500);
echo 'linhas: ', count($res['rows']), " · {$res['time_ms']} ms\n";
foreach ($res['sources'] as $s) {
    echo "  {$s['name']}: {$s['rows']}", $s['error'] ? " ERRO {$s['error']}" : '', "\n";
}
if (!empty($res['error'])) {
    echo "ERRO: {$res['error']}\n";
}
$c = array_flip($res['columns'] ?? []);
$byTipo = [];
$total = 0.0;
foreach ($res['rows'] as $r) {
    $tipo = (string) ($r[$c['TipoRegistro']] ?? '');
    $byTipo[$tipo] = ($byTipo[$tipo] ?? 0) + 1;
    $total += (float) ($r[$c['TotalNF']] ?? 0);
}
foreach ($byTipo as $t => $q) {
    echo "  {$t}: {$q} linhas\n";
}
echo 'soma TotalNF (linhas): ', round($total, 2), "\n";
if ($res['rows']) {
    $r0 = $res['rows'][0];
    echo 'exemplo: ', $r0[$c['TipoRegistro']], ' NF=', $r0[$c['NF']], ' CFOP=', $r0[$c['CFOP_PROD']], ' Total=', $r0[$c['TotalNF']], "\n";
}
