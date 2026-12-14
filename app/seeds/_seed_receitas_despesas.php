<?php
$__insightRoot = is_file(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php')
    ? dirname(__DIR__)
    : dirname(__DIR__, 2);
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) {
    require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';
}
require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'report_packages.php';

/**
 * Receitas × Despesas (Financeiro)
 * Resumo mensal: vendas finalizadas vs contas a pagar quitadas.
 * Abas de detalhe + modais (clique no valor) para listar receitas/despesas.
 */
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) { require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php'; }

$dateFields = encode_date_fields([
    'Período' => 'CURDATE()',
]);

$situacao = "{{situacao|Finalizadas=IN ('F')|Abertas e finalizadas=IN ('O','F')|Todas (exceto excluídas)=NOT IN ('X')}}";

$sqlResumo = <<<SQL
SELECT
    DATE_FORMAT(dv.PeriodoRef, '%m/%Y') AS Periodo,
    DATE_FORMAT(dv.PeriodoRef, '%Y-%m') AS AnoMes,
    ROUND(IFNULL(dv.ValorVendas, 0), 2) AS ValorVendas,
    ROUND(IFNULL(dd.TotalDespesas, 0), 2) AS TotalDespesas,
    ROUND(IFNULL(dv.ValorVendas, 0) - IFNULL(dd.TotalDespesas, 0), 2) AS Saldo,
    ROUND(
        100 * (IFNULL(dv.ValorVendas, 0) - IFNULL(dd.TotalDespesas, 0))
            / NULLIF(IFNULL(dv.ValorVendas, 0), 0)
    , 2) AS ResultadoPct,
    IFNULL(dv.QtdeVendas, 0) AS QtdeVendas,
    IFNULL(dd.QtdeDespesas, 0) AS QtdeDespesas,
    1 AS ExibeReceitasDespesas
FROM (
    SELECT
        DATE_FORMAT(IFNULL(vendas.DataFinalizacao, vendas.Data), '%Y-%m-01') AS PeriodoRef,
        SUM(IFNULL(vendas.ValorFinalPagamentos, 0)) AS ValorVendas,
        COUNT(DISTINCT vendas.Codigo) AS QtdeVendas
    FROM vendas
    WHERE vendas.Cancelada IS NULL
      AND vendas.Status {$situacao}
      AND vendas.Empresa IN ({{empresas}})
      AND IFNULL(vendas.DataFinalizacao, vendas.Data) >= :data_inicio
      AND IFNULL(vendas.DataFinalizacao, vendas.Data) < DATE_ADD(:data_fim, INTERVAL 1 DAY)
    GROUP BY DATE_FORMAT(IFNULL(vendas.DataFinalizacao, vendas.Data), '%Y-%m-01')
) AS dv
LEFT JOIN (
    SELECT
        DATE_FORMAT(contasapagar.DataQuitacao, '%Y-%m-01') AS PeriodoRef,
        SUM(IFNULL(contasapagar.ValorPago, 0)) AS TotalDespesas,
        COUNT(*) AS QtdeDespesas
    FROM contasapagar
    WHERE contasapagar.Cancelada IS NULL
      AND contasapagar.Empresa IN ({{empresas}})
      AND contasapagar.DataQuitacao IS NOT NULL
      AND contasapagar.DataQuitacao >= :data_inicio
      AND contasapagar.DataQuitacao < DATE_ADD(:data_fim, INTERVAL 1 DAY)
    GROUP BY DATE_FORMAT(contasapagar.DataQuitacao, '%Y-%m-01')
) AS dd ON dd.PeriodoRef = dv.PeriodoRef

UNION ALL

SELECT
    DATE_FORMAT(dd.PeriodoRef, '%m/%Y') AS Periodo,
    DATE_FORMAT(dd.PeriodoRef, '%Y-%m') AS AnoMes,
    0 AS ValorVendas,
    ROUND(IFNULL(dd.TotalDespesas, 0), 2) AS TotalDespesas,
    ROUND(0 - IFNULL(dd.TotalDespesas, 0), 2) AS Saldo,
    NULL AS ResultadoPct,
    0 AS QtdeVendas,
    IFNULL(dd.QtdeDespesas, 0) AS QtdeDespesas,
    1 AS ExibeReceitasDespesas
FROM (
    SELECT
        DATE_FORMAT(contasapagar.DataQuitacao, '%Y-%m-01') AS PeriodoRef,
        SUM(IFNULL(contasapagar.ValorPago, 0)) AS TotalDespesas,
        COUNT(*) AS QtdeDespesas
    FROM contasapagar
    WHERE contasapagar.Cancelada IS NULL
      AND contasapagar.Empresa IN ({{empresas}})
      AND contasapagar.DataQuitacao IS NOT NULL
      AND contasapagar.DataQuitacao >= :data_inicio
      AND contasapagar.DataQuitacao < DATE_ADD(:data_fim, INTERVAL 1 DAY)
    GROUP BY DATE_FORMAT(contasapagar.DataQuitacao, '%Y-%m-01')
) AS dd
WHERE NOT EXISTS (
    SELECT 1
    FROM vendas
    WHERE vendas.Cancelada IS NULL
      AND vendas.Status {$situacao}
      AND vendas.Empresa IN ({{empresas}})
      AND IFNULL(vendas.DataFinalizacao, vendas.Data) >= :data_inicio
      AND IFNULL(vendas.DataFinalizacao, vendas.Data) < DATE_ADD(:data_fim, INTERVAL 1 DAY)
      AND DATE_FORMAT(IFNULL(vendas.DataFinalizacao, vendas.Data), '%Y-%m-01') = dd.PeriodoRef
)
ORDER BY AnoMes
SQL;

$sqlReceitas = <<<SQL
SELECT
    DATE_FORMAT(IFNULL(vendas.DataFinalizacao, vendas.Data), '%Y-%m') AS AnoMes,
    DATE_FORMAT(IFNULL(vendas.DataFinalizacao, vendas.Data), '%m/%Y') AS Periodo,
    vendas.Codigo AS CodigoVenda,
    vendas.npedido AS NPedido,
    vendas.Data,
    vendas.DataFinalizacao,
    vendas.CodigoCliente,
    CAST(IFNULL(vendas.RazaoCliente, '') AS CHAR CHARACTER SET utf8mb4) AS RazaoCliente,
    CAST(IFNULL(clientes.NomeFantasia, '') AS CHAR CHARACTER SET utf8mb4) AS NomeFantasia,
    CAST(IFNULL(vendas.CNPJ, '') AS CHAR CHARACTER SET utf8mb4) AS CNPJ,
    CAST(IFNULL(vendas.Cidade, '') AS CHAR CHARACTER SET utf8mb4) AS Cidade,
    CAST(IFNULL(vendas.UF, '') AS CHAR CHARACTER SET utf8mb4) AS UF,
    CAST(IFNULL(vendas.Tipo, '') AS CHAR CHARACTER SET utf8mb4) AS Tipo,
    vendas.CodigoVendedor,
    CAST(IFNULL(vendas.Vendedor, '') AS CHAR CHARACTER SET utf8mb4) AS Vendedor,
    CAST(IFNULL(canaisvenda.Descricao, '') AS CHAR CHARACTER SET utf8mb4) AS CanalVenda,
    ROUND(IFNULL(vendas.ValorFinalPagamentos, 0), 2) AS ValorVendas,
    ROUND(IFNULL(vendas.TotalPedido, 0), 2) AS TotalPedido,
    ROUND(IFNULL(vendas.ValorFrete, 0), 2) AS ValorFrete,
    vendas.Empresa,
    1 AS ExibeReceitasDetalhe
FROM vendas
LEFT JOIN clientes ON clientes.Codigo = vendas.CodigoCliente
LEFT JOIN canaisvenda ON canaisvenda.Codigo = vendas.CodigoCanalVenda
WHERE vendas.Cancelada IS NULL
  AND vendas.Status {$situacao}
  AND vendas.Empresa IN ({{empresas}})
  AND IFNULL(vendas.DataFinalizacao, vendas.Data) >= :data_inicio
  AND IFNULL(vendas.DataFinalizacao, vendas.Data) < DATE_ADD(:data_fim, INTERVAL 1 DAY)
ORDER BY IFNULL(vendas.DataFinalizacao, vendas.Data) DESC, vendas.Codigo DESC
SQL;

$sqlDespesas = <<<SQL
SELECT
    DATE_FORMAT(contasapagar.DataQuitacao, '%Y-%m') AS AnoMes,
    DATE_FORMAT(contasapagar.DataQuitacao, '%m/%Y') AS Periodo,
    contasapagar.Sequencia,
    contasapagar.Codigo AS CodigoFornecedor,
    CAST(IFNULL(contasapagar.RazaoSocial, '') AS CHAR CHARACTER SET utf8mb4) AS RazaoSocial,
    CAST(IFNULL(contasapagar.NDocumento, '') AS CHAR CHARACTER SET utf8mb4) AS NDocumento,
    contasapagar.Vencimento,
    contasapagar.DataLancamento,
    contasapagar.DataQuitacao,
    ROUND(IFNULL(contasapagar.Valor, 0), 2) AS Valor,
    ROUND(IFNULL(contasapagar.ValorPago, 0), 2) AS ValorPago,
    ROUND(IFNULL(contasapagar.Desconto, 0), 2) AS Desconto,
    ROUND(IFNULL(contasapagar.Juro, 0), 2) AS Juro,
    CAST(IFNULL(contasapagar.Modalidade, '') AS CHAR CHARACTER SET utf8mb4) AS Modalidade,
    CAST(IFNULL(contasapagar.Descricao, '') AS CHAR CHARACTER SET utf8mb4) AS Descricao,
    CAST(IFNULL(contasapagar.Historico, '') AS CHAR CHARACTER SET utf8mb4) AS Historico,
    CAST(IFNULL(plano_subcontas.Descricao, '') AS CHAR CHARACTER SET utf8mb4) AS DescHistorico,
    CAST(IFNULL(plano_contas.Descricao, '') AS CHAR CHARACTER SET utf8mb4) AS PlanoContas,
    CAST(IFNULL(contascorrentes.Banco, '') AS CHAR CHARACTER SET utf8mb4) AS NomeBanco,
    contasapagar.Empresa,
    1 AS ExibeDespesasDetalhe
FROM contasapagar
LEFT JOIN plano_subcontas ON plano_subcontas.ID = contasapagar.Historico
LEFT JOIN plano_contas ON plano_contas.ID = plano_subcontas.IDConta
LEFT JOIN contascorrentes ON contascorrentes.Codigo = contasapagar.CodigoContaCorrente
WHERE contasapagar.Cancelada IS NULL
  AND contasapagar.Empresa IN ({{empresas}})
  AND contasapagar.DataQuitacao IS NOT NULL
  AND contasapagar.DataQuitacao >= :data_inicio
  AND contasapagar.DataQuitacao < DATE_ADD(:data_fim, INTERVAL 1 DAY)
ORDER BY contasapagar.DataQuitacao DESC, contasapagar.Sequencia DESC
SQL;

foreach (['resumo' => $sqlResumo, 'receitas' => $sqlReceitas, 'despesas' => $sqlDespesas] as $label => $candidate) {
    $clean = sql_clean($candidate);
    if ($err = sql_validate($clean)) {
        fwrite(STDERR, "validação {$label}: {$err}\n");
        if (!empty($GLOBALS['SEED_CONNECTION_ID'])) {
            return;
        }
        exit(1);
    }
    if ($label === 'resumo') {
        $sqlResumo = $clean;
    } elseif ($label === 'receitas') {
        $sqlReceitas = $clean;
    } else {
        $sqlDespesas = $clean;
    }
}

$id = seed_upsert_report([
    'package_key' => 'mycommerce:receitas_despesas',
    'title' => 'Receitas × Despesas',
    'description' => 'Compara receitas de vendas finalizadas com despesas quitadas (contas a pagar), por mês. Clique nos valores para ver o detalhe em modal.',
    'category' => 'Financeiro',
    'sql_query' => $sqlResumo,
    'date_fields' => $dateFields,
    'tabs' => [
        ['slug' => 'resumo', 'title' => 'Resumo', 'icon' => 'bi-bar-chart', 'sql_query' => $sqlResumo, 'sort_order' => 1],
        ['slug' => 'receitas', 'title' => 'Receitas', 'icon' => 'bi-graph-up-arrow', 'sql_query' => $sqlReceitas, 'sort_order' => 2],
        ['slug' => 'despesas', 'title' => 'Despesas', 'icon' => 'bi-graph-down-arrow', 'sql_query' => $sqlDespesas, 'sort_order' => 3],
    ],
]);

if (seed_quiet()) {
    return;
}

$report = db()->query("SELECT * FROM reports WHERE id = {$id}")->fetch();
$connIds = seed_target_connection_ids();
foreach (['resumo', 'receitas', 'despesas'] as $slug) {
    $sql = $slug === 'resumo' ? $sqlResumo : ($slug === 'receitas' ? $sqlReceitas : $sqlDespesas);
    $request = report_request($report, [
        'tab' => $slug,
        'c' => [
            'periodo' => 'Período',
            'situacao' => 'Finalizadas',
        ],
        'p' => ['data_inicio' => '2026-12-01', 'data_fim' => '2026-12-14'],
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
        echo '  ex: ', $r[$c['Periodo']] ?? '',
            ' | vendas=', $r[$c['ValorVendas']] ?? '',
            ' | desp=', $r[$c['TotalDespesas']] ?? '',
            ' | saldo=', $r[$c['Saldo']] ?? '',
            "\n";
    }
}
