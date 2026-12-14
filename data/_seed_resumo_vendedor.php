<?php
$__insightRoot = is_file(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php')
    ? dirname(__DIR__)
    : dirname(__DIR__, 2);
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) {
    require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';
}
require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'report_packages.php';

/**
 * Vendas Resumo Vendedor
 * Uma linha por vendedor com à vista/prazo, produtos/serviços, custos e margens.
 * Flags: considerar devoluções; status incluindo OS abertas/fechadas.
 */
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) { require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php'; }

$dateFields = encode_date_fields([
    'Data de finalização' => 'IFNULL(vendas.DataFinalizacao, vendas.Data)',
    'Data da venda' => 'vendas.Data',
]);

$situacao = "{{situacao|Finalizadas=IN ('F')|Abertas=IN ('O')|Abertas e finalizadas=IN ('O','F')|Finalizadas + OS abertas/fechadas=IN ('F','O','C')|Em edição=IN ('A','E')|Todas (exceto excluídas)=NOT IN ('X')}}";
$devolucoes = "{{devolucoes|Não considerar devoluções=vendas.Tipo NOT IN ('DV')|Considerar devoluções=1=1}}";

$sql = <<<SQL
SELECT
    vendas.CodigoVendedor,
    MAX(vendas.Vendedor) AS Vendedor,
    MAX(vend.Cidade) AS CidadeVendedor,
    MAX(vend.MetaVenda) AS MetaVendedor,
    COUNT(DISTINCT vendas.Codigo) AS QtdVendas,
    SUM(COALESCE(prod.QtdeItens, 0)) AS QtdeItens,
    SUM(COALESCE(prod.ValorTotalProdutos, 0)) AS ValorTotalProdutos,
    SUM(COALESCE(serv.ValorServicos, 0)) AS TotalServicos,
    SUM(COALESCE(vendas.TotalPedido, 0)) AS TotalPedidos,
    SUM(
        CASE
            WHEN vendas.Tipo = 'DV' THEN 0
            ELSE COALESCE(vendas.ValorFinalPagamentos, 0)
        END
    ) AS TotalVendas,
    SUM(
        CASE
            WHEN vendas.Tipo = 'DV' THEN 0
            ELSE COALESCE(vendas.ValorEntrada, 0)
        END
    ) AS Avista,
    SUM(
        CASE
            WHEN vendas.Tipo = 'DV' THEN 0
            ELSE COALESCE(vendas.ValorFinalPagamentos, 0) - COALESCE(vendas.ValorEntrada, 0)
        END
    ) AS APrazo,
    SUM(
        CASE
            WHEN vendas.Tipo = 'DV' THEN COALESCE(vendas.ValorFinalPagamentos, 0)
            ELSE COALESCE(prod.TotalDevolucao, 0)
        END
    ) AS TotalDevolucao,
    SUM(COALESCE(prod.CustoProdutos, 0)) AS CustoProdutos,
    SUM(COALESCE(serv.CustoServicos, 0)) AS CustoServicos,
    (
        SUM(COALESCE(prod.CustoProdutos, 0)) + SUM(COALESCE(serv.CustoServicos, 0))
    ) AS CustoTotal,
    SUM(COALESCE(prod.TotalComissao, 0)) + SUM(COALESCE(serv.TotalComissao, 0)) AS TotalComissao,
    SUM(
        CASE
            WHEN vendas.Tipo = 'DV' THEN 0
            ELSE COALESCE(vendas.ValorFrete, 0)
        END
    ) AS ValorFrete,
    (
        SUM(CASE WHEN vendas.Tipo = 'DV' THEN 0 ELSE COALESCE(vendas.ValorFinalPagamentos, 0) END)
        - SUM(CASE WHEN vendas.Tipo = 'DV' THEN COALESCE(vendas.ValorFinalPagamentos, 0) ELSE COALESCE(prod.TotalDevolucao, 0) END)
        - SUM(COALESCE(prod.CustoProdutos, 0))
        - SUM(COALESCE(serv.CustoServicos, 0))
    ) AS LucroBruto,
    (
        SUM(CASE WHEN vendas.Tipo = 'DV' THEN 0 ELSE COALESCE(vendas.ValorFinalPagamentos, 0) END)
        - SUM(CASE WHEN vendas.Tipo = 'DV' THEN COALESCE(vendas.ValorFinalPagamentos, 0) ELSE COALESCE(prod.TotalDevolucao, 0) END)
        - SUM(COALESCE(prod.CustoProdutos, 0))
        - SUM(COALESCE(serv.CustoServicos, 0))
        - SUM(COALESCE(prod.TotalComissao, 0))
        - SUM(COALESCE(serv.TotalComissao, 0))
    ) AS LucroLiquido,
    ROUND(
        100 * (
            SUM(CASE WHEN vendas.Tipo = 'DV' THEN 0 ELSE COALESCE(vendas.ValorFinalPagamentos, 0) END)
            - SUM(CASE WHEN vendas.Tipo = 'DV' THEN COALESCE(vendas.ValorFinalPagamentos, 0) ELSE COALESCE(prod.TotalDevolucao, 0) END)
            - SUM(COALESCE(prod.CustoProdutos, 0))
            - SUM(COALESCE(serv.CustoServicos, 0))
        ) / NULLIF(
            SUM(CASE WHEN vendas.Tipo = 'DV' THEN 0 ELSE COALESCE(vendas.ValorFinalPagamentos, 0) END)
            - SUM(CASE WHEN vendas.Tipo = 'DV' THEN COALESCE(vendas.ValorFinalPagamentos, 0) ELSE COALESCE(prod.TotalDevolucao, 0) END)
        , 0)
    , 2) AS MargemBrutaPct,
    ROUND(
        100 * (
            SUM(CASE WHEN vendas.Tipo = 'DV' THEN 0 ELSE COALESCE(vendas.ValorFinalPagamentos, 0) END)
            - SUM(CASE WHEN vendas.Tipo = 'DV' THEN COALESCE(vendas.ValorFinalPagamentos, 0) ELSE COALESCE(prod.TotalDevolucao, 0) END)
            - SUM(COALESCE(prod.CustoProdutos, 0))
            - SUM(COALESCE(serv.CustoServicos, 0))
            - SUM(COALESCE(prod.TotalComissao, 0))
            - SUM(COALESCE(serv.TotalComissao, 0))
        ) / NULLIF(
            SUM(CASE WHEN vendas.Tipo = 'DV' THEN 0 ELSE COALESCE(vendas.ValorFinalPagamentos, 0) END)
            - SUM(CASE WHEN vendas.Tipo = 'DV' THEN COALESCE(vendas.ValorFinalPagamentos, 0) ELSE COALESCE(prod.TotalDevolucao, 0) END)
        , 0)
    , 2) AS MargemLiquidaPct,
    1 AS ExibeResumoVendedor
FROM vendas
LEFT JOIN clientes vend ON vend.Codigo = vendas.CodigoVendedor
LEFT JOIN (
    SELECT
        vp.CodigoVenda,
        SUM(CASE WHEN vp.SequenciaDevolucao IS NULL THEN vp.Quantidade ELSE 0 END) AS QtdeItens,
        SUM(CASE WHEN vp.SequenciaDevolucao IS NULL THEN vp.ValorTotal ELSE 0 END) AS ValorTotalProdutos,
        SUM(CASE WHEN vp.SequenciaDevolucao IS NOT NULL THEN vp.ValorTotal ELSE 0 END) AS TotalDevolucao,
        SUM(
            CASE
                WHEN vp.SequenciaDevolucao IS NULL
                THEN vp.Quantidade * COALESCE(vp.ValorCustoGerencial, vp.ValorCusto, 0)
                ELSE 0
            END
        ) AS CustoProdutos,
        SUM(COALESCE(vp.ValorComissao, 0)) AS TotalComissao
    FROM vendasprodutos vp
    WHERE COALESCE(vp.Cancelada, 0) = 0
    GROUP BY vp.CodigoVenda
) AS prod ON prod.CodigoVenda = vendas.Codigo
LEFT JOIN (
    SELECT
        vs.CodigoVenda,
        SUM(COALESCE(vs.ValorTotal, 0)) AS ValorServicos,
        SUM(COALESCE(vs.CustoTotal, 0)) AS CustoServicos,
        SUM(COALESCE((
            SELECT SUM(cs.ValorComissao)
            FROM comissoesservico cs
            WHERE cs.SequenciaServico = vs.Sequencia
              AND cs.ComissaoVendedor IS NULL
        ), 0)) AS TotalComissao
    FROM vendasservicos vs
    WHERE COALESCE(vs.Cancelada, 0) = 0
    GROUP BY vs.CodigoVenda
) AS serv ON serv.CodigoVenda = vendas.Codigo
WHERE vendas.Status {$situacao}
  AND {$devolucoes}
  AND vendas.Cancelada IS NULL
  AND vendas.Empresa IN ({{empresas}})
  AND {{periodo}}
GROUP BY vendas.CodigoVendedor
ORDER BY TotalVendas DESC, Vendedor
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

$title = 'Vendas Resumo Vendedor';
$existing = $pdo->query('SELECT id FROM reports WHERE title = ' . $pdo->quote($title))->fetchColumn();
$data = [
    'title' => $title,
    'description' => 'Resumo de vendas por vendedor com à vista/à prazo, produtos e serviços, custos, margens e flags para devoluções e OS abertas/fechadas.',
    'category' => 'Vendas',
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
    db()->prepare('UPDATE reports SET package_key = ? WHERE id = ? AND (package_key = \'\' OR package_key IS NULL)')->execute(['mycommerce:resumo_vendedor', $id]);
    db()->prepare('UPDATE reports SET package_key = ? WHERE id = ?')->execute(['mycommerce:resumo_vendedor', $id]);
}
echo "relatório id={$id}\n";
$report = $pdo->query("SELECT * FROM reports WHERE id = {$id}")->fetch();
$req = report_request($report, [
    'c' => [
        'periodo' => 'Data de finalização',
        'situacao' => 'Finalizadas + OS abertas/fechadas',
        'devolucoes' => 'Não considerar devoluções',
    ],
    'p' => ['data_inicio' => '2026-11-01', 'data_fim' => '2026-12-07'],
    'b' => [2],
]);
$res = run_report($req['sql'], $req, 500);
echo 'linhas: ', count($res['rows']), " · {$res['time_ms']} ms\n";
foreach ($res['sources'] as $s) {
    echo "  {$s['name']}: {$s['rows']}", $s['error'] ? " ERRO {$s['error']}" : '', "\n";
}
if ($res['rows']) {
    $c = array_flip($res['columns']);
    $r = $res['rows'][0];
    echo 'ex: ', $r[$c['CodigoVendedor']], ' | ', $r[$c['Vendedor']],
        ' | vendas=', $r[$c['TotalVendas']],
        ' | avista=', $r[$c['Avista']],
        ' | prazo=', $r[$c['APrazo']],
        ' | prod=', $r[$c['ValorTotalProdutos']],
        ' | serv=', $r[$c['TotalServicos']],
        ' | custoP=', $r[$c['CustoProdutos']],
        ' | margemB=', $r[$c['MargemBrutaPct']], "%\n";
}
echo 'cols: ', implode(', ', $res['columns']), "\n";
