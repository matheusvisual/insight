<?php
$__insightRoot = is_file(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php')
    ? dirname(__DIR__)
    : dirname(__DIR__, 2);
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) {
    require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';
}
require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'report_packages.php';

/**
 * Eficiência de Estoque (mix vendido × estoque disponível)
 *
 * Eficiência = SKUs com estoque (critério) que tiveram venda no período
 *            / SKUs com estoque (critério) × 100
 *
 * Faixas: 0–70% Ruim | 70–90% Excelente | 90–100% Péssimo
 * Flag "incluir negativo" afeta só o cálculo; positivos e negativos sempre aparecem.
 */
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) { require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php'; }

$dateFields = encode_date_fields([
    'Data de finalização' => 'IFNULL(vendas.DataFinalizacao, vendas.Data)',
    'Data da venda' => 'vendas.Data',
]);

$situacao = "{{situacao|Finalizadas=IN ('F')|Abertas e finalizadas=IN ('O','F')|Todas (exceto excluídas)=NOT IN ('X')}}";
$tipo = "{{tipo_doc|Vendas/OS sem devolução=IN ('VP','VD','PD','OS')|Vendas/OS com devoluções=IN ('VP','VD','PD','OS','DV')|Somente VP/VD/PD=IN ('VP','VD','PD')|Somente OS=IN ('OS')}}";
$neg = "{{incluir_negativo|Não incluir negativos no cálculo= > 0|Incluir negativos no cálculo= <> 0}}";

$faixaDe = static function (string $pctExpr): string {
    return "CASE
    WHEN {$pctExpr} IS NULL THEN 'Sem dados'
    WHEN {$pctExpr} < 70 THEN 'Ruim (0–70%)'
    WHEN {$pctExpr} < 90 THEN 'Excelente (70–90%)'
    ELSE 'Péssimo (90–100%)'
END";
};

$estoqueBase = <<<SQL
SELECT
    pe.Empresa,
    p.Codigo AS CodigoProduto,
    IFNULL(TRIM(p.Secao), '') AS Secao,
    IFNULL(TRIM(p.Grupo), '') AS Grupo,
    IFNULL(TRIM(p.SubGrupo), '') AS SubGrupo,
    IFNULL(TRIM(p.Fabricante), '') AS Marca,
    SUM(IFNULL(pe.Estoque, 0)) AS Estoque,
    MAX(COALESCE(NULLIF(p.Sped_CustoMedio, 0), NULLIF(p.CustoFinal, 0), NULLIF(p.ValorCusto, 0), 0)) AS CustoUnit,
    MAX(COALESCE(NULLIF(p.VendaT1, 0), 0)) AS VendaUnit
FROM produtos p
INNER JOIN produtosestoque pe ON pe.CodigoProduto = p.Codigo
WHERE pe.Empresa IN ({{empresas}})
  AND IFNULL(p.Status, '') <> 'X'
  AND p.Ativo = -1
  AND (p.NComercializavel = 0 OR p.NComercializavel IS NULL)
  AND {{secoes}}
  AND {{grupos}}
  AND {{subgrupos}}
  AND {{marcas}}
GROUP BY pe.Empresa, p.Codigo
SQL;

$vendasBase = <<<SQL
SELECT
    vendas.Empresa,
    vp.CodigoProduto,
    SUM(CASE WHEN vendas.Tipo <> 'DV' THEN vp.Quantidade ELSE -vp.Quantidade END) AS QtdeVendida,
    SUM(CASE WHEN vendas.Tipo <> 'DV' THEN vp.ValorTotal ELSE -vp.ValorTotal END) AS ValorVendido
FROM vendasprodutos vp
INNER JOIN vendas ON vendas.Codigo = vp.CodigoVenda
WHERE vendas.Empresa IN ({{empresas}})
  AND vendas.Status {$situacao}
  AND vendas.Tipo {$tipo}
  AND vendas.Cancelada IS NULL
  AND COALESCE(vp.Cancelada, 0) = 0
  AND {{periodo}}
GROUP BY vendas.Empresa, vp.CodigoProduto
SQL;

$pctAgg = "ROUND(
        100 * COUNT(DISTINCT CASE WHEN e.Estoque {$neg} AND v.CodigoProduto IS NOT NULL THEN e.CodigoProduto END)
            / NULLIF(COUNT(DISTINCT CASE WHEN e.Estoque {$neg} THEN e.CodigoProduto END), 0),
        2
    )";
$faixaAgg = $faixaDe($pctAgg);

$metricCols = <<<SQL
    COUNT(DISTINCT e.CodigoProduto) AS EstoqueCadastrado,
    COUNT(DISTINCT CASE WHEN e.Estoque {$neg} THEN e.CodigoProduto END) AS SkusEstoqueCalc,
    COUNT(DISTINCT CASE WHEN e.Estoque {$neg} AND v.CodigoProduto IS NOT NULL THEN e.CodigoProduto END) AS SkusVendidosCalc,
    {$pctAgg} AS EficienciaPct,
    {$faixaAgg} AS FaixaEficiencia,
    ROUND(SUM(e.Estoque), 4) AS QtdeEstoque,
    ROUND(SUM(CASE WHEN e.Estoque > 0 THEN e.Estoque ELSE 0 END), 4) AS QtdePositiva,
    ROUND(SUM(CASE WHEN e.Estoque < 0 THEN e.Estoque ELSE 0 END), 4) AS QtdeNegativa,
    ROUND(SUM(e.Estoque * e.CustoUnit), 2) AS CustoEstoque,
    ROUND(SUM(CASE WHEN e.Estoque > 0 THEN e.Estoque * e.CustoUnit ELSE 0 END), 2) AS CustoPositivo,
    ROUND(SUM(CASE WHEN e.Estoque < 0 THEN e.Estoque * e.CustoUnit ELSE 0 END), 2) AS CustoNegativo,
    ROUND(SUM(e.Estoque * e.VendaUnit), 2) AS ValorVendaEstoque,
    ROUND(SUM(CASE WHEN e.Estoque > 0 THEN e.Estoque * e.VendaUnit ELSE 0 END), 2) AS ValorVendaPositivo,
    ROUND(SUM(CASE WHEN e.Estoque < 0 THEN e.Estoque * e.VendaUnit ELSE 0 END), 2) AS ValorVendaNegativo,
    ROUND(SUM(IFNULL(v.QtdeVendida, 0)), 4) AS QtdeVendidaPeriodo,
    ROUND(SUM(IFNULL(v.ValorVendido, 0)), 2) AS ValorVendidoPeriodo,
    1 AS ExibeEficienciaEstoque
SQL;

$sqlEmpresa = <<<SQL
SELECT
    e.Empresa,
    CONCAT('Empresa ', e.Empresa) AS NomeEmpresa,
    {$metricCols}
FROM ({$estoqueBase}) e
LEFT JOIN ({$vendasBase}) v ON v.Empresa = e.Empresa AND v.CodigoProduto = e.CodigoProduto
GROUP BY e.Empresa
ORDER BY EficienciaPct ASC, CustoEstoque DESC
SQL;

$sqlSecao = <<<SQL
SELECT
    e.Secao,
    {$metricCols}
FROM ({$estoqueBase}) e
LEFT JOIN ({$vendasBase}) v ON v.Empresa = e.Empresa AND v.CodigoProduto = e.CodigoProduto
GROUP BY e.Secao
ORDER BY EficienciaPct ASC, CustoEstoque DESC
SQL;

$sqlGrupo = <<<SQL
SELECT
    e.Secao,
    e.Grupo AS GrupoProduto,
    {$metricCols}
FROM ({$estoqueBase}) e
LEFT JOIN ({$vendasBase}) v ON v.Empresa = e.Empresa AND v.CodigoProduto = e.CodigoProduto
GROUP BY e.Secao, e.Grupo
ORDER BY e.Secao, EficienciaPct ASC, CustoEstoque DESC
SQL;

$sqlSubGrupo = <<<SQL
SELECT
    e.Secao,
    e.Grupo AS GrupoProduto,
    e.SubGrupo,
    {$metricCols}
FROM ({$estoqueBase}) e
LEFT JOIN ({$vendasBase}) v ON v.Empresa = e.Empresa AND v.CodigoProduto = e.CodigoProduto
GROUP BY e.Secao, e.Grupo, e.SubGrupo
ORDER BY e.Secao, e.Grupo, EficienciaPct ASC, CustoEstoque DESC
SQL;

$sqlMarca = <<<SQL
SELECT
    e.Marca AS MarcaFabricante,
    {$metricCols}
FROM ({$estoqueBase}) e
LEFT JOIN ({$vendasBase}) v ON v.Empresa = e.Empresa AND v.CodigoProduto = e.CodigoProduto
GROUP BY e.Marca
ORDER BY EficienciaPct ASC, CustoEstoque DESC
SQL;

// Por vendedor: estoque = pool das empresas; eficiência = cobertura do mix pelo vendedor
$pctVend = "ROUND(
        100 * COUNT(DISTINCT CASE WHEN v.NoCalc = 1 THEN v.CodigoProduto END)
            / NULLIF(MAX(s.SkusEstoqueCalc), 0),
        2
    )";
$faixaVend = $faixaDe($pctVend);

$sqlVendedor = <<<SQL
SELECT
    vend.CodigoVendedor,
    vend.Vendedor,
    MAX(s.EstoqueCadastrado) AS EstoqueCadastrado,
    MAX(s.SkusEstoqueCalc) AS SkusEstoqueCalc,
    COUNT(DISTINCT CASE WHEN v.NoCalc = 1 THEN v.CodigoProduto END) AS SkusVendidosCalc,
    {$pctVend} AS EficienciaPct,
    {$faixaVend} AS FaixaEficiencia,
    MAX(s.QtdeEstoque) AS QtdeEstoque,
    MAX(s.QtdePositiva) AS QtdePositiva,
    MAX(s.QtdeNegativa) AS QtdeNegativa,
    MAX(s.CustoEstoque) AS CustoEstoque,
    MAX(s.CustoPositivo) AS CustoPositivo,
    MAX(s.CustoNegativo) AS CustoNegativo,
    MAX(s.ValorVendaEstoque) AS ValorVendaEstoque,
    MAX(s.ValorVendaPositivo) AS ValorVendaPositivo,
    MAX(s.ValorVendaNegativo) AS ValorVendaNegativo,
    ROUND(SUM(IFNULL(v.QtdeVendida, 0)), 4) AS QtdeVendidaPeriodo,
    ROUND(SUM(IFNULL(v.ValorVendido, 0)), 2) AS ValorVendidoPeriodo,
    1 AS ExibeEficienciaEstoque
FROM (
    SELECT
        vendas.CodigoVendedor,
        CAST(IFNULL(MAX(vendas.Vendedor), '') AS CHAR CHARACTER SET utf8mb4) AS Vendedor
    FROM vendas
    WHERE vendas.Empresa IN ({{empresas}})
      AND vendas.Status {$situacao}
      AND vendas.Tipo {$tipo}
      AND vendas.Cancelada IS NULL
      AND {{periodo}}
      AND vendas.CodigoVendedor IS NOT NULL
    GROUP BY vendas.CodigoVendedor
) vend
CROSS JOIN (
    SELECT
        COUNT(DISTINCT e.CodigoProduto) AS EstoqueCadastrado,
        COUNT(DISTINCT CASE WHEN e.Estoque {$neg} THEN e.CodigoProduto END) AS SkusEstoqueCalc,
        ROUND(SUM(e.Estoque), 4) AS QtdeEstoque,
        ROUND(SUM(CASE WHEN e.Estoque > 0 THEN e.Estoque ELSE 0 END), 4) AS QtdePositiva,
        ROUND(SUM(CASE WHEN e.Estoque < 0 THEN e.Estoque ELSE 0 END), 4) AS QtdeNegativa,
        ROUND(SUM(e.Estoque * e.CustoUnit), 2) AS CustoEstoque,
        ROUND(SUM(CASE WHEN e.Estoque > 0 THEN e.Estoque * e.CustoUnit ELSE 0 END), 2) AS CustoPositivo,
        ROUND(SUM(CASE WHEN e.Estoque < 0 THEN e.Estoque * e.CustoUnit ELSE 0 END), 2) AS CustoNegativo,
        ROUND(SUM(e.Estoque * e.VendaUnit), 2) AS ValorVendaEstoque,
        ROUND(SUM(CASE WHEN e.Estoque > 0 THEN e.Estoque * e.VendaUnit ELSE 0 END), 2) AS ValorVendaPositivo,
        ROUND(SUM(CASE WHEN e.Estoque < 0 THEN e.Estoque * e.VendaUnit ELSE 0 END), 2) AS ValorVendaNegativo
    FROM ({$estoqueBase}) e
) s
LEFT JOIN (
    SELECT
        vendas.CodigoVendedor,
        vp.CodigoProduto,
        MAX(CASE WHEN est.Estoque {$neg} THEN 1 ELSE 0 END) AS NoCalc,
        SUM(CASE WHEN vendas.Tipo <> 'DV' THEN vp.Quantidade ELSE -vp.Quantidade END) AS QtdeVendida,
        SUM(CASE WHEN vendas.Tipo <> 'DV' THEN vp.ValorTotal ELSE -vp.ValorTotal END) AS ValorVendido
    FROM vendasprodutos vp
    INNER JOIN vendas ON vendas.Codigo = vp.CodigoVenda
    INNER JOIN (
        SELECT CodigoProduto, SUM(Estoque) AS Estoque
        FROM ({$estoqueBase}) eb
        GROUP BY CodigoProduto
    ) est ON est.CodigoProduto = vp.CodigoProduto
    WHERE vendas.Empresa IN ({{empresas}})
      AND vendas.Status {$situacao}
      AND vendas.Tipo {$tipo}
      AND vendas.Cancelada IS NULL
      AND COALESCE(vp.Cancelada, 0) = 0
      AND {{periodo}}
    GROUP BY vendas.CodigoVendedor, vp.CodigoProduto
) v ON v.CodigoVendedor = vend.CodigoVendedor
GROUP BY vend.CodigoVendedor, vend.Vendedor
ORDER BY EficienciaPct ASC, ValorVendidoPeriodo DESC, vend.Vendedor
SQL;

$sqlDetalhe = <<<SQL
SELECT
    e.Empresa,
    CONCAT('Empresa ', e.Empresa) AS NomeEmpresa,
    e.CodigoProduto,
    CAST(IFNULL(e.Descricao, '') AS CHAR CHARACTER SET utf8mb4) AS Produto,
    CAST(IFNULL(e.Referencia, '') AS CHAR CHARACTER SET utf8mb4) AS Referencia,
    e.Secao,
    e.Grupo AS GrupoProduto,
    e.SubGrupo,
    e.Marca AS MarcaFabricante,
    ROUND(e.Estoque, 4) AS QtdeEstoque,
    ROUND(CASE WHEN e.Estoque > 0 THEN e.Estoque ELSE 0 END, 4) AS QtdePositiva,
    ROUND(CASE WHEN e.Estoque < 0 THEN e.Estoque ELSE 0 END, 4) AS QtdeNegativa,
    ROUND(e.CustoUnit, 4) AS CustoUnitario,
    ROUND(e.VendaUnit, 4) AS VendaUnitario,
    ROUND(e.Estoque * e.CustoUnit, 2) AS CustoEstoque,
    ROUND(e.Estoque * e.VendaUnit, 2) AS ValorVendaEstoque,
    CASE WHEN e.Estoque {$neg} THEN 1 ELSE 0 END AS EntraNoCalculo,
    CASE WHEN v.CodigoProduto IS NOT NULL THEN 1 ELSE 0 END AS VendidoNoPeriodo,
    ROUND(IFNULL(v.QtdeVendida, 0), 4) AS QtdeVendidaPeriodo,
    ROUND(IFNULL(v.ValorVendido, 0), 2) AS ValorVendidoPeriodo,
    CASE
        WHEN e.Estoque {$neg} AND v.CodigoProduto IS NOT NULL THEN 'No mix (vendido)'
        WHEN e.Estoque {$neg} THEN 'Estoque sem venda'
        WHEN v.CodigoProduto IS NOT NULL THEN 'Vendido (fora do cálculo)'
        ELSE 'Fora do cálculo'
    END AS SituacaoMix,
    1 AS ExibeEficienciaDetalhe
FROM (
    SELECT
        pe.Empresa,
        p.Codigo AS CodigoProduto,
        MAX(p.Descricao) AS Descricao,
        MAX(p.Referencia) AS Referencia,
        IFNULL(TRIM(MAX(p.Secao)), '') AS Secao,
        IFNULL(TRIM(MAX(p.Grupo)), '') AS Grupo,
        IFNULL(TRIM(MAX(p.SubGrupo)), '') AS SubGrupo,
        IFNULL(TRIM(MAX(p.Fabricante)), '') AS Marca,
        SUM(IFNULL(pe.Estoque, 0)) AS Estoque,
        MAX(COALESCE(NULLIF(p.Sped_CustoMedio, 0), NULLIF(p.CustoFinal, 0), NULLIF(p.ValorCusto, 0), 0)) AS CustoUnit,
        MAX(COALESCE(NULLIF(p.VendaT1, 0), 0)) AS VendaUnit
    FROM produtos p
    INNER JOIN produtosestoque pe ON pe.CodigoProduto = p.Codigo
    WHERE pe.Empresa IN ({{empresas}})
      AND IFNULL(p.Status, '') <> 'X'
      AND p.Ativo = -1
      AND (p.NComercializavel = 0 OR p.NComercializavel IS NULL)
      AND {{secoes}}
      AND {{grupos}}
      AND {{subgrupos}}
      AND {{marcas}}
    GROUP BY pe.Empresa, p.Codigo
) e
LEFT JOIN ({$vendasBase}) v ON v.Empresa = e.Empresa AND v.CodigoProduto = e.CodigoProduto
ORDER BY e.Empresa, e.Secao, e.Grupo, e.SubGrupo, e.Descricao
SQL;

$tabsSql = [
    'empresa' => $sqlEmpresa,
    'vendedor' => $sqlVendedor,
    'secao' => $sqlSecao,
    'grupo' => $sqlGrupo,
    'subgrupo' => $sqlSubGrupo,
    'marca' => $sqlMarca,
    'detalhe' => $sqlDetalhe,
];

foreach ($tabsSql as $label => $candidate) {
    $clean = sql_clean($candidate);
    if ($err = sql_validate($clean)) {
        fwrite(STDERR, "validação {$label}: {$err}\n");
        if (!empty($GLOBALS['SEED_CONNECTION_ID'])) {
            return;
        }
        exit(1);
    }
    $tabsSql[$label] = $clean;
}

$id = seed_upsert_report([
    'package_key' => 'mycommerce:eficiencia_estoque',
    'title' => 'Eficiência de Estoque',
    'description' => 'Mix de produtos vendidos × estoque disponível por empresa, vendedor, seção, grupo, subgrupo e marca. Mostra estoque cadastrado, quantidades (+/−), custo, valor de venda e eficiência (0–70% ruim, 70–90% excelente, 90–100% péssimo). Flag para incluir negativos só no cálculo.',
    'category' => 'Estoque',
    'sql_query' => $tabsSql['empresa'],
    'date_fields' => $dateFields,
    'tabs' => [
        ['slug' => 'empresa', 'title' => 'Por Empresa', 'icon' => 'bi-building', 'sql_query' => $tabsSql['empresa'], 'sort_order' => 1],
        ['slug' => 'vendedor', 'title' => 'Por Vendedor', 'icon' => 'bi-person-badge', 'sql_query' => $tabsSql['vendedor'], 'sort_order' => 2],
        ['slug' => 'secao', 'title' => 'Por Seção', 'icon' => 'bi-grid', 'sql_query' => $tabsSql['secao'], 'sort_order' => 3],
        ['slug' => 'grupo', 'title' => 'Por Grupo', 'icon' => 'bi-collection', 'sql_query' => $tabsSql['grupo'], 'sort_order' => 4],
        ['slug' => 'subgrupo', 'title' => 'Por Subgrupo', 'icon' => 'bi-diagram-3', 'sql_query' => $tabsSql['subgrupo'], 'sort_order' => 5],
        ['slug' => 'marca', 'title' => 'Por Marca', 'icon' => 'bi-tag', 'sql_query' => $tabsSql['marca'], 'sort_order' => 6],
        ['slug' => 'detalhe', 'title' => 'Detalhe', 'icon' => 'bi-list-ul', 'sql_query' => $tabsSql['detalhe'], 'sort_order' => 7],
    ],
]);

if (seed_quiet()) {
    return;
}

$report = db()->query("SELECT * FROM reports WHERE id = {$id}")->fetch();
$connIds = seed_target_connection_ids();
foreach (['empresa', 'vendedor', 'secao', 'detalhe'] as $slug) {
    $request = report_request($report, [
        'tab' => $slug,
        'c' => [
            'periodo' => 'Data de finalização',
            'situacao' => 'Finalizadas',
            'tipo_doc' => 'Vendas/OS sem devolução',
            'incluir_negativo' => 'Não incluir negativos no cálculo',
        ],
        'p' => ['data_inicio' => '2026-11-01', 'data_fim' => '2026-12-09'],
        'b' => [(int) ($connIds[0] ?? 1)],
    ], $tabsSql[$slug]);
    $result = run_report($request['sql'], $request, 15000);
    echo "=== {$slug} === ", count($result['rows']), " linhas · {$result['time_ms']} ms\n";
    foreach ($result['sources'] as $s) {
        echo "  {$s['name']}: {$s['rows']}", $s['error'] ? " ERRO {$s['error']}" : '', "\n";
    }
    echo '  cols: ', implode(', ', array_slice($result['columns'], 0, 16)), " ...\n";
    if ($result['rows'] && $slug === 'empresa') {
        $c = array_flip($result['columns']);
        $r = $result['rows'][0];
        echo '  ex: emp=', $r[$c['Empresa']] ?? '',
            ' cad=', $r[$c['EstoqueCadastrado']] ?? '',
            ' eff=', $r[$c['EficienciaPct']] ?? '',
            '% faixa=', $r[$c['FaixaEficiencia']] ?? '',
            ' qtd=', $r[$c['QtdeEstoque']] ?? '',
            "\n";
    }
}
