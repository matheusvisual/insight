<?php
$__insightRoot = is_file(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php')
    ? dirname(__DIR__)
    : dirname(__DIR__, 2);
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) {
    require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';
}
require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'report_packages.php';

/**
 * Relatório: Vendas por Produto
 * Equivalente ao SQL sobre temp_ResumoProduto (tabela temporária do ERP),
 * montado direto de vendas/vendasprodutos/produtos, agrupado por produto.
 */
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) { require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php'; }

$dateFields = encode_date_fields([
    'Data de finalização' => 'IFNULL(vendas.DataFinalizacao, vendas.Data)',
    'Data da venda' => 'vendas.Data',
]);

$situacao = "{{situacao|Abertas e finalizadas=IN ('O','F')|Finalizadas=IN ('F')|Abertas=IN ('O')|Em edição=IN ('A','E')|Todas (exceto excluídas)=NOT IN ('X')}}";
$tipo = "{{tipo_doc|Vendas/OS com devoluções=IN ('VP','VD','PD','OS','DV')|Vendas/OS sem devolução=IN ('VP','VD','PD','OS')|Somente devoluções=IN ('DV')|Somente OS=IN ('OS')|Somente VP/VD/PD=IN ('VP','VD','PD')|Todos os tipos=IS NOT NULL}}";

$sql = <<<SQL
SELECT
    p.Codigo AS CodigoProduto,
    MAX(vp.Descricao) AS Produto,
    MAX(p.Referencia) AS Referencia,
    MAX(p.UNVenda) AS UnVenda,
    MAX(p.QuantidadeCx) AS QuantidadeCx,
    MAX(IFNULL(TRIM(p.Secao), '')) AS Secao,
    MAX(p.CodigoSecao) AS CodigoSecao,
    MAX(IFNULL(TRIM(p.Grupo), '')) AS GrupoProduto,
    MAX(p.CodigoGrupo) AS CodigoGrupo,
    MAX(IFNULL(TRIM(p.SubGrupo), '')) AS SubGrupo,
    MAX(p.CodigoSubGrupo) AS CodigoSubGrupo,
    MAX(IFNULL(TRIM(p.Fabricante), '')) AS MarcaFabricante,
    MAX(p.CodigoFabricante) AS CodigoFabricante,
    MAX(p.CodigoFabrica) AS CodigoFabrica,
    MAX(p.CodigoBarras) AS CodigoBarras,
    MAX(p.NCM) AS NCM,
    MAX(p.Detalhamento) AS Detalhamento,
    MAX(p.ModalidadeControle) AS ModalidadeControle,
    MAX(p.LinhaProduto) AS LinhaProduto,
    MAX(p.DataCadastro) AS DataCadastro,
    MAX(p.Altura) AS Altura,
    MAX(p.Largura) AS Largura,
    MAX(p.Comprimento) AS Comprimento,
    MAX(p.VolumeMl) AS VolumeMl,
    MAX(p.ValorFabricaMedicamento) AS ValorFabricaMedicamento,
    MAX(p.Indexador) AS Indexador,
    MAX(p.CST_Simples) AS CstProduto,
    MAX(p.Formacao_vMargemLucroLiquido) AS FormacaoMargemLucroLiquido,
    MAX(p.Formacao_vMargemLucroAplicado) AS FormacaoMargemLucroAplicado,
    MAX(COALESCE(pa.UltimaCompra, p.UltimaCompra)) AS UltimaCompra,
    MAX(pa.ValorUltimaCompra) AS ValorUnUltimaCompra,

    SUM(CASE WHEN vendas.Tipo <> 'DV' THEN vp.Quantidade ELSE 0 END) AS Quantidade,
    SUM(CASE WHEN vendas.Tipo <> 'DV' THEN vp.ValorTotal ELSE 0 END) AS ValorTotal,
    SUM(CASE WHEN vendas.Tipo <> 'DV' THEN vp.ValorTotal ELSE 0 END) AS ValorProdutos,
    CASE
        WHEN SUM(CASE WHEN vendas.Tipo <> 'DV' THEN vp.Quantidade ELSE 0 END) > 0
        THEN SUM(CASE WHEN vendas.Tipo <> 'DV' THEN vp.ValorTotal ELSE 0 END)
             / SUM(CASE WHEN vendas.Tipo <> 'DV' THEN vp.Quantidade ELSE 0 END)
        ELSE AVG(vp.ValorUnitario)
    END AS ValorUnitario,
    SUM(CASE WHEN vendas.Tipo <> 'DV' THEN (vp.ValorCusto * vp.Quantidade) ELSE 0 END) AS TotalCusto,
    SUM(CASE WHEN vendas.Tipo <> 'DV' THEN (vp.ValorCusto * vp.Quantidade) ELSE 0 END) AS CustoProdutos,
    SUM(CASE WHEN vendas.Tipo <> 'DV' THEN (vp.ValorCusto * vp.Quantidade) ELSE 0 END) AS ValorTotalCusto,
    SUM(CASE WHEN vendas.Tipo <> 'DV' THEN (vp.ValorCusto * vp.Quantidade) ELSE 0 END) AS CustoTotal,
    SUM(CASE WHEN vendas.Tipo <> 'DV' THEN COALESCE(vp.ValorComissao, 0) ELSE 0 END) AS TotalComissao,
    AVG(NULLIF(vp.ValorCustoGerencial, 0)) AS ValorCustoGerencial,
    SUM(CASE WHEN vendas.Tipo <> 'DV' THEN COALESCE(vp.VVendaT1, 0) ELSE 0 END) AS VendaT1,
    SUM(CASE WHEN vendas.Tipo <> 'DV' THEN COALESCE(vp.PesoBruto, 0) ELSE 0 END) AS PesoBruto,
    SUM(CASE WHEN vendas.Tipo <> 'DV' THEN COALESCE(vp.PesoLiquido, 0) ELSE 0 END) AS PesoLiquido,

    SUM(CASE WHEN vendas.Tipo = 'DV' THEN vp.Quantidade ELSE 0 END) AS QtdeDevolvida,
    SUM(CASE WHEN vendas.Tipo = 'DV' THEN vp.ValorTotal ELSE 0 END) AS ValorTotalDev,
    COUNT(DISTINCT CASE WHEN vendas.Tipo <> 'DV' THEN vendas.Codigo END) AS QtdeVendas,
    COUNT(DISTINCT CASE WHEN vendas.Tipo = 'DV' THEN vendas.Codigo END) AS QtdeDevolucoes,

    (
        SELECT SUM(e.Estoque)
        FROM produtosestoque e
        WHERE e.CodigoProduto = p.Codigo
          AND e.Empresa IN ({{empresas}})
    ) AS Estoque,
    (
        SELECT cm.CotacaoAtual
        FROM cotacaomoedas cm
        WHERE cm.Moeda = 'U\$'
        ORDER BY cm.Sequencia DESC
        LIMIT 1
    ) AS CotacaoDolar,
    (
        SELECT cm.CotacaoAtual
        FROM cotacaomoedas cm
        WHERE cm.Moeda IN ('Gs', 'GS')
        ORDER BY cm.Sequencia DESC
        LIMIT 1
    ) AS CotacaoGuarani,

    CASE
        WHEN SUM(CASE WHEN vendas.Tipo <> 'DV' THEN vp.ValorTotal ELSE 0 END) <> 0
        THEN ROUND((
            (
                SUM(CASE WHEN vendas.Tipo <> 'DV' THEN vp.ValorTotal ELSE 0 END)
                - (
                    SUM(CASE WHEN vendas.Tipo <> 'DV' THEN COALESCE(vp.ValorComissao, 0) ELSE 0 END)
                    + SUM(CASE WHEN vendas.Tipo <> 'DV' THEN (vp.ValorCusto * vp.Quantidade) ELSE 0 END)
                )
            )
            / SUM(CASE WHEN vendas.Tipo <> 'DV' THEN vp.ValorTotal ELSE 0 END)
        ) * 100, 2)
        ELSE 100
    END AS MargemLiquidaProduto
FROM vendasprodutos vp
INNER JOIN vendas ON vendas.Codigo = vp.CodigoVenda
LEFT JOIN produtos p ON p.Codigo = vp.CodigoProduto
LEFT JOIN produtos_auxiliar pa ON pa.CodigoProduto = vp.CodigoProduto AND pa.Empresa = vendas.Empresa
WHERE vendas.Status {$situacao}
  AND vendas.Tipo {$tipo}
  AND vendas.Cancelada IS NULL
  AND COALESCE(vp.Cancelada, 0) = 0
  AND vendas.Empresa IN ({{empresas}})
  AND {{periodo}}
  AND {{secoes}}
  AND {{grupos}}
  AND {{subgrupos}}
  AND {{marcas}}
GROUP BY p.Codigo
HAVING p.Codigo IS NOT NULL
ORDER BY Produto, Referencia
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

$title = 'Vendas Produtos';
$existing = $pdo->query("SELECT id FROM reports WHERE title IN ('Vendas Produtos', 'Vendas por Produto') ORDER BY id DESC")->fetchColumn();
$data = [
    'title' => $title,
    'description' => 'Resumo de vendas agrupado por produto (equivalente ao ResumoProduto). Inclui OS abertas/fechadas, devoluções, estoque, margem e filtros de seção/grupo/marca.',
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
    db()->prepare('UPDATE reports SET package_key = ? WHERE id = ? AND (package_key = \'\' OR package_key IS NULL)')->execute(['mycommerce:vendas_produtos', $id]);
    db()->prepare('UPDATE reports SET package_key = ? WHERE id = ?')->execute(['mycommerce:vendas_produtos', $id]);
}
echo "relatório id={$id}\n";
echo 'validação: ok', "\n";

$report = $pdo->query("SELECT * FROM reports WHERE id = {$id}")->fetch();
$req = report_request($report, [
    'c' => [
        'periodo' => 'Data de finalização',
        'situacao' => 'Abertas e finalizadas',
        'tipo_doc' => 'Vendas/OS com devoluções',
    ],
    'p' => ['data_inicio' => '2026-11-01', 'data_fim' => '2026-12-07'],
    'b' => [2],
]);
echo 'uses_produto_facets=' . ($req['uses_produto_facets'] ? '1' : '0') . "\n";
$res = run_report($req['sql'], $req, 5000);
echo 'linhas: ', count($res['rows']), " · {$res['time_ms']} ms\n";
foreach ($res['sources'] as $s) {
    echo "  {$s['name']}: {$s['rows']}", $s['error'] ? " ERRO {$s['error']}" : '', "\n";
}
echo 'cols: ', implode(', ', array_slice($res['columns'], 0, 18)), " ...\n";
if ($res['rows']) {
    $c = array_flip($res['columns']);
    $r = $res['rows'][0];
    echo "ex: {$r[$c['CodigoProduto']]} | {$r[$c['Produto']]} | qtd={$r[$c['Quantidade']]} | venda={$r[$c['ValorTotal']]} | custo={$r[$c['TotalCusto']]} | dev={$r[$c['ValorTotalDev']]} | margem={$r[$c['MargemLiquidaProduto']]}\n";
}
