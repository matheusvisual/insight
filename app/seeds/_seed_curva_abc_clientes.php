<?php
$__insightRoot = is_file(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php')
    ? dirname(__DIR__)
    : dirname(__DIR__, 2);
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) {
    require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';
}
require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'report_packages.php';

/**
 * Curva ABC de Clientes
 *
 * Classificação por posição (quantidade de clientes):
 *   A = 20% · B = 30% · C = 50%
 *
 * Critério de ordenação (escolha): Valor | Rentabilidade | Quantidade
 * Equivalente ao Temp_Curva_ABC do ERP (QtdeVendida / TotalVenda / Total).
 */
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) { require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php'; }

$dateFields = encode_date_fields([
    'Data de finalização' => 'IFNULL(vendas.DataFinalizacao, vendas.Data)',
    'Data da venda' => 'vendas.Data',
]);

$situacao = "{{situacao|Finalizadas=IN ('F')|Abertas e finalizadas=IN ('O','F')|Todas (exceto excluídas)=NOT IN ('X')}}";
$tipo = "{{tipo_doc|Vendas/OS sem devolução=IN ('VP','VD','PD','OS')|Vendas/OS com devoluções=IN ('VP','VD','PD','OS','DV')|Somente VP/VD/PD=IN ('VP','VD','PD')|Somente OS=IN ('OS')}}";
$ordenar = "{{ordenar_por|Valor=b.TotalVenda|Rentabilidade=b.Lucro|Quantidade=b.QtdeVendida}}";

$sqlClientes = <<<SQL
SELECT
    r.CodigoCliente,
    r.RazaoCliente,
    r.NomeFantasia,
    r.CNPJ,
    r.Cidade,
    r.UF,
    r.Telefone,
    r.QtdeVendas,
    r.QtdeVendida,
    r.TotalVenda,
    r.TotalCusto,
    r.Lucro,
    r.MargemPct,
    r.TicketMedio,
    r.Posicao,
    r.TotalClientes,
    r.Total AS Total,
    r.Curva,
    r.PctClientesCurva,
    1 AS ExibeCurvaAbcClientes
FROM (
    SELECT
        b.*,
        ROW_NUMBER() OVER (ORDER BY {$ordenar} DESC, b.CodigoCliente) AS Posicao,
        COUNT(*) OVER () AS TotalClientes,
        {$ordenar} AS Total,
        CASE
            WHEN ROW_NUMBER() OVER (ORDER BY {$ordenar} DESC, b.CodigoCliente)
                <= GREATEST(1, CEIL(COUNT(*) OVER () * 0.20))
            THEN 'A'
            WHEN ROW_NUMBER() OVER (ORDER BY {$ordenar} DESC, b.CodigoCliente)
                <= GREATEST(1, CEIL(COUNT(*) OVER () * 0.50))
            THEN 'B'
            ELSE 'C'
        END AS Curva,
        CASE
            WHEN ROW_NUMBER() OVER (ORDER BY {$ordenar} DESC, b.CodigoCliente)
                <= GREATEST(1, CEIL(COUNT(*) OVER () * 0.20))
            THEN 20
            WHEN ROW_NUMBER() OVER (ORDER BY {$ordenar} DESC, b.CodigoCliente)
                <= GREATEST(1, CEIL(COUNT(*) OVER () * 0.50))
            THEN 30
            ELSE 50
        END AS PctClientesCurva
    FROM (
        SELECT
            vendas.CodigoCliente,
            CAST(IFNULL(MAX(IFNULL(NULLIF(TRIM(cli.RazaoSocial), ''), vendas.RazaoCliente)), '') AS CHAR CHARACTER SET utf8mb4) AS RazaoCliente,
            CAST(IFNULL(MAX(cli.NomeFantasia), '') AS CHAR CHARACTER SET utf8mb4) AS NomeFantasia,
            CAST(IFNULL(MAX(IFNULL(NULLIF(TRIM(cli.CNPJ), ''), vendas.CNPJ)), '') AS CHAR CHARACTER SET utf8mb4) AS CNPJ,
            CAST(IFNULL(MAX(cli.Cidade), '') AS CHAR CHARACTER SET utf8mb4) AS Cidade,
            CAST(IFNULL(MAX(cli.UF), '') AS CHAR CHARACTER SET utf8mb4) AS UF,
            CAST(IFNULL(MAX(cli.Telefone1), '') AS CHAR CHARACTER SET utf8mb4) AS Telefone,
            COUNT(DISTINCT vendas.Codigo) AS QtdeVendas,
            ROUND(SUM(IFNULL(prod.QtdeVendida, 0)), 4) AS QtdeVendida,
            ROUND(SUM(
                CASE
                    WHEN vendas.Tipo = 'DV' THEN -ABS(COALESCE(vendas.ValorFinalPagamentos, vendas.TotalPedido, 0))
                    ELSE COALESCE(vendas.ValorFinalPagamentos, vendas.TotalPedido, 0)
                END
            ), 2) AS TotalVenda,
            ROUND(SUM(IFNULL(prod.TotalCusto, 0) + IFNULL(serv.CustoServicos, 0)), 2) AS TotalCusto,
            ROUND(
                SUM(
                    CASE
                        WHEN vendas.Tipo = 'DV' THEN -ABS(COALESCE(vendas.ValorFinalPagamentos, vendas.TotalPedido, 0))
                        ELSE COALESCE(vendas.ValorFinalPagamentos, vendas.TotalPedido, 0)
                    END
                )
                - SUM(IFNULL(prod.TotalCusto, 0) + IFNULL(serv.CustoServicos, 0))
            , 2) AS Lucro,
            ROUND(
                100 * (
                    SUM(
                        CASE
                            WHEN vendas.Tipo = 'DV' THEN -ABS(COALESCE(vendas.ValorFinalPagamentos, vendas.TotalPedido, 0))
                            ELSE COALESCE(vendas.ValorFinalPagamentos, vendas.TotalPedido, 0)
                        END
                    )
                    - SUM(IFNULL(prod.TotalCusto, 0) + IFNULL(serv.CustoServicos, 0))
                ) / NULLIF(SUM(
                    CASE
                        WHEN vendas.Tipo = 'DV' THEN -ABS(COALESCE(vendas.ValorFinalPagamentos, vendas.TotalPedido, 0))
                        ELSE COALESCE(vendas.ValorFinalPagamentos, vendas.TotalPedido, 0)
                    END
                ), 0)
            , 2) AS MargemPct,
            ROUND(
                SUM(
                    CASE
                        WHEN vendas.Tipo = 'DV' THEN -ABS(COALESCE(vendas.ValorFinalPagamentos, vendas.TotalPedido, 0))
                        ELSE COALESCE(vendas.ValorFinalPagamentos, vendas.TotalPedido, 0)
                    END
                ) / NULLIF(COUNT(DISTINCT vendas.Codigo), 0)
            , 2) AS TicketMedio
        FROM vendas
        LEFT JOIN clientes cli ON cli.Codigo = vendas.CodigoCliente
        LEFT JOIN (
            SELECT
                vp.CodigoVenda,
                SUM(CASE WHEN vendas.Tipo <> 'DV' THEN vp.Quantidade ELSE -vp.Quantidade END) AS QtdeVendida,
                SUM(CASE WHEN vendas.Tipo <> 'DV' THEN (vp.Quantidade * COALESCE(vp.ValorCustoGerencial, vp.ValorCusto, 0)) ELSE 0 END) AS TotalCusto
            FROM vendasprodutos vp
            INNER JOIN vendas ON vendas.Codigo = vp.CodigoVenda
            WHERE COALESCE(vp.Cancelada, 0) = 0
            GROUP BY vp.CodigoVenda
        ) AS prod ON prod.CodigoVenda = vendas.Codigo
        LEFT JOIN (
            SELECT
                vs.CodigoVenda,
                SUM(COALESCE(vs.CustoTotal, 0)) AS CustoServicos
            FROM vendasservicos vs
            WHERE COALESCE(vs.Cancelada, 0) = 0
            GROUP BY vs.CodigoVenda
        ) AS serv ON serv.CodigoVenda = vendas.Codigo
        WHERE vendas.Status {$situacao}
          AND vendas.Tipo {$tipo}
          AND vendas.Cancelada IS NULL
          AND vendas.Empresa IN ({{empresas}})
          AND {{periodo}}
          AND vendas.CodigoCliente IS NOT NULL
        GROUP BY vendas.CodigoCliente
        HAVING (
            ROUND(SUM(IFNULL(prod.QtdeVendida, 0)), 4) <> 0
            OR ROUND(SUM(
                CASE
                    WHEN vendas.Tipo = 'DV' THEN -ABS(COALESCE(vendas.ValorFinalPagamentos, vendas.TotalPedido, 0))
                    ELSE COALESCE(vendas.ValorFinalPagamentos, vendas.TotalPedido, 0)
                END
            ), 2) <> 0
        )
    ) AS b
) AS r
ORDER BY r.Posicao
SQL;

$sqlResumo = <<<SQL
SELECT
    x.Curva,
    COUNT(*) AS QtdeClientes,
    ROUND(100 * COUNT(*) / NULLIF(MAX(x.TotalClientes), 0), 2) AS PctClientes,
    ROUND(SUM(x.QtdeVendida), 4) AS QtdeVendida,
    ROUND(SUM(x.TotalVenda), 2) AS TotalVenda,
    ROUND(100 * SUM(x.TotalVenda) / NULLIF(SUM(SUM(x.TotalVenda)) OVER (), 0), 2) AS PctVenda,
    ROUND(SUM(x.TotalCusto), 2) AS TotalCusto,
    ROUND(SUM(x.Lucro), 2) AS Lucro,
    ROUND(AVG(x.MargemPct), 2) AS MargemMediaPct,
    ROUND(AVG(x.TicketMedio), 2) AS TicketMedio,
    1 AS ExibeCurvaAbcResumo
FROM (
{$sqlClientes}
) AS x
GROUP BY x.Curva
ORDER BY FIELD(x.Curva, 'A', 'B', 'C')
SQL;

// sqlClientes already has Exibe flag; for resumo we wrap — but nested ExibeCurvaAbcClientes may confuse JS.
// Strip flag from inner by rebuilding resumo from same base without flag — simpler: use clean inner.

$sqlResumo = <<<SQL
SELECT
    r.Curva,
    COUNT(*) AS QtdeClientes,
    ROUND(100 * COUNT(*) / NULLIF(MAX(r.TotalClientes), 0), 2) AS PctClientes,
    ROUND(SUM(r.QtdeVendida), 4) AS QtdeVendida,
    ROUND(SUM(r.TotalVenda), 2) AS TotalVenda,
    ROUND(100 * SUM(r.TotalVenda) / NULLIF(SUM(SUM(r.TotalVenda)) OVER (), 0), 2) AS PctVenda,
    ROUND(SUM(r.TotalCusto), 2) AS TotalCusto,
    ROUND(SUM(r.Lucro), 2) AS Lucro,
    ROUND(AVG(r.MargemPct), 2) AS MargemMediaPct,
    ROUND(AVG(r.TicketMedio), 2) AS TicketMedio,
    1 AS ExibeCurvaAbcResumo
FROM (
    SELECT
        b.*,
        ROW_NUMBER() OVER (ORDER BY {$ordenar} DESC, b.CodigoCliente) AS Posicao,
        COUNT(*) OVER () AS TotalClientes,
        {$ordenar} AS Total,
        CASE
            WHEN ROW_NUMBER() OVER (ORDER BY {$ordenar} DESC, b.CodigoCliente)
                <= GREATEST(1, CEIL(COUNT(*) OVER () * 0.20))
            THEN 'A'
            WHEN ROW_NUMBER() OVER (ORDER BY {$ordenar} DESC, b.CodigoCliente)
                <= GREATEST(1, CEIL(COUNT(*) OVER () * 0.50))
            THEN 'B'
            ELSE 'C'
        END AS Curva
    FROM (
        SELECT
            vendas.CodigoCliente,
            ROUND(SUM(IFNULL(prod.QtdeVendida, 0)), 4) AS QtdeVendida,
            ROUND(SUM(
                CASE
                    WHEN vendas.Tipo = 'DV' THEN -ABS(COALESCE(vendas.ValorFinalPagamentos, vendas.TotalPedido, 0))
                    ELSE COALESCE(vendas.ValorFinalPagamentos, vendas.TotalPedido, 0)
                END
            ), 2) AS TotalVenda,
            ROUND(SUM(IFNULL(prod.TotalCusto, 0) + IFNULL(serv.CustoServicos, 0)), 2) AS TotalCusto,
            ROUND(
                SUM(
                    CASE
                        WHEN vendas.Tipo = 'DV' THEN -ABS(COALESCE(vendas.ValorFinalPagamentos, vendas.TotalPedido, 0))
                        ELSE COALESCE(vendas.ValorFinalPagamentos, vendas.TotalPedido, 0)
                    END
                )
                - SUM(IFNULL(prod.TotalCusto, 0) + IFNULL(serv.CustoServicos, 0))
            , 2) AS Lucro,
            ROUND(
                100 * (
                    SUM(
                        CASE
                            WHEN vendas.Tipo = 'DV' THEN -ABS(COALESCE(vendas.ValorFinalPagamentos, vendas.TotalPedido, 0))
                            ELSE COALESCE(vendas.ValorFinalPagamentos, vendas.TotalPedido, 0)
                        END
                    )
                    - SUM(IFNULL(prod.TotalCusto, 0) + IFNULL(serv.CustoServicos, 0))
                ) / NULLIF(SUM(
                    CASE
                        WHEN vendas.Tipo = 'DV' THEN -ABS(COALESCE(vendas.ValorFinalPagamentos, vendas.TotalPedido, 0))
                        ELSE COALESCE(vendas.ValorFinalPagamentos, vendas.TotalPedido, 0)
                    END
                ), 0)
            , 2) AS MargemPct,
            ROUND(
                SUM(
                    CASE
                        WHEN vendas.Tipo = 'DV' THEN -ABS(COALESCE(vendas.ValorFinalPagamentos, vendas.TotalPedido, 0))
                        ELSE COALESCE(vendas.ValorFinalPagamentos, vendas.TotalPedido, 0)
                    END
                ) / NULLIF(COUNT(DISTINCT vendas.Codigo), 0)
            , 2) AS TicketMedio
        FROM vendas
        LEFT JOIN (
            SELECT
                vp.CodigoVenda,
                SUM(CASE WHEN vendas.Tipo <> 'DV' THEN vp.Quantidade ELSE -vp.Quantidade END) AS QtdeVendida,
                SUM(CASE WHEN vendas.Tipo <> 'DV' THEN (vp.Quantidade * COALESCE(vp.ValorCustoGerencial, vp.ValorCusto, 0)) ELSE 0 END) AS TotalCusto
            FROM vendasprodutos vp
            INNER JOIN vendas ON vendas.Codigo = vp.CodigoVenda
            WHERE COALESCE(vp.Cancelada, 0) = 0
            GROUP BY vp.CodigoVenda
        ) AS prod ON prod.CodigoVenda = vendas.Codigo
        LEFT JOIN (
            SELECT
                vs.CodigoVenda,
                SUM(COALESCE(vs.CustoTotal, 0)) AS CustoServicos
            FROM vendasservicos vs
            WHERE COALESCE(vs.Cancelada, 0) = 0
            GROUP BY vs.CodigoVenda
        ) AS serv ON serv.CodigoVenda = vendas.Codigo
        WHERE vendas.Status {$situacao}
          AND vendas.Tipo {$tipo}
          AND vendas.Cancelada IS NULL
          AND vendas.Empresa IN ({{empresas}})
          AND {{periodo}}
          AND vendas.CodigoCliente IS NOT NULL
        GROUP BY vendas.CodigoCliente
        HAVING (
            ROUND(SUM(IFNULL(prod.QtdeVendida, 0)), 4) <> 0
            OR ROUND(SUM(
                CASE
                    WHEN vendas.Tipo = 'DV' THEN -ABS(COALESCE(vendas.ValorFinalPagamentos, vendas.TotalPedido, 0))
                    ELSE COALESCE(vendas.ValorFinalPagamentos, vendas.TotalPedido, 0)
                END
            ), 2) <> 0
        )
    ) AS b
) AS r
GROUP BY r.Curva
ORDER BY FIELD(r.Curva, 'A', 'B', 'C')
SQL;

foreach (['clientes' => $sqlClientes, 'resumo' => $sqlResumo] as $label => $candidate) {
    $clean = sql_clean($candidate);
    if ($err = sql_validate($clean)) {
        fwrite(STDERR, "validação {$label}: {$err}\n");
        if (!empty($GLOBALS['SEED_CONNECTION_ID'])) {
            return;
        }
        exit(1);
    }
    if ($label === 'clientes') {
        $sqlClientes = $clean;
    } else {
        $sqlResumo = $clean;
    }
}

$id = seed_upsert_report([
    'package_key' => 'mycommerce:curva_abc_clientes',
    'title' => 'Curva ABC Clientes',
    'description' => 'Curva ABC de clientes por valor, rentabilidade ou quantidade. A=20%, B=30%, C=50% dos clientes. Totais por curva, lista de clientes e exportação.',
    'category' => 'Vendas',
    'sql_query' => $sqlClientes,
    'date_fields' => $dateFields,
    'tabs' => [
        ['slug' => 'clientes', 'title' => 'Clientes', 'icon' => 'bi-people', 'sql_query' => $sqlClientes, 'sort_order' => 1],
        ['slug' => 'resumo', 'title' => 'Totais por curva', 'icon' => 'bi-pie-chart', 'sql_query' => $sqlResumo, 'sort_order' => 2],
    ],
]);

if (seed_quiet()) {
    return;
}

$report = db()->query("SELECT * FROM reports WHERE id = {$id}")->fetch();
$connIds = seed_target_connection_ids();
foreach (['clientes', 'resumo'] as $slug) {
    $sql = $slug === 'clientes' ? $sqlClientes : $sqlResumo;
    $request = report_request($report, [
        'tab' => $slug,
        'c' => [
            'periodo' => 'Data de finalização',
            'situacao' => 'Finalizadas',
            'tipo_doc' => 'Vendas/OS sem devolução',
            'ordenar_por' => 'Valor',
        ],
        'p' => ['data_inicio' => '2026-11-01', 'data_fim' => '2026-12-14'],
        'b' => [(int) ($connIds[0] ?? 1)],
    ], $sql);
    $result = run_report($request['sql'], $request, 8000);
    echo "=== {$slug} === ", count($result['rows']), " linhas · {$result['time_ms']} ms\n";
    foreach ($result['sources'] as $s) {
        echo "  {$s['name']}: {$s['rows']}", $s['error'] ? " ERRO {$s['error']}" : '', "\n";
    }
    echo '  cols: ', implode(', ', array_slice($result['columns'], 0, 14)), " ...\n";
    if ($result['rows'] && $slug === 'resumo') {
        $c = array_flip($result['columns']);
        foreach ($result['rows'] as $r) {
            echo '  curva=', $r[$c['Curva']] ?? '',
                ' cli=', $r[$c['QtdeClientes']] ?? '',
                ' venda=', $r[$c['TotalVenda']] ?? '',
                "\n";
        }
    }
}
