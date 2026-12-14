<?php
$__insightRoot = is_file(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php')
    ? dirname(__DIR__)
    : dirname(__DIR__, 2);
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) {
    require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';
}
require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'report_packages.php';

/**
 * Resumo Financeiro (apuração mensal)
 * Contas a receber/recebidas, a pagar/pagas, compras, produtos, serviços,
 * vendas, pedidos de compra, NF faturadas e total de notas.
 */
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) { require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php'; }

$dateFields = encode_date_fields([
    'Período' => 'CURDATE()',
]);

$sql = <<<SQL
WITH RECURSIVE meses AS (
    SELECT DATE_FORMAT(DATE(:data_inicio), '%Y-%m-01') AS mes_ini
    UNION ALL
    SELECT DATE_ADD(mes_ini, INTERVAL 1 MONTH)
    FROM meses
    WHERE DATE_ADD(mes_ini, INTERVAL 1 MONTH) <= DATE_FORMAT(DATE(:data_fim), '%Y-%m-01')
)
SELECT
    DATE_FORMAT(m.mes_ini, '%m/%Y') AS Apuracao,
    DATE_FORMAT(m.mes_ini, '%Y-%m') AS AnoMes,
    COALESCE(cr.ContasReceber, 0) AS ContasReceber,
    COALESCE(crq.ContasRecebidas, 0) AS ContasRecebidas,
    COALESCE(cp.ContasAPagar, 0) AS ContasAPagar,
    COALESCE(cpq.ContasPagas, 0) AS ContasPagas,
    COALESCE(co.Compras, 0) AS Compras,
    COALESCE(vp.Produtos, 0) AS Produtos,
    COALESCE(vs.Servicos, 0) AS Servicos,
    COALESCE(vd.Vendas, 0) AS Vendas,
    COALESCE(pc.PedidosCompra, 0) AS PedidosCompra,
    COALESCE(nf.NFFaturadas, 0) AS NFFaturadas,
    (COALESCE(nf.NFFaturadas, 0) + COALESCE(cte.CTE, 0) + COALESCE(nfs.NFSe, 0)) AS TotalNotas,
    1 AS ExibeResumoFinanceiro
FROM meses m
LEFT JOIN (
    SELECT
        DATE_FORMAT(contasareceber.Vencimento, '%Y-%m-01') AS mes,
        SUM(CASE
            WHEN COALESCE(contasareceber.Quitado, 0) = 0
            THEN COALESCE(contasareceber.ValorPendente, contasareceber.Valor)
            ELSE 0
        END) AS ContasReceber
    FROM contasareceber
    WHERE contasareceber.Cancelada IS NULL
      AND contasareceber.Empresa IN ({{empresas}})
      AND contasareceber.Vencimento >= :data_inicio
      AND contasareceber.Vencimento < DATE_ADD(:data_fim, INTERVAL 1 DAY)
    GROUP BY DATE_FORMAT(contasareceber.Vencimento, '%Y-%m-01')
) AS cr ON cr.mes = m.mes_ini
LEFT JOIN (
    SELECT
        DATE_FORMAT(contasareceber.DataQuitacao, '%Y-%m-01') AS mes,
        SUM(COALESCE(contasareceber.ValorPago, contasareceber.Valor)) AS ContasRecebidas
    FROM contasareceber
    WHERE contasareceber.Cancelada IS NULL
      AND contasareceber.Empresa IN ({{empresas}})
      AND COALESCE(contasareceber.Quitado, 0) = 1
      AND contasareceber.DataQuitacao >= :data_inicio
      AND contasareceber.DataQuitacao < DATE_ADD(:data_fim, INTERVAL 1 DAY)
    GROUP BY DATE_FORMAT(contasareceber.DataQuitacao, '%Y-%m-01')
) AS crq ON crq.mes = m.mes_ini
LEFT JOIN (
    SELECT
        DATE_FORMAT(contasapagar.Vencimento, '%Y-%m-01') AS mes,
        SUM(CASE
            WHEN COALESCE(contasapagar.Quitado, 0) = 0
            THEN COALESCE(contasapagar.ValorPendente, contasapagar.Valor)
            ELSE 0
        END) AS ContasAPagar
    FROM contasapagar
    WHERE contasapagar.Cancelada IS NULL
      AND contasapagar.Empresa IN ({{empresas}})
      AND contasapagar.Vencimento >= :data_inicio
      AND contasapagar.Vencimento < DATE_ADD(:data_fim, INTERVAL 1 DAY)
    GROUP BY DATE_FORMAT(contasapagar.Vencimento, '%Y-%m-01')
) AS cp ON cp.mes = m.mes_ini
LEFT JOIN (
    SELECT
        DATE_FORMAT(contasapagar.DataQuitacao, '%Y-%m-01') AS mes,
        SUM(COALESCE(contasapagar.ValorPago, contasapagar.Valor)) AS ContasPagas
    FROM contasapagar
    WHERE contasapagar.Cancelada IS NULL
      AND contasapagar.Empresa IN ({{empresas}})
      AND COALESCE(contasapagar.Quitado, 0) = 1
      AND contasapagar.DataQuitacao >= :data_inicio
      AND contasapagar.DataQuitacao < DATE_ADD(:data_fim, INTERVAL 1 DAY)
    GROUP BY DATE_FORMAT(contasapagar.DataQuitacao, '%Y-%m-01')
) AS cpq ON cpq.mes = m.mes_ini
LEFT JOIN (
    SELECT
        DATE_FORMAT(entradas.DataEntrada, '%Y-%m-01') AS mes,
        SUM(COALESCE(entradas.ValorTotalNota, 0)) AS Compras
    FROM entradas
    WHERE entradas.Cancelado IS NULL
      AND entradas.Empresa IN ({{empresas}})
      AND entradas.DataEntrada >= :data_inicio
      AND entradas.DataEntrada < DATE_ADD(:data_fim, INTERVAL 1 DAY)
    GROUP BY DATE_FORMAT(entradas.DataEntrada, '%Y-%m-01')
) AS co ON co.mes = m.mes_ini
LEFT JOIN (
    SELECT
        DATE_FORMAT(IFNULL(vendas.DataFinalizacao, vendas.Data), '%Y-%m-01') AS mes,
        SUM(COALESCE(vp.ValorTotal, 0)) AS Produtos
    FROM vendas
    INNER JOIN vendasprodutos vp
        ON vp.CodigoVenda = vendas.Codigo
       AND COALESCE(vp.Cancelada, 0) = 0
       AND vp.SequenciaDevolucao IS NULL
    WHERE vendas.Cancelada IS NULL
      AND vendas.Status = 'F'
      AND vendas.Tipo NOT IN ('DV')
      AND vendas.Empresa IN ({{empresas}})
      AND IFNULL(vendas.DataFinalizacao, vendas.Data) >= :data_inicio
      AND IFNULL(vendas.DataFinalizacao, vendas.Data) < DATE_ADD(:data_fim, INTERVAL 1 DAY)
    GROUP BY DATE_FORMAT(IFNULL(vendas.DataFinalizacao, vendas.Data), '%Y-%m-01')
) AS vp ON vp.mes = m.mes_ini
LEFT JOIN (
    SELECT
        DATE_FORMAT(IFNULL(vendas.DataFinalizacao, vendas.Data), '%Y-%m-01') AS mes,
        SUM(COALESCE(vs.ValorTotal, 0)) AS Servicos
    FROM vendas
    INNER JOIN vendasservicos vs
        ON vs.CodigoVenda = vendas.Codigo
       AND COALESCE(vs.Cancelada, 0) = 0
    WHERE vendas.Cancelada IS NULL
      AND vendas.Status = 'F'
      AND vendas.Tipo NOT IN ('DV')
      AND vendas.Empresa IN ({{empresas}})
      AND IFNULL(vendas.DataFinalizacao, vendas.Data) >= :data_inicio
      AND IFNULL(vendas.DataFinalizacao, vendas.Data) < DATE_ADD(:data_fim, INTERVAL 1 DAY)
    GROUP BY DATE_FORMAT(IFNULL(vendas.DataFinalizacao, vendas.Data), '%Y-%m-01')
) AS vs ON vs.mes = m.mes_ini
LEFT JOIN (
    SELECT
        DATE_FORMAT(IFNULL(vendas.DataFinalizacao, vendas.Data), '%Y-%m-01') AS mes,
        SUM(COALESCE(vendas.ValorFinalPagamentos, 0)) AS Vendas
    FROM vendas
    WHERE vendas.Cancelada IS NULL
      AND vendas.Status = 'F'
      AND vendas.Tipo NOT IN ('DV')
      AND vendas.Empresa IN ({{empresas}})
      AND IFNULL(vendas.DataFinalizacao, vendas.Data) >= :data_inicio
      AND IFNULL(vendas.DataFinalizacao, vendas.Data) < DATE_ADD(:data_fim, INTERVAL 1 DAY)
    GROUP BY DATE_FORMAT(IFNULL(vendas.DataFinalizacao, vendas.Data), '%Y-%m-01')
) AS vd ON vd.mes = m.mes_ini
LEFT JOIN (
    SELECT
        DATE_FORMAT(pedidocompra.Data, '%Y-%m-01') AS mes,
        SUM(COALESCE(pedidocompra.Total, 0)) AS PedidosCompra
    FROM pedidocompra
    WHERE pedidocompra.Cancelado IS NULL
      AND pedidocompra.empresa IN ({{empresas}})
      AND pedidocompra.Data >= :data_inicio
      AND pedidocompra.Data < DATE_ADD(:data_fim, INTERVAL 1 DAY)
    GROUP BY DATE_FORMAT(pedidocompra.Data, '%Y-%m-01')
) AS pc ON pc.mes = m.mes_ini
LEFT JOIN (
    SELECT
        DATE_FORMAT(notassaidas.Data, '%Y-%m-01') AS mes,
        SUM(COALESCE(notassaidas.TotalNF, 0)) AS NFFaturadas
    FROM notassaidas
    WHERE notassaidas.Cancelada IS NULL
      AND notassaidas.Empresa IN ({{empresas}})
      AND (IFNULL(notassaidas.Situacao, '') NOT IN ('DENEGADA', 'Rejeitada', 'Gerada') OR notassaidas.Situacao IS NULL)
      AND notassaidas.Data >= :data_inicio
      AND notassaidas.Data < DATE_ADD(:data_fim, INTERVAL 1 DAY)
    GROUP BY DATE_FORMAT(notassaidas.Data, '%Y-%m-01')
) AS nf ON nf.mes = m.mes_ini
LEFT JOIN (
    SELECT
        DATE_FORMAT(ctrc_saida.Data_Emissao, '%Y-%m-01') AS mes,
        SUM(COALESCE(ctrc_saida.Total_Documento, 0)) AS CTE
    FROM ctrc_saida
    WHERE ctrc_saida.Cancelado IS NULL
      AND IFNULL(ctrc_saida.Tipo_CTE, 0) <> 2
      AND ctrc_saida.Empresa IN ({{empresas}})
      AND ctrc_saida.Data_Emissao >= :data_inicio
      AND ctrc_saida.Data_Emissao < DATE_ADD(:data_fim, INTERVAL 1 DAY)
    GROUP BY DATE_FORMAT(ctrc_saida.Data_Emissao, '%Y-%m-01')
) AS cte ON cte.mes = m.mes_ini
LEFT JOIN (
    SELECT
        DATE_FORMAT(nfs.DataEmissao, '%Y-%m-01') AS mes,
        SUM(COALESCE(nfs.ValorNFs, 0)) AS NFSe
    FROM notafiscalservico AS nfs
    WHERE nfs.Tipo = 'S'
      AND nfs.Status = 'f'
      AND nfs.Cancelada IS NULL
      AND NOT IFNULL(nfs.NNota, 0) = 0
      AND nfs.Empresa IN ({{empresas}})
      AND nfs.DataEmissao >= :data_inicio
      AND nfs.DataEmissao < DATE_ADD(:data_fim, INTERVAL 1 DAY)
    GROUP BY DATE_FORMAT(nfs.DataEmissao, '%Y-%m-01')
) AS nfs ON nfs.mes = m.mes_ini
ORDER BY m.mes_ini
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

$title = 'Resumo Financeiro';
$existing = $pdo->query('SELECT id FROM reports WHERE title = ' . $pdo->quote($title))->fetchColumn();
$data = [
    'title' => $title,
    'description' => 'Apuração mensal de receber/recebidas, pagar/pagas, compras, produtos, serviços, vendas, pedidos de compra e notas fiscais.',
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
    db()->prepare('UPDATE reports SET package_key = ? WHERE id = ? AND (package_key = \'\' OR package_key IS NULL)')->execute(['mycommerce:resumo_financeiro', $id]);
    db()->prepare('UPDATE reports SET package_key = ? WHERE id = ?')->execute(['mycommerce:resumo_financeiro', $id]);
}
echo "relatório id={$id}\n";
$report = $pdo->query("SELECT * FROM reports WHERE id = {$id}")->fetch();
$req = report_request($report, [
    'c' => ['periodo' => 'Período'],
    'p' => ['data_inicio' => '2026-06-01', 'data_fim' => '2027-05-31'],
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
foreach ($res['rows'] as $r) {
    echo $r[$c['Apuracao']],
        ' | CR=', round((float) $r[$c['ContasReceber']], 2),
        ' | Rec=', round((float) $r[$c['ContasRecebidas']], 2),
        ' | CP=', round((float) $r[$c['ContasAPagar']], 2),
        ' | Pag=', round((float) $r[$c['ContasPagas']], 2),
        ' | Comp=', round((float) $r[$c['Compras']], 2),
        ' | Prod=', round((float) $r[$c['Produtos']], 2),
        ' | Vend=', round((float) $r[$c['Vendas']], 2),
        ' | NF=', round((float) $r[$c['NFFaturadas']], 2),
        "\n";
}
