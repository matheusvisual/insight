<?php
$__insightRoot = is_file(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php')
    ? dirname(__DIR__)
    : dirname(__DIR__, 2);
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) {
    require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';
}
require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'report_packages.php';

/**
 * Devoluções – vendas Tipo DV com itens
 */
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) { require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php'; }

$dateFields = encode_date_fields([
    'Data da devolução' => 'vendas.Data',
    'Data de finalização' => 'IFNULL(vendas.DataFinalizacao, vendas.Data)',
]);

$situacao = "{{situacao|Todas (exceto excluídas)=NOT IN ('X')|Finalizadas=IN ('F')|Abertas=IN ('O','A')|Abertas e finalizadas=IN ('O','A','F')}}";
$tipoMov = "{{tipo_mov|Todos=1=1|Somente devolução=vendasprodutos.SequenciaDevolucao IS NOT NULL|Somente troca=vendasprodutos.SequenciaDevolucao IS NULL AND IFNULL(vendas.IdTipoPedidoMobile,0) <> 7|Somente perda=IFNULL(vendas.IdTipoPedidoMobile,0) = 7}}";

$sql = <<<SQL
SELECT DISTINCT
    vendasprodutos.Sequencia,
    cargas.Sequencia AS CodigoCarga,
    CAST(IFNULL(cargas.Descricao, '') AS CHAR CHARACTER SET utf8mb4) AS DescricaoCarga,
    CAST(IFNULL(vendas.MotivoDevolucao, '') AS CHAR CHARACTER SET utf8mb4) AS MotivoDevolucao,
    vendas.Codigo AS CodigoVenda,
    vendas.Data,
    vendas.DataFinalizacao,
    vendas.CodigoCliente,
    CAST(IFNULL(vendas.RazaoCliente, '') AS CHAR CHARACTER SET utf8mb4) AS RazaoCliente,
    CAST(IFNULL(clientes.NomeFantasia, '') AS CHAR CHARACTER SET utf8mb4) AS NomeFantasia,
    CAST(IFNULL(vendas.Observacao, '') AS CHAR CHARACTER SET utf8mb4) AS Observacao,
    vendas.CodPedDev,
    vendasprodutos.CodigoProduto,
    CAST(IFNULL(vendasprodutos.Descricao, '') AS CHAR CHARACTER SET utf8mb4) AS DescricaoProduto,
    CAST(IFNULL(TRIM(p.Secao), '') AS CHAR CHARACTER SET utf8mb4) AS Secao,
    CAST(IFNULL(TRIM(p.Grupo), '') AS CHAR CHARACTER SET utf8mb4) AS GrupoProduto,
    CAST(IFNULL(TRIM(p.SubGrupo), '') AS CHAR CHARACTER SET utf8mb4) AS SubGrupo,
    CAST(IFNULL(TRIM(p.Fabricante), '') AS CHAR CHARACTER SET utf8mb4) AS MarcaFabricante,
    COALESCE(vendasprodutos.Acrescimo, 0) AS Acrescimo,
    COALESCE(vendasprodutos.ValorCustoGerencial, 0) AS ValorCustoGerencial,
    COALESCE(vendasprodutos.Quantidade, 0) AS Quantidade,
    COALESCE(vendasprodutos.ValorUnitario, 0) AS ValorUnitario,
    COALESCE(vendasprodutos.Desconto, 0) AS Desconto,
    COALESCE(vendasprodutos.ValorTotal, 0) AS ValorTotal,
    COALESCE(vendasprodutos.ValorComissao, 0) AS ValorComissao,
    CAST('V' AS CHAR CHARACTER SET utf8mb4) AS TipoLinha,
    CAST(IFNULL(vendas.Tabela, '') AS CHAR CHARACTER SET utf8mb4) AS Tabela,
    CAST(IFNULL(vendas.FormaParcelamento, '') AS CHAR CHARACTER SET utf8mb4) AS FormaParcelamento,
    vendas.CodigoVendedor,
    CAST(IFNULL(vendas.Vendedor, '') AS CHAR CHARACTER SET utf8mb4) AS Vendedor,
    vendasprodutos.SequenciaDevolucao,
    COALESCE(vendas.ValorFinalPagamentos, 0) AS ValorFinalPagamentos,
    COALESCE(vendas.TotalPedido, 0) AS TotalPedido,
    CAST(
        CASE
            WHEN vendas.IdTipoPedidoMobile = 2 THEN 'TROCA'
            WHEN vendas.IdTipoPedidoMobile = 7 THEN 'PERDA'
            WHEN vendasprodutos.SequenciaDevolucao IS NULL THEN 'TROCA'
            ELSE 'DEVOLUÇÃO'
        END AS CHAR CHARACTER SET utf8mb4
    ) AS TipoMovimento,
    1 AS ExibeDevolucoes
FROM vendas
INNER JOIN vendasprodutos
    ON vendas.Codigo = vendasprodutos.CodigoVenda
INNER JOIN produtos p
    ON vendasprodutos.CodigoProduto = p.Codigo
INNER JOIN clientes
    ON clientes.Codigo = vendas.CodigoCliente
LEFT JOIN cargas
    ON vendas.CodigoCarregamento = cargas.Sequencia
WHERE vendasprodutos.Cancelada IS NULL
  AND vendas.Tipo = 'DV'
  AND vendas.Status {$situacao}
  AND vendas.Empresa IN ({{empresas}})
  AND {{periodo}}
  AND {$tipoMov}
  AND {{secoes}}
  AND {{grupos}}
  AND {{subgrupos}}
  AND {{marcas}}
ORDER BY vendas.Data, vendas.Codigo, vendasprodutos.Sequencia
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

$title = 'Devoluções';
$existing = $pdo->query('SELECT id FROM reports WHERE title = ' . $pdo->quote($title))->fetchColumn();
$data = [
    'title' => $title,
    'description' => 'Devoluções (DV) com itens, motivo, tipo de movimento (devolução/troca/perda), carga, vendedor e filtros de produto.',
    'category' => 'Vendas',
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
    db()->prepare('UPDATE reports SET package_key = ? WHERE id = ? AND (package_key = \'\' OR package_key IS NULL)')->execute(['mycommerce:devolucoes', $id]);
    db()->prepare('UPDATE reports SET package_key = ? WHERE id = ?')->execute(['mycommerce:devolucoes', $id]);
}
echo "relatório id={$id}\n";
$report = $pdo->query("SELECT * FROM reports WHERE id = {$id}")->fetch();
$req = report_request($report, [
    'c' => [
        'periodo' => 'Data da devolução',
        'situacao' => 'Todas (exceto excluídas)',
        'tipo_mov' => 'Todos',
    ],
    'p' => ['data_inicio' => '2026-11-01', 'data_fim' => '2026-12-07'],
    'b' => [(int) ($connIds[0] ?? 1)],
]);
$res = run_report($req['sql'], $req, 200);
echo 'linhas: ', count($res['rows']), " · {$res['time_ms']} ms\n";
foreach ($res['sources'] as $s) {
    echo "  {$s['name']}: {$s['rows']}", $s['error'] ? " ERRO {$s['error']}" : '', "\n";
}
if (!empty($res['error'])) {
    echo "ERRO: {$res['error']}\n";
}
$c = array_flip($res['columns'] ?? []);
if ($res['rows']) {
    $r0 = $res['rows'][0];
    echo 'exemplo: venda=', $r0[$c['CodigoVenda']],
        ' tipo=', $r0[$c['TipoMovimento']],
        ' prod=', $r0[$c['CodigoProduto']],
        ' tot=', $r0[$c['ValorTotal']],
        "\n";
}
