<?php
$__insightRoot = is_file(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php')
    ? dirname(__DIR__)
    : dirname(__DIR__, 2);
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) {
    require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';
}
require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'report_packages.php';

/**
 * Resumo de Vendas por Cliente
 * - Resumo: 1 linha por cliente (totais)
 * - Analítico: 1 linha por venda (SQL do ERP Temp/consulta por cliente)
 */
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) { require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php'; }

$dateFields = encode_date_fields([
    'Data de finalização' => 'IFNULL(vendas.DataFinalizacao, vendas.Data)',
    'Data da venda' => 'vendas.Data',
]);

$situacao = "{{situacao|Finalizadas=IN ('F')|Abertas e finalizadas=IN ('O','F')|Abertas=IN ('O')|Todas (exceto excluídas)=NOT IN ('X')}}";
$tipo = "{{tipo_doc|Vendas/OS sem devolução=IN ('VP','VD','PD','OS')|Vendas/OS com devoluções=IN ('VP','VD','PD','OS','DV')|Somente VP/VD/PD=IN ('VP','VD','PD')|Somente OS=IN ('OS')|Somente devoluções=IN ('DV')|Todos os tipos=IS NOT NULL}}";

$vpSub = <<<SQL
SELECT
    vp.CodigoVenda,
    SUM(IFNULL(vp.PesoBruto, 0)) AS TotalPesoB,
    SUM(IFNULL(vp.PesoLiquido, 0)) AS TotalPesoL,
    SUM(IFNULL(vp.ValorCustoGerencial, IFNULL(vp.ValorCusto, 0))) AS TotalCusto,
    SUM(IFNULL(vp.ValorTotal, 0)) AS TotalProdutos,
    SUM(IF(vp.SequenciaDevolucao IS NOT NULL, IFNULL(vp.ValorTotal, 0), 0)) AS TotalDevolucao,
    SUM(IFNULL(vp.ValorComissao, 0)) AS TotalComissao
FROM vendasprodutos vp
INNER JOIN vendas ON vendas.Codigo = vp.CodigoVenda
WHERE COALESCE(vp.Cancelada, 0) = 0
  AND vendas.Status {$situacao}
  AND vendas.Tipo {$tipo}
  AND vendas.Cancelada IS NULL
  AND vendas.Empresa IN ({{empresas}})
  AND {{periodo}}
GROUP BY vp.CodigoVenda
SQL;

$sqlAnalitico = <<<SQL
SELECT
    CAST(IFNULL(clientes.RamoAtividade, '') AS CHAR CHARACTER SET utf8mb4) AS RamoAtividade,
    vendas.VolumeQtde,
    vendas.npedido AS NPedido,
    CAST(IFNULL(clientes.OBSERVACAO, '') AS CHAR CHARACTER SET utf8mb4) AS ObservacaoCliente,
    canaisvenda.Codigo AS CodigoCanalVenda,
    CAST(IFNULL(canaisvenda.Descricao, '') AS CHAR CHARACTER SET utf8mb4) AS DescricaoCanalVenda,
    CAST(IFNULL(vendas.MoedaVenda, '') AS CHAR CHARACTER SET utf8mb4) AS MoedaVenda,
    vendas.ValorFrete,
    CAST(IFNULL(vendas.Cidade, '') AS CHAR CHARACTER SET utf8mb4) AS Cidade,
    CAST(IFNULL(vendas.UF, '') AS CHAR CHARACTER SET utf8mb4) AS UF,
    vendas.Codigo AS CodigoVenda,
    vendas.CodigoCliente,
    CAST(IFNULL(vendas.RazaoCliente, '') AS CHAR CHARACTER SET utf8mb4) AS RazaoCliente,
    CAST(IFNULL(vendas.CNPJ, '') AS CHAR CHARACTER SET utf8mb4) AS CNPJ,
    CAST(IFNULL(clientes.NomeFantasia, '') AS CHAR CHARACTER SET utf8mb4) AS NomeFantasia,
    CAST(IFNULL(
        IF(clientes.FisicaJuridica = 'F', clientes.CPF, clientes.CNPJ),
        IFNULL(vendas.CNPJ, '')
    ) AS CHAR CHARACTER SET utf8mb4) AS CPFCNPJ,
    vendas.mv_totalpedido AS MvTotalPedido,
    vendas.mv_TotalFrete AS MvTotalFrete,
    vendas.ValorDevolucaoAbatimento,
    CAST(IFNULL(clientes.Numero, '') AS CHAR CHARACTER SET utf8mb4) AS Numero,
    CAST(IFNULL(clientes.CEP, '') AS CHAR CHARACTER SET utf8mb4) AS CEP,
    CAST(IFNULL(clientes.Endereco, '') AS CHAR CHARACTER SET utf8mb4) AS Endereco,
    CAST(IFNULL(clientes.Bairro, '') AS CHAR CHARACTER SET utf8mb4) AS Bairro,
    CAST(IFNULL(clientes.Email, '') AS CHAR CHARACTER SET utf8mb4) AS Email,
    CAST(IFNULL(clientes.Fax, '') AS CHAR CHARACTER SET utf8mb4) AS Fax,
    CAST(IFNULL(clientes.Complemento, '') AS CHAR CHARACTER SET utf8mb4) AS Complemento,
    CAST(IFNULL(clientes.WebSite, '') AS CHAR CHARACTER SET utf8mb4) AS WebSite,
    CAST(IFNULL(clientes.Telefone1, '') AS CHAR CHARACTER SET utf8mb4) AS Telefone1,
    CAST(IFNULL(clientes.Telefone2, '') AS CHAR CHARACTER SET utf8mb4) AS Telefone2,
    clientes.DataCadastro,
    vendas.ValorFinalPagamentos,
    vendas.ValorEntrada,
    vendas.TotalPedido,
    vendas.TotalPesoB AS TotalPesoBVenda,
    vendas.TotalPesoL AS TotalPesoLVenda,
    VP.TotalCusto,
    VP.TotalProdutos,
    VP.TotalDevolucao,
    VP.TotalComissao,
    VP.TotalPesoB,
    VP.TotalPesoL,
    CAST(IFNULL(vendas.FormaParcelamento, '') AS CHAR CHARACTER SET utf8mb4) AS FormaParcelamento,
    formaparcelamento.PrazoMedio,
    vendas.Data,
    vendas.DataFinalizacao,
    CAST(IFNULL(vendas.NumeroPedidoVendedor, '') AS CHAR CHARACTER SET utf8mb4) AS NumeroPedidoVendedor,
    CAST(IFNULL(vendas.Tipo, '') AS CHAR CHARACTER SET utf8mb4) AS Tipo,
    vendas.CodigoVendedor,
    CAST(IFNULL(vendas.Vendedor, '') AS CHAR CHARACTER SET utf8mb4) AS Vendedor,
    CAST(IFNULL(vendas.ModalidadeCB, '') AS CHAR CHARACTER SET utf8mb4) AS ModalidadeCB,
    CAST(IFNULL(vendas.CodOrcamentoAgrupados, '') AS CHAR CHARACTER SET utf8mb4) AS CodOrcamentoAgrupados,
    (
        SELECT SUM(cr.ValorPendente)
        FROM contasareceber cr
        WHERE cr.CodigoVenda = vendas.Codigo
    ) AS CR,
    nf.TotalFrete AS TotalFreteNF,
    nf.NF,
    nf.TotalIPI,
    vendas.Empresa,
    1 AS ExibeVendasPorClienteAnalitico
FROM vendas
LEFT JOIN clientes ON vendas.CodigoCliente = clientes.Codigo
LEFT JOIN (
    SELECT
        ns.NVenda,
        MAX(ns.NF) AS NF,
        SUM(IFNULL(ns.TotalFrete, 0)) AS TotalFrete,
        SUM(IFNULL(ns.TotalIPI, 0)) AS TotalIPI
    FROM notassaidas ns
    GROUP BY ns.NVenda
) AS nf ON nf.NVenda = vendas.Codigo
LEFT JOIN canaisvenda ON vendas.CodigoCanalVenda = canaisvenda.Codigo
LEFT JOIN formaparcelamento
    ON formaparcelamento.Codigo = CAST(LEFT(IFNULL(vendas.FormaParcelamento, '0'), 3) AS UNSIGNED)
   AND formaparcelamento.Cancelado IS NULL
INNER JOIN ({$vpSub}) AS VP ON vendas.Codigo = VP.CodigoVenda
WHERE vendas.Status {$situacao}
  AND vendas.Tipo {$tipo}
  AND vendas.Empresa IN ({{empresas}})
  AND {{periodo}}
  AND vendas.Cancelada IS NULL
SQL;

$sqlAnaliticoBase = $sqlAnalitico;
$sqlAnalitico = $sqlAnaliticoBase . "\nORDER BY vendas.CodigoCliente, vendas.Codigo";

$sqlResumo = <<<SQL
SELECT
    x.CodigoCliente,
    CAST(IFNULL(MAX(x.RazaoCliente), '') AS CHAR CHARACTER SET utf8mb4) AS RazaoCliente,
    CAST(IFNULL(MAX(x.NomeFantasia), '') AS CHAR CHARACTER SET utf8mb4) AS NomeFantasia,
    CAST(IFNULL(MAX(x.CPFCNPJ), '') AS CHAR CHARACTER SET utf8mb4) AS CPFCNPJ,
    CAST(IFNULL(MAX(x.RamoAtividade), '') AS CHAR CHARACTER SET utf8mb4) AS RamoAtividade,
    CAST(IFNULL(MAX(x.Cidade), '') AS CHAR CHARACTER SET utf8mb4) AS Cidade,
    CAST(IFNULL(MAX(x.UF), '') AS CHAR CHARACTER SET utf8mb4) AS UF,
    CAST(IFNULL(MAX(x.Telefone1), '') AS CHAR CHARACTER SET utf8mb4) AS Telefone1,
    CAST(IFNULL(MAX(x.Email), '') AS CHAR CHARACTER SET utf8mb4) AS Email,
    COUNT(DISTINCT x.CodigoVenda) AS QtdeVendas,
    ROUND(SUM(IFNULL(x.ValorFinalPagamentos, 0)), 2) AS ValorFinalPagamentos,
    ROUND(SUM(IFNULL(x.ValorEntrada, 0)), 2) AS ValorEntrada,
    ROUND(SUM(IFNULL(x.TotalPedido, 0)), 2) AS TotalPedido,
    ROUND(SUM(IFNULL(x.TotalProdutos, 0)), 2) AS TotalProdutos,
    ROUND(SUM(IFNULL(x.TotalCusto, 0)), 2) AS TotalCusto,
    ROUND(SUM(IFNULL(x.TotalDevolucao, 0)), 2) AS TotalDevolucao,
    ROUND(SUM(IFNULL(x.TotalComissao, 0)), 2) AS TotalComissao,
    ROUND(SUM(IFNULL(x.ValorFrete, 0)), 2) AS ValorFrete,
    ROUND(SUM(IFNULL(x.ValorDevolucaoAbatimento, 0)), 2) AS ValorDevolucaoAbatimento,
    ROUND(SUM(IFNULL(x.CR, 0)), 2) AS CR,
    ROUND(SUM(IFNULL(x.TotalPesoB, 0)), 4) AS TotalPesoB,
    ROUND(SUM(IFNULL(x.TotalPesoL, 0)), 4) AS TotalPesoL,
    ROUND(SUM(IFNULL(x.VolumeQtde, 0)), 4) AS VolumeQtde,
    ROUND(
        SUM(IFNULL(x.ValorFinalPagamentos, 0)) - SUM(IFNULL(x.TotalCusto, 0)) - SUM(IFNULL(x.TotalComissao, 0))
    , 2) AS Lucro,
    ROUND(
        100 * (
            SUM(IFNULL(x.ValorFinalPagamentos, 0)) - SUM(IFNULL(x.TotalCusto, 0))
        ) / NULLIF(SUM(IFNULL(x.ValorFinalPagamentos, 0)), 0)
    , 2) AS MargemPct,
    ROUND(
        SUM(IFNULL(x.ValorFinalPagamentos, 0)) / NULLIF(COUNT(DISTINCT x.CodigoVenda), 0)
    , 2) AS TicketMedio,
    1 AS ExibeVendasPorClienteResumo
FROM (
{$sqlAnaliticoBase}
) AS x
GROUP BY x.CodigoCliente
ORDER BY TotalPedido DESC, RazaoCliente
SQL;

foreach (['analitico' => $sqlAnalitico, 'resumo' => $sqlResumo] as $label => $candidate) {
    $clean = sql_clean($candidate);
    if ($err = sql_validate($clean)) {
        fwrite(STDERR, "validação {$label}: {$err}\n");
        if (!empty($GLOBALS['SEED_CONNECTION_ID'])) {
            return;
        }
        exit(1);
    }
    if ($label === 'analitico') {
        $sqlAnalitico = $clean;
    } else {
        $sqlResumo = $clean;
    }
}

$id = seed_upsert_report([
    'package_key' => 'mycommerce:vendas_por_cliente',
    'title' => 'Vendas por Cliente',
    'description' => 'Resumo de vendas agrupado por cliente e analítico por venda (canal, frete, NF, CR, custos, comissão, parcelamento).',
    'category' => 'Vendas',
    'sql_query' => $sqlResumo,
    'date_fields' => $dateFields,
    'tabs' => [
        ['slug' => 'resumo', 'title' => 'Resumo', 'icon' => 'bi-people', 'sql_query' => $sqlResumo, 'sort_order' => 1],
        ['slug' => 'analitico', 'title' => 'Analítico', 'icon' => 'bi-list-ul', 'sql_query' => $sqlAnalitico, 'sort_order' => 2],
    ],
]);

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
        'p' => ['data_inicio' => '2026-12-01', 'data_fim' => '2026-12-14'],
        'b' => [(int) ($connIds[0] ?? 1)],
    ], $sql);
    $result = run_report($request['sql'], $request, 8000);
    echo "=== {$slug} === ", count($result['rows']), " linhas · {$result['time_ms']} ms\n";
    foreach ($result['sources'] as $s) {
        echo "  {$s['name']}: {$s['rows']}", $s['error'] ? " ERRO {$s['error']}" : '', "\n";
    }
    echo '  cols: ', implode(', ', array_slice($result['columns'], 0, 12)), " ...\n";
    if ($result['rows'] && $slug === 'resumo') {
        $c = array_flip($result['columns']);
        $r = $result['rows'][0];
        echo '  ex: ', $r[$c['CodigoCliente']] ?? '', ' | ', mb_substr((string) ($r[$c['RazaoCliente']] ?? ''), 0, 40),
            ' | vendas=', $r[$c['QtdeVendas']] ?? '',
            ' | total=', $r[$c['TotalPedido']] ?? '',
            "\n";
    }
}
