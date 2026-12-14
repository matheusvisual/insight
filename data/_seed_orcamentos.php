<?php
$__insightRoot = is_file(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php')
    ? dirname(__DIR__)
    : dirname(__DIR__, 2);
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) {
    require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';
}
require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'report_packages.php';

/**
 * Orçamentos – conversão (qtde e valor) total, por vendedor e por empresa.
 * Status derivado: pedido (p) com venda gerada vira vendido (v).
 */
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) { require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php'; }

$dateFields = encode_date_fields([
    'Data do orçamento' => 'o.Data',
]);

$statusFiltro = "{{status_orc|Todos=1=1|Abertos=x.StatusConv IN ('f','a')|Pedidos=x.StatusConv = 'p'|Vendidos=x.StatusConv = 'v'|Cancelados=x.StatusConv = 'x'|Abertos e pedidos=x.StatusConv IN ('f','a','p')|Sem cancelados=x.StatusConv <> 'x'}}";

$statusConv = <<<'SQL'
CASE
    WHEN o.Status = 'p' AND EXISTS (
        SELECT 1 FROM pedidosvenda pv
        WHERE pv.CodigoOrcamento = o.Codigo
          AND pv.VendaGerada IS NOT NULL
    ) THEN 'v'
    WHEN o.Status = 'p' THEN 'p'
    ELSE o.Status
END
SQL;

$statusLabel = <<<'SQL'
CASE
    WHEN x.StatusConv IN ('f', 'a') THEN 'Aberto'
    WHEN x.StatusConv = 'p' THEN 'Pedido'
    WHEN x.StatusConv = 'v' THEN 'Vendido'
    WHEN x.StatusConv = 'x' THEN 'Cancelado'
    WHEN x.StatusConv = 'e' THEN 'Excluído'
    ELSE IFNULL(x.StatusConv, 'Outro')
END
SQL;

$sqlResumo = <<<SQL
SELECT
    x.Empresa,
    x.CodigoVendedor,
    CAST(IFNULL(MAX(x.Vendedor), '') AS CHAR CHARACTER SET utf8mb4) AS Vendedor,
    SUM(CASE WHEN x.StatusConv IN ('f', 'a') THEN 1 ELSE 0 END) AS QtdeAberto,
    SUM(CASE WHEN x.StatusConv = 'p' THEN 1 ELSE 0 END) AS QtdePedido,
    SUM(CASE WHEN x.StatusConv = 'v' THEN 1 ELSE 0 END) AS QtdeVendido,
    SUM(CASE WHEN x.StatusConv = 'x' THEN 1 ELSE 0 END) AS QtdeCancelado,
    COUNT(*) AS QtdeTotal,
    ROUND(100 * SUM(CASE WHEN x.StatusConv = 'v' THEN 1 ELSE 0 END) / NULLIF(COUNT(*), 0), 2) AS TaxaConversaoQtde,
    SUM(CASE WHEN x.StatusConv IN ('f', 'a') THEN x.TotalPedido ELSE 0 END) AS ValorAberto,
    SUM(CASE WHEN x.StatusConv = 'p' THEN x.TotalPedido ELSE 0 END) AS ValorPedido,
    SUM(CASE WHEN x.StatusConv = 'v' THEN x.TotalPedido ELSE 0 END) AS ValorVendido,
    SUM(CASE WHEN x.StatusConv = 'x' THEN x.TotalPedido ELSE 0 END) AS ValorCancelado,
    SUM(x.TotalPedido) AS ValorTotal,
    ROUND(
        100 * SUM(CASE WHEN x.StatusConv = 'v' THEN x.TotalPedido ELSE 0 END)
            / NULLIF(SUM(x.TotalPedido), 0),
        2
    ) AS TaxaConversaoValor,
    1 AS ExibeOrcamentosConversao
FROM (
    SELECT
        o.Empresa,
        o.CodigoVendedor,
        o.Vendedor,
        COALESCE(o.TotalPedido, 0) AS TotalPedido,
        ({$statusConv}) AS StatusConv
    FROM orcamentos o
    WHERE o.Empresa IN ({{empresas}})
      AND {{periodo}}
) AS x
WHERE {$statusFiltro}
GROUP BY x.Empresa, x.CodigoVendedor
ORDER BY TaxaConversaoQtde DESC, QtdeVendido DESC, Vendedor
SQL;

$sqlAnalitico = <<<SQL
SELECT
    x.Codigo,
    x.Data,
    x.Hora,
    x.Empresa,
    x.IdCategoria,
    x.CodigoVendedor,
    CAST(IFNULL(x.Vendedor, '') AS CHAR CHARACTER SET utf8mb4) AS Vendedor,
    CAST(IFNULL(x.Tabela, '') AS CHAR CHARACTER SET utf8mb4) AS Tabela,
    x.CodigoCliente,
    CAST(IFNULL(x.RazaoCliente, '') AS CHAR CHARACTER SET utf8mb4) AS RazaoCliente,
    x.TotalPedido,
    CAST(IFNULL(x.ExclusaoMotivo, '') AS CHAR CHARACTER SET utf8mb4) AS ExclusaoMotivo,
    x.IdStatusOR,
    CAST(IFNULL(x.StatusOR, '') AS CHAR CHARACTER SET utf8mb4) AS StatusOR,
    CAST(IFNULL(x.StatusOriginal, '') AS CHAR CHARACTER SET utf8mb4) AS StatusOriginal,
    CAST(x.StatusConv AS CHAR CHARACTER SET utf8mb4) AS Status,
    CAST(({$statusLabel}) AS CHAR CHARACTER SET utf8mb4) AS StatusLabel,
    1 AS ExibeOrcamentosAnalitico
FROM (
    SELECT
        o.Codigo,
        o.Data,
        o.Hora,
        o.Empresa,
        o.idcategoria AS IdCategoria,
        o.CodigoVendedor,
        o.Vendedor,
        o.Tabela,
        o.CodigoCliente,
        o.RazaoCliente,
        COALESCE(o.TotalPedido, 0) AS TotalPedido,
        o.ExclusaoMotivo,
        o.IDStatusOR AS IdStatusOR,
        o.StatusOR,
        o.Status AS StatusOriginal,
        ({$statusConv}) AS StatusConv
    FROM orcamentos o
    WHERE o.Empresa IN ({{empresas}})
      AND {{periodo}}
) AS x
WHERE {$statusFiltro}
ORDER BY x.CodigoVendedor, x.Data, x.Codigo
SQL;

foreach (['resumo' => $sqlResumo, 'analitico' => $sqlAnalitico] as $label => $candidate) {
    $clean = sql_clean($candidate);
    if ($err = sql_validate($clean)) {
        fwrite(STDERR, "validação {$label}: {$err}\n");
        if (!empty($GLOBALS['SEED_CONNECTION_ID'])) { return; }
        exit(1);
    }
}

$sqlResumo = sql_clean($sqlResumo);
$sqlAnalitico = sql_clean($sqlAnalitico);

$pdo = db();
$userId = (int) $pdo->query("SELECT id FROM users WHERE email = 'teste@teste.com'")->fetchColumn();
$connIds = seed_target_connection_ids();
if (!$connIds) {
    if (!seed_quiet()) {
        fwrite(STDERR, "nenhuma conexão\n");
    }
    return;
}

$title = 'Orçamentos – Conversão';
$existing = $pdo->query('SELECT id FROM reports WHERE title = ' . $pdo->quote($title))->fetchColumn();
$data = [
    'title' => $title,
    'description' => 'Taxa de conversão de orçamentos (quantidade e valor) no total, por vendedor e por empresa. Pedido com venda gerada conta como vendido.',
    'category' => 'Vendas',
    'connection_id' => (int) ($connIds[0] ?? 0),
    'sql_query' => $sqlResumo,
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

$pdo->prepare('DELETE FROM report_tabs WHERE report_id = ?')->execute([$id]);
$insTab = $pdo->prepare('INSERT INTO report_tabs (report_id, slug, title, icon, sql_query, sort_order) VALUES (?, ?, ?, ?, ?, ?)');
$insTab->execute([$id, 'resumo', 'Resumo', 'bi-percent', $sqlResumo, 1]);
$insTab->execute([$id, 'analitico', 'Analítico', 'bi-list-ul', $sqlAnalitico, 2]);

if ($id > 0) {
    db()->prepare('UPDATE reports SET package_key = ? WHERE id = ? AND (package_key = \'\' OR package_key IS NULL)')->execute(['mycommerce:orcamentos', $id]);
    db()->prepare('UPDATE reports SET package_key = ? WHERE id = ?')->execute(['mycommerce:orcamentos', $id]);
}
echo "relatório id={$id}\n";

$report = $pdo->query("SELECT * FROM reports WHERE id = {$id}")->fetch();
foreach (['resumo' => $sqlResumo, 'analitico' => $sqlAnalitico] as $slug => $tabSql) {
    $request = report_request($report, [
        'tab' => $slug,
        'c' => [
            'periodo' => 'Data do orçamento',
            'status_orc' => 'Todos',
        ],
        'p' => ['data_inicio' => '2026-11-01', 'data_fim' => '2026-12-07'],
        'b' => [(int) ($connIds[0] ?? 1)],
    ], $tabSql);
    $result = run_report($request['sql'], $request, 8000);
    echo "=== {$slug} === ", count($result['rows']), " linhas · {$result['time_ms']} ms\n";
    foreach ($result['sources'] as $s) {
        echo "  {$s['name']}: {$s['rows']}", $s['error'] ? " ERRO {$s['error']}" : '', "\n";
    }
    echo '  cols: ', implode(', ', array_slice($result['columns'], 0, 14)), " ...\n";
    if ($result['rows'] && $slug === 'resumo') {
        $idx = array_flip($result['columns']);
        $sum = static function (string $col) use ($result, $idx): float {
            $i = $idx[$col] ?? -1;
            if ($i < 0) {
                return 0.0;
            }
            return array_sum(array_map(static fn ($r) => (float) ($r[$i] ?? 0), $result['rows']));
        };
        $qVe = $sum('QtdeVendido');
        $qTot = $sum('QtdeTotal');
        $vVe = $sum('ValorVendido');
        $vTot = $sum('ValorTotal');
        echo "  totais qtde: ab={$sum('QtdeAberto')} pe={$sum('QtdePedido')} ve={$qVe} ca={$sum('QtdeCancelado')} tot={$qTot}\n";
        echo "  totais valor: ab={$sum('ValorAberto')} ve={$vVe} ca={$sum('ValorCancelado')} tot={$vTot}\n";
        echo '  taxa qtde=', $qTot ? round(100 * $qVe / $qTot, 2) : 0, '% valor=', $vTot ? round(100 * $vVe / $vTot, 2) : 0, "%\n";
    }
}
