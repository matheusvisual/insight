<?php
$__insightRoot = is_file(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php')
    ? dirname(__DIR__)
    : dirname(__DIR__, 2);
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) {
    require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';
}
require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'report_packages.php';

/**
 * Resumo de Vendas Diário
 * Grid: uma linha por venda (permite montar painéis de parcelamento/modalidade/resumo).
 * Painéis JS: resumo diário, formas de parcelamento, modalidade e à vista/à prazo.
 */
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) { require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php'; }

$dateFields = encode_date_fields([
    'Data de finalização' => 'IFNULL(vendas.DataFinalizacao, vendas.Data)',
    'Data da venda' => 'vendas.Data',
]);

$situacao = "{{situacao|Finalizadas=IN ('F')|Abertas=IN ('O')|Abertas e finalizadas=IN ('O','F')|Em edição=IN ('A','E')|Todas (exceto excluídas)=NOT IN ('X')}}";
$tipo = "{{tipo_doc|Vendas/OS sem devolução=NOT IN ('DV')|Vendas/OS com devoluções=IS NOT NULL|Somente devoluções=IN ('DV')|Somente OS=IN ('OS')|Somente VP/VD/PD=IN ('VP','VD','PD')}}";

$sql = <<<SQL
SELECT
    vendas.Empresa,
    vendas.Codigo AS CodigoVenda,
    vendas.Tipo AS TipoDoc,
    DATE_FORMAT(IFNULL(vendas.DataFinalizacao, vendas.Data), '%Y-%m-%d') AS DataReferencia,
    DATE_FORMAT(IFNULL(vendas.DataFinalizacao, vendas.Data), '%d/%m/%Y') AS DataVenda,
    IFNULL(vendas.DataFinalizacao, vendas.Data) AS DataFinalizacao,
    vendas.Hora,
    vendas.CodigoCliente,
    vendas.RazaoCliente,
    clientes.CodigoRamoAtividade,
    clientes.RamoAtividade,
    vendas.Presenca,
    vendas.Tabela,
    vendas.CodigoCanalVenda,
    vendas.DescricaoCanalVenda,
    vendas.CodigoVendedor,
    vendas.Vendedor,
    vendas.FormaParcelamento,
    MID(vendas.FormaParcelamento, 1, 3) AS CodigoParcelamento,
    COALESCE(fp.Descricao, MID(vendas.FormaParcelamento, 1, 3)) AS FormaParcelamentoDesc,
    vendas.ModalidadeCB,
    vendas.CodigoModalidadeCB,
    COALESCE(vendas.ValorFinalPagamentos, 0) AS ValorFinalPagamentos,
    COALESCE(vendas.ValorEntrada, 0) AS Avista,
    (COALESCE(vendas.ValorFinalPagamentos, 0) - COALESCE(vendas.ValorEntrada, 0)) AS APrazo,
    COALESCE(vp.ValorDesconto, 0) AS ValorDesconto,
    COALESCE(promo.ValorDescontoPromocao, 0) AS ValorDescontoPromocao,
    (COALESCE(vp.ValorDesconto, 0) + COALESCE(promo.ValorDescontoPromocao, 0)) AS TotalDesconto,
    (
        COALESCE(vendas.ValorFinalPagamentos, 0)
        + COALESCE(vp.ValorDesconto, 0)
        + COALESCE(promo.ValorDescontoPromocao, 0)
    ) AS TotalVendaBruta,
    COALESCE(vs.ValorTotalServico, 0) AS ValorTotalServico,
    COALESCE(i.QtdeItens, 0) AS QtdeItens,
    COALESCE((
        SELECT SUM(sub.ValorPendente)
        FROM contasaReceber sub
        WHERE sub.CodigoVenda = vendas.Codigo
          AND sub.Cancelada IS NULL
    ), 0) AS Cr,
    1 AS ExibeParcelamento
FROM vendas
LEFT JOIN clientes ON clientes.Codigo = vendas.CodigoCliente
LEFT JOIN formaparcelamento fp
    ON fp.Codigo = MID(vendas.FormaParcelamento, 1, 3)
   AND fp.Cancelado IS NULL
LEFT JOIN (
    SELECT
        CodigoVenda,
        IF(
            SUM(vendasprodutos.Desconto) > 0,
            SUM(vendasprodutos.ValorTabela * vendasprodutos.Quantidade) - SUM(vendasprodutos.ValorTotal),
            0
        ) AS ValorDesconto
    FROM vendasprodutos
    WHERE Cancelada IS NULL
    GROUP BY CodigoVenda
) AS vp ON vp.CodigoVenda = vendas.Codigo
LEFT JOIN (
    SELECT
        CodigoVenda,
        SUM((VVendaT1 - ValorTabela) * Quantidade) AS ValorDescontoPromocao
    FROM vendasprodutos
    WHERE Cancelada IS NULL
      AND PrecoEmPromocao = 1
    GROUP BY CodigoVenda
) AS promo ON promo.CodigoVenda = vendas.Codigo
LEFT JOIN (
    SELECT CodigoVenda, SUM(vendasservicos.ValorTotal) AS ValorTotalServico
    FROM vendasservicos
    WHERE COALESCE(vendasservicos.Cancelada, 0) = 0
    GROUP BY CodigoVenda
) AS vs ON vs.CodigoVenda = vendas.Codigo
LEFT JOIN (
    SELECT CodigoVenda, SUM(vendasprodutos.Quantidade) AS QtdeItens
    FROM vendasprodutos
    WHERE Cancelada IS NULL
    GROUP BY CodigoVenda
) AS i ON i.CodigoVenda = vendas.Codigo
WHERE vendas.Status {$situacao}
  AND vendas.Tipo {$tipo}
  AND vendas.Cancelada IS NULL
  AND vendas.Empresa IN ({{empresas}})
  AND {{periodo}}
ORDER BY DataReferencia, vendas.Codigo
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

$title = 'Resumo Vendas Diário';
$existing = $pdo->query("SELECT id FROM reports WHERE title = " . $pdo->quote($title))->fetchColumn();
$data = [
    'title' => $title,
    'description' => 'Resumo diário de vendas com totalização à vista/à prazo, descontos, formas de parcelamento e modalidades de recebimento.',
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
    db()->prepare('UPDATE reports SET package_key = ? WHERE id = ? AND (package_key = \'\' OR package_key IS NULL)')->execute(['mycommerce:resumo_diario', $id]);
    db()->prepare('UPDATE reports SET package_key = ? WHERE id = ?')->execute(['mycommerce:resumo_diario', $id]);
}
echo "relatório id={$id}\n";
$report = $pdo->query("SELECT * FROM reports WHERE id = {$id}")->fetch();
$req = report_request($report, [
    'c' => [
        'periodo' => 'Data de finalização',
        'situacao' => 'Finalizadas',
        'tipo_doc' => 'Vendas/OS sem devolução',
    ],
    'p' => ['data_inicio' => '2026-11-01', 'data_fim' => '2026-12-07'],
    'b' => [2],
]);
$res = run_report($req['sql'], $req, 3000);
echo 'linhas: ', count($res['rows']), " · {$res['time_ms']} ms\n";
foreach ($res['sources'] as $s) {
    echo "  {$s['name']}: {$s['rows']}", $s['error'] ? " ERRO {$s['error']}" : '', "\n";
}
echo 'cols: ', implode(', ', array_slice($res['columns'], 0, 16)), " ...\n";
