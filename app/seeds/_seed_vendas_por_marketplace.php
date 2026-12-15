<?php
/**
 * Vendas por Marketplace
 * - Resumo: totais por marketplace
 * - Analítico: itens (produtos + serviços) com marketplace, cliente, vendedor, valores
 */
$__insightRoot = is_file(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php')
    ? dirname(__DIR__)
    : dirname(__DIR__, 2);
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) {
    require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';
}
require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'report_packages.php';

$dateFields = encode_date_fields([
    'Data de finalização' => 'IFNULL(vendas.DataFinalizacao, vendas.Data)',
    'Data da venda' => 'vendas.Data',
]);

$situacao = "{{situacao|Finalizadas=IN ('F')|Abertas e finalizadas=IN ('O','F')|Abertas=IN ('O')|Todas (exceto excluídas)=NOT IN ('X')}}";
$tipo = "{{tipo_doc|Vendas/OS sem devolução=NOT IN ('DV')|Vendas/OS com devoluções=IS NOT NULL|Somente VP/VD/PD=IN ('VP','VD','PD')|Somente OS=IN ('OS')|Somente devoluções=IN ('DV')}}";

$produtos = <<<SQL
SELECT
    CAST(IFNULL(mk.Nome, 'Venda loja física') AS CHAR CHARACTER SET utf8mb4) AS NomeMarketplace,
    vendas.idMarketplace AS IdMarketplace,
    CAST(IFNULL(mk.CNPJ, '') AS CHAR CHARACTER SET utf8mb4) AS CNPJMarketplace,
    CAST(IFNULL(vendas.Tipo, '') AS CHAR CHARACTER SET utf8mb4) AS Tipo,
    'V' AS TipoLinha,
    vendas.Codigo AS CodigoVenda,
    vendas.npedido AS CodPedido,
    vendas.Data,
    vendas.DataFinalizacao,
    vendas.Hora,
    vendas.CodigoCliente,
    CAST(IFNULL(vendas.RazaoCliente, '') AS CHAR CHARACTER SET utf8mb4) AS RazaoCliente,
    CAST(IFNULL(cli.NomeFantasia, '') AS CHAR CHARACTER SET utf8mb4) AS NomeFantasia,
    CAST(IFNULL(cli.CNPJ, '') AS CHAR CHARACTER SET utf8mb4) AS CNPJ,
    CAST(IFNULL(cli.CPF, '') AS CHAR CHARACTER SET utf8mb4) AS CPF,
    CAST(IFNULL(cli.RamoAtividade, '') AS CHAR CHARACTER SET utf8mb4) AS RamoAtividade,
    CAST(IFNULL(cli.Cidade, '') AS CHAR CHARACTER SET utf8mb4) AS CidadeCliente,
    CAST(IFNULL(cli.UF, '') AS CHAR CHARACTER SET utf8mb4) AS UFCliente,
    CAST(IFNULL(cli.Telefone1, '') AS CHAR CHARACTER SET utf8mb4) AS Telefone1,
    CAST(IFNULL(cli.Telefone2, '') AS CHAR CHARACTER SET utf8mb4) AS Telefone2,
    vendas.CodigoVendedor,
    CAST(IFNULL(vendas.Vendedor, '') AS CHAR CHARACTER SET utf8mb4) AS Vendedor,
    CAST(IFNULL(vendas.Usuario, '') AS CHAR CHARACTER SET utf8mb4) AS Usuario,
    CAST(IFNULL(vendas.ModalidadeCB, '') AS CHAR CHARACTER SET utf8mb4) AS ModalidadeCB,
    CAST(IFNULL(vendas.FormaParcelamento, '') AS CHAR CHARACTER SET utf8mb4) AS FormaParcelamento,
    fp.PrazoMedio,
    CAST(IFNULL(vendas.Tabela, '') AS CHAR CHARACTER SET utf8mb4) AS Tabela,
    vendas.NumeroNF,
    vp.Sequencia,
    vp.CodigoProduto,
    CAST(IFNULL(vp.Descricao, '') AS CHAR CHARACTER SET utf8mb4) AS Descricao,
    CAST(IFNULL(p.Referencia, '') AS CHAR CHARACTER SET utf8mb4) AS Referencia,
    CAST(IFNULL(p.Secao, '') AS CHAR CHARACTER SET utf8mb4) AS Secao,
    CAST(IF(p.Grupo IS NULL, '', p.Grupo) AS CHAR CHARACTER SET utf8mb4) AS GrupoProduto,
    CAST(IFNULL(p.SubGrupo, '') AS CHAR CHARACTER SET utf8mb4) AS SubGrupo,
    CAST(IFNULL(TRIM(p.Fabricante), '') AS CHAR CHARACTER SET utf8mb4) AS MarcaFabricante,
    ROUND(IFNULL(vp.Quantidade, 0), 4) AS Quantidade,
    ROUND(IFNULL(vp.ValorUnitario, 0), 4) AS ValorUnitario,
    ROUND(IFNULL(vp.ValorTabela, 0), 4) AS ValorTabela,
    ROUND(IFNULL(vp.Desconto, 0), 4) AS Desconto,
    ROUND(IFNULL(vp.Acrescimo, 0), 4) AS Acrescimo,
    ROUND(IFNULL(vp.ValorTotal, 0), 2) AS ValorTotal,
    ROUND(IFNULL(vp.ValorCustoGerencial, IFNULL(vp.ValorCusto, 0)), 4) AS ValorCustoGerencial,
    ROUND(IFNULL(vp.ValorComissao, 0), 2) AS ValorComissao,
    ROUND(IFNULL(vendas.TotalPedido, 0), 2) AS TotalPedido,
    ROUND(IFNULL(vendas.ValorFinalPagamentos, 0), 2) AS ValorFinalPagamentos,
    ROUND(IFNULL(vendas.ValorFrete, 0), 2) AS ValorFrete,
    ROUND(IFNULL(vendas.ValorEntrada, 0), 2) AS ValorEntrada,
    ROUND(COALESCE((
        SELECT SUM(sub.ValorPendente) FROM contasareceber sub
        WHERE sub.CodigoVenda = vendas.Codigo AND sub.Cancelada IS NULL
    ), 0), 2) AS ValorPendenteCR,
    vendas.Empresa,
    1 AS ExibeVendasPorMarketplaceAnalitico
FROM vendas
INNER JOIN vendasprodutos vp ON vp.CodigoVenda = vendas.Codigo
LEFT JOIN produtos p ON p.Codigo = vp.CodigoProduto
LEFT JOIN clientes cli ON cli.Codigo = vendas.CodigoCliente
LEFT JOIN marketplace mk ON mk.ID = vendas.idMarketplace
LEFT JOIN formaparcelamento fp
    ON fp.Codigo = CAST(MID(IFNULL(vendas.FormaParcelamento, '0'), 1, 3) AS UNSIGNED)
   AND fp.Cancelado IS NULL
WHERE vendas.Status {$situacao}
  AND vendas.Tipo {$tipo}
  AND vendas.Cancelada IS NULL
  AND COALESCE(vp.Cancelada, 0) = 0
  AND vendas.Empresa IN ({{empresas}})
  AND {{periodo}}
GROUP BY vp.Sequencia
SQL;

$servicos = <<<SQL
SELECT
    CAST(IFNULL(mk.Nome, 'Venda loja física') AS CHAR CHARACTER SET utf8mb4) AS NomeMarketplace,
    vendas.idMarketplace AS IdMarketplace,
    CAST(IFNULL(mk.CNPJ, '') AS CHAR CHARACTER SET utf8mb4) AS CNPJMarketplace,
    CAST(IFNULL(vendas.Tipo, '') AS CHAR CHARACTER SET utf8mb4) AS Tipo,
    'S' AS TipoLinha,
    vendas.Codigo AS CodigoVenda,
    vendas.npedido AS CodPedido,
    vendas.Data,
    vendas.DataFinalizacao,
    vendas.Hora,
    vendas.CodigoCliente,
    CAST(IFNULL(vendas.RazaoCliente, '') AS CHAR CHARACTER SET utf8mb4) AS RazaoCliente,
    CAST(IFNULL(cli.NomeFantasia, '') AS CHAR CHARACTER SET utf8mb4) AS NomeFantasia,
    CAST(IFNULL(cli.CNPJ, '') AS CHAR CHARACTER SET utf8mb4) AS CNPJ,
    CAST(IFNULL(cli.CPF, '') AS CHAR CHARACTER SET utf8mb4) AS CPF,
    CAST(IFNULL(cli.RamoAtividade, '') AS CHAR CHARACTER SET utf8mb4) AS RamoAtividade,
    CAST(IFNULL(cli.Cidade, '') AS CHAR CHARACTER SET utf8mb4) AS CidadeCliente,
    CAST(IFNULL(cli.UF, '') AS CHAR CHARACTER SET utf8mb4) AS UFCliente,
    CAST(IFNULL(cli.Telefone1, '') AS CHAR CHARACTER SET utf8mb4) AS Telefone1,
    CAST(IFNULL(cli.Telefone2, '') AS CHAR CHARACTER SET utf8mb4) AS Telefone2,
    vendas.CodigoVendedor,
    CAST(IFNULL(vendas.Vendedor, '') AS CHAR CHARACTER SET utf8mb4) AS Vendedor,
    CAST(IFNULL(vendas.Usuario, '') AS CHAR CHARACTER SET utf8mb4) AS Usuario,
    CAST(IFNULL(vendas.ModalidadeCB, '') AS CHAR CHARACTER SET utf8mb4) AS ModalidadeCB,
    CAST(IFNULL(vendas.FormaParcelamento, '') AS CHAR CHARACTER SET utf8mb4) AS FormaParcelamento,
    fp.PrazoMedio,
    CAST(IFNULL(vendas.Tabela, '') AS CHAR CHARACTER SET utf8mb4) AS Tabela,
    vendas.NumeroNF,
    vs.Sequencia,
    vs.CodigoServico AS CodigoProduto,
    CAST(IFNULL(vs.Descricao, '') AS CHAR CHARACTER SET utf8mb4) AS Descricao,
    '' AS Referencia,
    NULL AS Secao,
    '' AS GrupoProduto,
    NULL AS SubGrupo,
    '' AS MarcaFabricante,
    ROUND(IFNULL(vs.Quantidade, 0), 4) AS Quantidade,
    ROUND(IFNULL(vs.ValorUnitario, 0), 4) AS ValorUnitario,
    ROUND(IFNULL(vs.ValorNormal, 0), 4) AS ValorTabela,
    0 AS Desconto,
    0 AS Acrescimo,
    ROUND(IFNULL(vs.ValorTotal, 0), 2) AS ValorTotal,
    ROUND(IFNULL(vs.CustoTotal, 0) / NULLIF(vs.Quantidade, 0), 4) AS ValorCustoGerencial,
    ROUND(COALESCE((
        SELECT SUM(cs.ValorComissao) FROM comissoesservico cs
        WHERE cs.SequenciaServico = vs.Sequencia AND cs.ComissaoVendedor IS NULL
    ), 0), 2) AS ValorComissao,
    ROUND(IFNULL(vendas.TotalPedido, 0), 2) AS TotalPedido,
    ROUND(IFNULL(vendas.ValorFinalPagamentos, 0), 2) AS ValorFinalPagamentos,
    ROUND(IFNULL(vendas.ValorFrete, 0), 2) AS ValorFrete,
    ROUND(IFNULL(vendas.ValorEntrada, 0), 2) AS ValorEntrada,
    ROUND(COALESCE((
        SELECT SUM(sub.ValorPendente) FROM contasareceber sub
        WHERE sub.CodigoVenda = vendas.Codigo AND sub.Cancelada IS NULL
    ), 0), 2) AS ValorPendenteCR,
    vendas.Empresa,
    1 AS ExibeVendasPorMarketplaceAnalitico
FROM vendas
INNER JOIN vendasservicos vs ON vs.CodigoVenda = vendas.Codigo
LEFT JOIN clientes cli ON cli.Codigo = vendas.CodigoCliente
LEFT JOIN marketplace mk ON mk.ID = vendas.idMarketplace
LEFT JOIN formaparcelamento fp
    ON fp.Codigo = CAST(MID(IFNULL(vendas.FormaParcelamento, '0'), 1, 3) AS UNSIGNED)
   AND fp.Cancelado IS NULL
WHERE vendas.Status {$situacao}
  AND vendas.Tipo {$tipo}
  AND vendas.Cancelada IS NULL
  AND COALESCE(vs.Cancelada, 0) = 0
  AND vendas.Empresa IN ({{empresas}})
  AND {{periodo}}
GROUP BY vs.Sequencia
SQL;

$sqlAnaliticoBase = sql_clean($produtos) . "\nUNION ALL\n" . sql_clean($servicos);
$sqlAnalitico = $sqlAnaliticoBase . "\nORDER BY NomeMarketplace, CodigoVenda, TipoLinha DESC, CodigoProduto";

$sqlResumo = sql_clean(<<<SQL
SELECT
    x.Empresa,
    x.IdMarketplace,
    CAST(IFNULL(MAX(x.NomeMarketplace), 'Venda loja física') AS CHAR CHARACTER SET utf8mb4) AS NomeMarketplace,
    CAST(IFNULL(MAX(x.CNPJMarketplace), '') AS CHAR CHARACTER SET utf8mb4) AS CNPJMarketplace,
    COUNT(DISTINCT x.CodigoVenda) AS QtdeVendas,
    COUNT(*) AS QtdeItens,
    ROUND(SUM(IFNULL(x.Quantidade, 0)), 4) AS Quantidade,
    ROUND(SUM(IFNULL(x.ValorTotal, 0)), 2) AS ValorTotal,
    ROUND(SUM(IFNULL(x.ValorComissao, 0)), 2) AS ValorComissao,
    ROUND(SUM(IFNULL(x.ValorCustoGerencial, 0) * IFNULL(x.Quantidade, 0)), 2) AS TotalCusto,
    ROUND(SUM(IFNULL(x.ValorTotal, 0)) - SUM(IFNULL(x.ValorCustoGerencial, 0) * IFNULL(x.Quantidade, 0)), 2) AS Lucro,
    ROUND(
        100 * (
            SUM(IFNULL(x.ValorTotal, 0)) - SUM(IFNULL(x.ValorCustoGerencial, 0) * IFNULL(x.Quantidade, 0))
        ) / NULLIF(SUM(IFNULL(x.ValorTotal, 0)), 0)
    , 2) AS MargemPct,
    ROUND(
        SUM(IFNULL(x.ValorTotal, 0)) / NULLIF(COUNT(DISTINCT x.CodigoVenda), 0)
    , 2) AS TicketMedio,
    1 AS ExibeVendasPorMarketplaceResumo
FROM (
{$sqlAnaliticoBase}
) AS x
GROUP BY x.Empresa, x.IdMarketplace, x.NomeMarketplace
ORDER BY ValorTotal DESC, NomeMarketplace
SQL);

$sqlAnalitico = sql_clean($sqlAnalitico);

foreach (['analitico' => $sqlAnalitico, 'resumo' => $sqlResumo] as $label => $candidate) {
    if ($err = sql_validate($candidate)) {
        fwrite(STDERR, "validação {$label}: {$err}\n");
        if (!empty($GLOBALS['SEED_CONNECTION_ID'])) {
            return;
        }
        exit(1);
    }
}

$id = seed_upsert_report([
    'package_key' => 'mycommerce:vendas_por_marketplace',
    'title' => 'Vendas por Marketplace',
    'description' => 'Vendas agrupadas por marketplace: resumo por canal de marketplace e analítico de produtos/serviços (cliente, vendedor, valores, comissão, margem).',
    'category' => 'Vendas',
    'sql_query' => $sqlResumo,
    'date_fields' => $dateFields,
    'tabs' => [
        ['slug' => 'resumo', 'title' => 'Resumo', 'icon' => 'bi-shop', 'sql_query' => $sqlResumo, 'sort_order' => 1],
        ['slug' => 'analitico', 'title' => 'Analítico', 'icon' => 'bi-list-ul', 'sql_query' => $sqlAnalitico, 'sort_order' => 2],
    ],
]);

// Mantém cópia em app/seeds para o atualizador
$seedName = basename(__FILE__);
$appSeeds = $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'seeds';
if (is_dir($appSeeds) || @mkdir($appSeeds, 0775, true)) {
    @copy(__FILE__, $appSeeds . DIRECTORY_SEPARATOR . $seedName);
}

if (seed_quiet()) {
    return;
}

$report = db()->query("SELECT * FROM reports WHERE id = {$id}")->fetch();
$connIds = seed_target_connection_ids();
foreach (['resumo', 'analitico'] as $slug) {
    $sql = $slug === 'resumo' ? $sqlResumo : $sqlAnalitico;
    $request = report_request($report, [
        'tab' => $slug,
        'c' => [
            'periodo' => 'Data de finalização',
            'situacao' => 'Finalizadas',
            'tipo_doc' => 'Vendas/OS sem devolução',
        ],
        'p' => ['data_inicio' => '2026-12-01', 'data_fim' => '2026-12-15'],
        'b' => [(int) ($connIds[0] ?? 1)],
    ], $sql);
    $result = run_report($request['sql'], $request, 8000);
    echo "=== {$slug} === ", count($result['rows']), " linhas · {$result['time_ms']} ms\n";
    foreach ($result['sources'] as $s) {
        echo "  {$s['name']}: {$s['rows']}", $s['error'] ? " ERRO {$s['error']}" : '', "\n";
    }
    echo '  cols: ', implode(', ', array_slice($result['columns'], 0, 10)), " ...\n";
    if ($result['rows'] && $slug === 'resumo') {
        $c = array_flip($result['columns']);
        $r = $result['rows'][0];
        echo '  ex: ', $r[$c['NomeMarketplace']] ?? '',
            ' | vendas=', $r[$c['QtdeVendas']] ?? '',
            ' | total=', $r[$c['ValorTotal']] ?? '',
            "\n";
    }
}
