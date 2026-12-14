<?php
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

$situacao = "{{situacao|Finalizadas=IN ('F')|Abertas=IN ('O')|Em edição=IN ('A','E')|Todas (exceto excluídas)=NOT IN ('X')}}";
$tipo = "{{tipo_doc|Vendas (sem devolução)=NOT IN ('DV')|Somente devoluções=IN ('DV')|Somente OS=IN ('OS')|Somente VP/VD/PD=IN ('VP','VD','PD')|Todos os tipos=IS NOT NULL}}";

$produtos = <<<SQL
SELECT
    vendas.Empresa,
    vendas.Tipo AS TipoDoc,
    'V' AS TipoLinha,
    vendas.Codigo AS Codigo,
    {{data_periodo}} AS DataReferencia,
    vendas.Data,
    vendas.DataFinalizacao,
    vendas.Hora,
    vendas.CodigoCliente,
    vendas.RazaoCliente,
    cli_cli.CNPJ,
    cli_cli.CPF,
    cli_cli.RamoAtividade,
    cli_cli.Telefone1,
    cli_cli.Telefone2,
    cli_cli.Endereco AS EnderecoCliente,
    cli_cli.Numero AS NumeroCliente,
    cli_cli.Bairro AS BairroCliente,
    cli_cli.Cidade AS CidadeCliente,
    cli_cli.UF AS UFCliente,
    cli_cli.Complemento AS ComplementoCliente,
    cli_cli.Grupo AS GrupoCliente,
    vendas.CNPJ AS CNPJCPFVenda,
    vendas.CodigoVendedor,
    vendas.Vendedor,
    vendas.Usuario,
    vendas.Terminal,
    vendas.Tabela,
    vendas.FormaParcelamento,
    fp.PrazoMedio,
    vendas.ModalidadeCB,
    cv.Codigo AS CodigoCanalVenda,
    cv.Descricao AS DescricaoCanalVenda,
    vendas.NumeroNF,
    vendas.NumeroPedidoVendedor,
    vendas.npedido AS CodPedido,
    vendas.Observacao,
    vendas.Observacao2,
    vendas.Observacao3,
    vendas.ObsInterna,
    vendas.Marca,
    vendas.Modelo,
    vendas.Objeto,
    vp.Sequencia,
    vp.CodigoProduto,
    vp.Descricao,
    NULL AS DescServicos,
    p.Referencia,
    p.UNVenda,
    p.UnCompra,
    p.CodigoFabrica,
    p.CodigoBarras,
    p.NCM,
    p.Secao,
    IF(p.Grupo IS NULL, '', p.Grupo) AS GrupoProduto,
    p.SubGrupo,
    IFNULL(TRIM(p.Fabricante), '') AS MarcaFabricante,
    p.IPI,
    p.Colecao,
    p.Detalhamento,
    p.QuantidadeCx,
    p.VolumeMl,
    p.Largura,
    p.Altura,
    p.Comprimento,
    p.AliquotaIcms,
    p.ModalidadeControle,
    COALESCE(vp.TextoObservacao, p.TextoObserva) AS TextoObservacao,
    p.Anvisa,
    IFNULL(pa.Prateleira, p.Parteleira) AS Prateleira,
    vp.Quantidade,
    vp.ValorUnitario,
    vp.ValorTabela,
    vp.ValorTotal,
    vp.ValorTotal AS ValorTotalBruto,
    vp.Desconto,
    vp.Acrescimo,
    vp.ValorCusto,
    vp.ValorCustoGerencial,
    (vp.ValorCusto * vp.Quantidade) AS CustoTotal,
    vp.ValorComissao,
    vp.Bonificacao,
    vp.VVendaT1,
    vp.PesoBruto,
    vp.PesoLiquido,
    vp.PrecoemPromocao,
    vp.CodigoGrade,
    vp.IDTabela,
    tab.Descricao AS TabelaProduto,
    IFNULL(vp.Cancelada, 0) AS ItemCancelado,
    vp.SequenciaDevolucao,
    vp.CodVendedorEntrega,
    cli_ent.RazaoSocial AS RazaoSocialVendedor,
    cli_ent.Telefone1 AS TelefoneEntrega1,
    cli_ent.Telefone2 AS TelefoneEntrega2,
    cs.Quantidade AS QtdeComissao,
    cs.CodigoFuncionario,
    cs.NomeFuncionario,
    vendas.TotalPedido,
    vendas.TotalServicos,
    vendas.ValorEntrada,
    vendas.ValorFinalPagamentos,
    vendas.ValorFrete,
    COALESCE((
        SELECT SUM(sub.ValorPendente) FROM contasaReceber sub
        WHERE sub.CodigoVenda = vendas.Codigo AND sub.Cancelada IS NULL
    ), 0) AS ValorPendenteCR,
    COALESCE((
        SELECT SUM(subvp.ValorTotal) FROM vendasprodutos subvp
        WHERE subvp.CodigoVenda = vendas.Codigo AND COALESCE(subvp.Cancelada, 0) = 0
    ), 0) AS TotalProdutosVenda,
    cr.QuantidadePagamentos
FROM vendas
INNER JOIN vendasprodutos vp ON vp.CodigoVenda = vendas.Codigo
LEFT JOIN produtos p ON p.Codigo = vp.CodigoProduto
LEFT JOIN produtos_auxiliar pa ON pa.CodigoProduto = vp.CodigoProduto AND pa.Empresa = vendas.Empresa
LEFT JOIN clientes cli_cli ON cli_cli.Codigo = vendas.CodigoCliente
LEFT JOIN clientes cli_ent ON cli_ent.Codigo = vp.CodVendedorEntrega
LEFT JOIN canaisvenda cv ON cv.Codigo = vendas.CodigoCanalVenda
LEFT JOIN formaparcelamento fp ON fp.Codigo = MID(vendas.FormaParcelamento, 1, 3) AND fp.Cancelado IS NULL
LEFT JOIN tabelas tab ON tab.Codigo = vp.IDTabela
LEFT JOIN comissoesservico cs ON cs.CodigoVenda = vendas.Codigo AND cs.ComissaoVendedor IS NULL
LEFT JOIN contasaReceber cr ON cr.CodigoVenda = vendas.Codigo AND (cr.Cancelada IS NULL OR cr.Cancelada = 0)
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
GROUP BY vp.Sequencia
SQL;

$servicos = <<<SQL
SELECT
    vendas.Empresa,
    vendas.Tipo AS TipoDoc,
    'S' AS TipoLinha,
    vendas.Codigo AS Codigo,
    {{data_periodo}} AS DataReferencia,
    vendas.Data,
    vendas.DataFinalizacao,
    vendas.Hora,
    vendas.CodigoCliente,
    vendas.RazaoCliente,
    cli_cli.CNPJ,
    cli_cli.CPF,
    cli_cli.RamoAtividade,
    cli_cli.Telefone1,
    cli_cli.Telefone2,
    cli_cli.Endereco AS EnderecoCliente,
    cli_cli.Numero AS NumeroCliente,
    cli_cli.Bairro AS BairroCliente,
    cli_cli.Cidade AS CidadeCliente,
    cli_cli.UF AS UFCliente,
    cli_cli.Complemento AS ComplementoCliente,
    cli_cli.Grupo AS GrupoCliente,
    vendas.CNPJ AS CNPJCPFVenda,
    vendas.CodigoVendedor,
    vendas.Vendedor,
    vendas.Usuario,
    vendas.Terminal,
    vendas.Tabela,
    vendas.FormaParcelamento,
    fp.PrazoMedio,
    vendas.ModalidadeCB,
    cv.Codigo AS CodigoCanalVenda,
    cv.Descricao AS DescricaoCanalVenda,
    vendas.NumeroNF,
    vendas.NumeroPedidoVendedor,
    vendas.npedido AS CodPedido,
    vendas.Observacao,
    vendas.Observacao2,
    vendas.Observacao3,
    vendas.ObsInterna,
    vendas.Marca,
    vendas.Modelo,
    vendas.Objeto,
    vs.Sequencia,
    vs.CodigoServico AS CodigoProduto,
    vs.Descricao,
    vs.DescExpandida AS DescServicos,
    '' AS Referencia,
    '' AS UNVenda,
    '' AS UnCompra,
    NULL AS CodigoFabrica,
    NULL AS CodigoBarras,
    NULL AS NCM,
    NULL AS Secao,
    '' AS GrupoProduto,
    NULL AS SubGrupo,
    '' AS MarcaFabricante,
    NULL AS IPI,
    NULL AS Colecao,
    NULL AS Detalhamento,
    NULL AS QuantidadeCx,
    0 AS VolumeMl,
    0 AS Largura,
    0 AS Altura,
    0 AS Comprimento,
    NULL AS AliquotaIcms,
    NULL AS ModalidadeControle,
    '' AS TextoObservacao,
    '' AS Anvisa,
    NULL AS Prateleira,
    vs.Quantidade,
    vs.ValorUnitario,
    vs.ValorNormal AS ValorTabela,
    vs.ValorTotal,
    vs.ValorTotal AS ValorTotalBruto,
    0 AS Desconto,
    0 AS Acrescimo,
    0 AS ValorCusto,
    (vs.CustoTotal / NULLIF(vs.Quantidade, 0)) AS ValorCustoGerencial,
    vs.CustoTotal AS CustoTotal,
    COALESCE((
        SELECT SUM(cs2.ValorComissao) FROM comissoesservico cs2
        WHERE cs2.SequenciaServico = vs.Sequencia AND cs2.ComissaoVendedor IS NULL
    ), 0) AS ValorComissao,
    NULL AS Bonificacao,
    NULL AS VVendaT1,
    0 AS PesoBruto,
    0 AS PesoLiquido,
    NULL AS PrecoemPromocao,
    NULL AS CodigoGrade,
    NULL AS IDTabela,
    '' AS TabelaProduto,
    0 AS ItemCancelado,
    NULL AS SequenciaDevolucao,
    NULL AS CodVendedorEntrega,
    NULL AS RazaoSocialVendedor,
    NULL AS TelefoneEntrega1,
    NULL AS TelefoneEntrega2,
    cs.Quantidade AS QtdeComissao,
    cs.CodigoFuncionario,
    cs.NomeFuncionario,
    vendas.TotalPedido,
    vendas.TotalServicos,
    vendas.ValorEntrada,
    vendas.ValorFinalPagamentos,
    vendas.ValorFrete,
    COALESCE((
        SELECT SUM(sub.ValorPendente) FROM contasaReceber sub
        WHERE sub.CodigoVenda = vendas.Codigo AND sub.Cancelada IS NULL
    ), 0) AS ValorPendenteCR,
    COALESCE((
        SELECT SUM(subvp.ValorTotal) FROM vendasprodutos subvp
        WHERE subvp.CodigoVenda = vendas.Codigo AND COALESCE(subvp.Cancelada, 0) = 0
    ), 0) AS TotalProdutosVenda,
    cr.QuantidadePagamentos
FROM vendas
INNER JOIN vendasservicos vs ON vs.CodigoVenda = vendas.Codigo
LEFT JOIN clientes cli_cli ON cli_cli.Codigo = vendas.CodigoCliente
LEFT JOIN canaisvenda cv ON cv.Codigo = vendas.CodigoCanalVenda
LEFT JOIN formaparcelamento fp ON fp.Codigo = MID(vendas.FormaParcelamento, 1, 3) AND fp.Cancelado IS NULL
LEFT JOIN comissoesservico cs ON cs.SequenciaServico = vs.Sequencia AND cs.ComissaoVendedor IS NULL
LEFT JOIN contasaReceber cr ON cr.CodigoVenda = vendas.Codigo AND (cr.Cancelada IS NULL OR cr.Cancelada = 0)
WHERE vendas.Status {$situacao}
  AND vendas.Tipo {$tipo}
  AND vendas.Cancelada IS NULL
  AND COALESCE(vs.Cancelada, 0) = 0
  AND vendas.Empresa IN ({{empresas}})
  AND {{periodo}}
  AND NOT ({{produto_facet}})
GROUP BY vs.Sequencia
SQL;

$sqlAnalitico = sql_clean($produtos) . "\nUNION ALL\n" . sql_clean($servicos) . "\nORDER BY Codigo, TipoLinha DESC, CodigoProduto";

// Aba produtos: mesmas linhas de produto, com alias Produto para análise
$sqlProdutos = sql_clean(str_replace(
    'vp.Descricao,',
    'vp.Descricao AS Produto,',
    $produtos
)) . "\nORDER BY DataReferencia, Codigo, Sequencia";

foreach (['analítico' => $sqlAnalitico, 'produtos' => $sqlProdutos] as $label => $candidate) {
    if ($err = sql_validate($candidate)) {
        fwrite(STDERR, "validação {$label}: {$err}\n");
    }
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

$existing = $pdo->query("SELECT id FROM reports WHERE title = 'Vendas Analítico'")->fetchColumn();
$data = [
    'title' => 'Vendas Analítico',
    'description' => 'Produtos e serviços (VP/OS/DV) com totalização de custo, comissão, frete e lucro. Abas Analítico e Produtos.',
    'category' => 'Vendas',
    'connection_id' => (int) ($connIds[1] ?? $connIds[0]),
    'sql_query' => $sqlAnalitico,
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
$insTab->execute([$id, 'analitico', 'Analítico', 'bi-graph-up', $sqlAnalitico, 1]);
$insTab->execute([$id, 'produtos', 'Produtos', 'bi-box-seam', $sqlProdutos, 2]);

if ($id > 0) {
    db()->prepare('UPDATE reports SET package_key = ? WHERE id = ? AND (package_key = \'\' OR package_key IS NULL)')->execute(['mycommerce:vendas', $id]);
    db()->prepare('UPDATE reports SET package_key = ? WHERE id = ?')->execute(['mycommerce:vendas', $id]);
}
echo "relatório id={$id}\n";
echo 'validação analítico: ', sql_validate($sqlAnalitico) ?? 'ok', "\n";
echo 'validação produtos: ', sql_validate($sqlProdutos) ?? 'ok', "\n";

$report = $pdo->query("SELECT * FROM reports WHERE id = {$id}")->fetch();
foreach (['analitico' => $sqlAnalitico, 'produtos' => $sqlProdutos] as $slug => $tabSql) {
    $request = report_request($report, [
        'tab' => $slug,
        'c' => [
            'periodo' => 'Data de finalização',
            'situacao' => 'Finalizadas',
            'tipo_doc' => 'Vendas (sem devolução)',
        ],
        'p' => ['data_inicio' => '2026-11-01', 'data_fim' => '2026-12-07'],
        'b' => [2],
    ], $tabSql);
    $result = run_report($request['sql'], $request, 2000);
    echo "=== {$slug} === ", count($result['rows']), " linhas · {$result['time_ms']} ms\n";
    foreach ($result['sources'] as $s) {
        echo "  {$s['name']}: {$s['rows']}", $s['error'] ? " ERRO {$s['error']}" : '', "\n";
    }
    echo '  cols: ', implode(', ', array_slice($result['columns'], 0, 12)), " ...\n";
}
