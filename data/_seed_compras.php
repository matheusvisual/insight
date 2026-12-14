<?php
$__insightRoot = is_file(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php')
    ? dirname(__DIR__)
    : dirname(__DIR__, 2);
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) {
    require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';
}
require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'report_packages.php';

/**
 * Compras – entradas com itens
 * Filtros: fornecedor, seção, grupo, subgrupo, marca, modelo (X = sem nota).
 */
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) { require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php'; }

$dateFields = encode_date_fields([
    'Data de entrada' => 'entradas.DataEntrada',
    'Data de emissão' => 'entradas.DataEmissao',
]);

$modelo = "{{modelo|Todos=1=1|Com nota=UPPER(IFNULL(entradas.Modelo,'')) <> 'X'|Sem nota (modelo X)=UPPER(IFNULL(entradas.Modelo,'')) = 'X'}}";

$sql = <<<SQL
SELECT
    entradas.Empresa,
    entradas.Codigo AS CodigoEntrada,
    entradas.DataEntrada,
    entradas.DataEmissao,
    entradas.NumeroNota,
    CAST(IFNULL(entradas.Modelo, '') AS CHAR CHARACTER SET utf8mb4) AS Modelo,
    CASE WHEN UPPER(IFNULL(entradas.Modelo, '')) = 'X' THEN 'Sem nota' ELSE 'Com nota' END AS TipoNota,
    CAST(IFNULL(entradas.CondicaoPagamento, '') AS CHAR CHARACTER SET utf8mb4) AS CondicaoPagamento,
    entradas.CodigoFornecedor,
    CAST(IFNULL(entradas.RazaoFornecedor, '') AS CHAR CHARACTER SET utf8mb4) AS RazaoFornecedor,
    CAST(IFNULL(entradas.CNPJFornecedor, '') AS CHAR CHARACTER SET utf8mb4) AS CNPJFornecedor,
    entradas.idComprador,
    CAST(IFNULL(entradas.RazaoComprador, '') AS CHAR CHARACTER SET utf8mb4) AS RazaoComprador,
    entradas.ValorTotalNota,
    entradas.ValorTotalProdutos,
    (
        SELECT SUM((ep2.QuantidadeNF * ep2.QuantidadeEntrada) * COALESCE(ep2.CustoGerencial, 0))
        FROM entradasprodutos ep2
        WHERE ep2.CodigoEntrada = entradas.Codigo
    ) AS CustoProdutosNota,
    entradas.ValorFrete,
    (COALESCE(entradas.ValorSeguro, 0) + COALESCE(entradas.OutrasDespesas, 0)
        - COALESCE(entradas.ValorDesconto, 0) + COALESCE(entradas.ValorAcrescimo, 0)) AS ValorOutros,
    entradas.ValorTotalIPI,
    CAST(IFNULL(entradas.nPedidosCompra, '') AS CHAR CHARACTER SET utf8mb4) AS NPedidosCompra,
    CAST(IFNULL(entradas.MoedaEntrada, '') AS CHAR CHARACTER SET utf8mb4) AS MoedaEntrada,
    entradas.me_valortotalnota AS MeValorTotalNota,

    p.Codigo AS CodigoProduto,
    CAST(IFNULL(p.CodigoFabrica, '') AS CHAR CHARACTER SET utf8mb4) AS CodigoFabrica,
    CAST(IFNULL(entradasprodutos.Descricao, p.Detalhamento) AS CHAR CHARACTER SET utf8mb4) AS DescricaoProduto,
    CAST(IFNULL(TRIM(p.Secao), '') AS CHAR CHARACTER SET utf8mb4) AS Secao,
    CAST(IFNULL(TRIM(p.Grupo), '') AS CHAR CHARACTER SET utf8mb4) AS GrupoProduto,
    CAST(IFNULL(TRIM(p.SubGrupo), '') AS CHAR CHARACTER SET utf8mb4) AS SubGrupo,
    CAST(IFNULL(TRIM(p.Fabricante), '') AS CHAR CHARACTER SET utf8mb4) AS MarcaFabricante,
    CAST(IFNULL(entradasprodutos.cfop_prod, '') AS CHAR CHARACTER SET utf8mb4) AS CFOP_PROD,
    CAST(IFNULL(entradasprodutos.UNCompra, '') AS CHAR CHARACTER SET utf8mb4) AS UNCompra,
    entradasprodutos.QuantidadeNF,
    entradasprodutos.QuantidadeEntrada,
    (COALESCE(entradasprodutos.QuantidadeNF, 0) * COALESCE(entradasprodutos.QuantidadeEntrada, 0)) AS QuantidadeTotal,
    entradasprodutos.ValorUnitario,
    entradasprodutos.CustoUnitarioNF,
    entradasprodutos.CustoGerencial,
    entradasprodutos.CustoAnterior,
    p.ValorCusto,
    p.ValorCustoFiscal,
    p.PercentualT1,
    p.VendaT1 AS ProdutoVendaT1,
    entradasprodutos.PVendaT1,
    entradasprodutos.VendaT1,
    COALESCE(entradasprodutos.Frete, 0) AS FreteItem,
    COALESCE(entradasprodutos.Desconto, 0) AS DescontoItem,
    COALESCE(entradasprodutos.PICMS, 0) AS PICMS,
    COALESCE(entradasprodutos.BaseCalculoIcms, 0) AS BaseCalculoIcms,
    COALESCE(entradasprodutos.BaseIcms, 0) AS BaseIcms,
    COALESCE(entradasprodutos.Icms, 0) AS Icms,
    CAST(IFNULL(entradasprodutos.Cst, '') AS CHAR CHARACTER SET utf8mb4) AS Cst,
    COALESCE(entradasprodutos.Base_PISCofins, 0) AS BasePisCofins,
    CAST(IFNULL(entradasprodutos.Cst_pis, '') AS CHAR CHARACTER SET utf8mb4) AS CstPis,
    CAST(IFNULL(entradasprodutos.Cst_Cofins, '') AS CHAR CHARACTER SET utf8mb4) AS CstCofins,
    COALESCE(entradasprodutos.PPis, 0) AS PPis,
    COALESCE(entradasprodutos.PCofins, 0) AS PCofins,
    COALESCE(entradasprodutos.ValorPis, 0) AS ValorPis,
    COALESCE(entradasprodutos.ValorCofins, 0) AS ValorCofins,
    COALESCE(entradasprodutos.PIPI, 0) AS PIPI,
    COALESCE(entradasprodutos.IPI, 0) AS ValorIPI,
    1 AS ExibeCompras
FROM entradas
INNER JOIN entradasprodutos
    ON entradas.Codigo = entradasprodutos.CodigoEntrada
INNER JOIN produtos p
    ON entradasprodutos.Codigo = p.Codigo
LEFT JOIN coi
    ON coi.Codigo = LEFT(entradas.Operacao, 3)
WHERE entradas.Status = 'g'
  AND entradas.Cancelado IS NULL
  AND (entradas.Situacao <> 'Denegada' OR entradas.Situacao IS NULL)
  AND entradas.Empresa IN ({{empresas}})
  AND {{periodo}}
  AND {{fornecedores}}
  AND {{secoes}}
  AND {{grupos}}
  AND {{subgrupos}}
  AND {{marcas}}
  AND {$modelo}
  AND (coi.Codigo IS NULL OR IFNULL(coi.Status, '') <> 'x')
ORDER BY entradas.Codigo, entradasprodutos.Codigo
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

$title = 'Compras';
$existing = $pdo->query('SELECT id FROM reports WHERE title = ' . $pdo->quote($title))->fetchColumn();
$data = [
    'title' => $title,
    'description' => 'Entradas de compra com itens, custos, impostos e filtros por fornecedor, seção, grupo, subgrupo, marca e modelo (X = sem nota).',
    'category' => 'Comercial',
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
    db()->prepare('UPDATE reports SET package_key = ? WHERE id = ? AND (package_key = \'\' OR package_key IS NULL)')->execute(['mycommerce:compras', $id]);
    db()->prepare('UPDATE reports SET package_key = ? WHERE id = ?')->execute(['mycommerce:compras', $id]);
}
echo "relatório id={$id}\n";
$report = $pdo->query("SELECT * FROM reports WHERE id = {$id}")->fetch();
$req = report_request($report, [
    'c' => [
        'periodo' => 'Data de entrada',
        'modelo' => 'Todos',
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
    echo 'exemplo: entrada=', $r0[$c['CodigoEntrada']],
        ' NF=', $r0[$c['NumeroNota']],
        ' modelo=', $r0[$c['Modelo']],
        ' forn=', $r0[$c['RazaoFornecedor']],
        ' prod=', $r0[$c['CodigoProduto']],
        "\n";
}
