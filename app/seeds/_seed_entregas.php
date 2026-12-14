<?php
$__insightRoot = is_file(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php')
    ? dirname(__DIR__)
    : dirname(__DIR__, 2);
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) {
    require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';
}
require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'report_packages.php';

/**
 * Entregas – pendentes (por venda / cliente / produto) + grupos/roteiros
 *
 * Tipo de entrega vem de entregaprevista.TipoEntrega no item:
 *   0 Entrega programada · 1 Sem previsão · 2 Entrega rede · 3 Retira pátio · 4 Entrega fornecedor
 * Relacionamento: CodigoMovimento = venda · SeqProdMovimento = vendasprodutos.Sequencia
 * EmpresaRetirada aplica-se à retirada entre unidades (TipoEntrega = 2), não a “Retira pátio”.
 */
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) { require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php'; }

$dateFields = encode_date_fields([
    'Data da venda' => 'vendas.Data',
    'Data de previsão' => 'ep.DataPrevisao',
    'Data lançamento do grupo' => 'DATE(gp.DataHora)',
    'Data de entrega' => 'e.DataEntrega',
    'Data de agendamento' => 'DATE(gp.Agendamento)',
]);

$tipoEntregaFiltro = "{{tipo_entrega|Todos=1=1|Entrega programada=COALESCE(ep.TipoEntrega,-1)=0|Sem previsão=COALESCE(ep.TipoEntrega,-1)=1|Entrega rede=COALESCE(ep.TipoEntrega,-1)=2|Retira pátio=COALESCE(ep.TipoEntrega,-1)=3|Entrega fornecedor=COALESCE(ep.TipoEntrega,-1)=4|Não informado=ep.TipoEntrega IS NULL}}";

$tipoEntregaCase = <<<'SQL'
CASE ep.TipoEntrega
    WHEN 0 THEN 'Entrega programada'
    WHEN 1 THEN 'Sem previsão'
    WHEN 2 THEN 'Entrega rede'
    WHEN 3 THEN 'Retira pátio'
    WHEN 4 THEN 'Entrega fornecedor'
    ELSE 'Não informado'
END
SQL;

$baseInner = <<<SQL
SELECT
    vendas.tipo,
    vendas.Codigo,
    produtos.Referencia,
    vendas.CodigoCliente,
    vendas.RazaoCliente,
    vendas.CNPJ,
    vendas.CodigoVendedor,
    vendas.Vendedor,
    clientes.CEP AS CepCli,
    clientes.Telefone1,
    clientes.Telefone2,
    clientes.Bairro AS BairroCli,
    vendas.Tabela,
    vendas.FormaParcelamento,
    clientes.Complemento,
    clientes.Numero AS NumeroCli,
    vp.Descricao,
    vp.CodigoBarras,
    vp.CodigoProduto,
    SUM(vp.Quantidade) AS QtdeVenda,
    clientes.NomeFantasia,
    clientes.Endereco AS EndCli,
    clientes.Cidade AS CidadeCli,
    IF(clientes.FisicaJuridica = 'F', clientes.CPF, clientes.CNPJ) AS CpfCnpj,
    IF(clientes.FisicaJuridica = 'F', clientes.RG, clientes.IE) AS IeRg,
    SUM(
        COALESCE((
            SELECT SUM(pe.QtdeEntregue) - SUM(COALESCE(pe.QtdeDevolvida, 0))
            FROM produtos_entregues pe
            WHERE pe.SeqVendaProd = vp.Sequencia
              AND pe.Cancelado IS NULL
        ), 0)
        + COALESCE((
            SELECT SUM(epp.QtdeEntregue)
            FROM entregas_pendentes_produtos epp
            LEFT JOIN entregas ON entregas.ID = epp.IDEntrega
            WHERE epp.Cancelado IS NULL
              AND epp.SeqVendaProd = vp.Sequencia
        ), 0)
    ) AS QtdeEntregue,
    (vp.ValorUnitario) AS ValorUnitario,
    (vp.ValorTotal) AS ValorTotal,
    clientes.Vendedor AS VendedorCli,
    ep.DataPrevisao AS DataPrevisao,
    (
        SELECT grupo_entregas.Agendamento
        FROM produtos_entregues
        LEFT JOIN entregas ON entregas.ID = produtos_entregues.IDEntrega
        LEFT JOIN grupo_entregas ON grupo_entregas.ID = entregas.Idgrupo
        WHERE vp.Sequencia = produtos_entregues.SeqVendaProd
          AND produtos_entregues.Cancelado IS NULL
          AND grupo_entregas.Agendamento IS NOT NULL
        LIMIT 1
    ) AS Agendamento,
    CASE WHEN clientes.Contribuinte_Icms = 0 THEN 'Não Contribuinte' ELSE 'Contribuinte' END AS Contribuinte_Icms,
    SUM(COALESCE(vp.quantDevolvida, 0)) AS QuantDevolvida,
    ep.TipoEntrega AS TipoEntregaCodigo,
    {$tipoEntregaCase} AS TipoEntrega,
    ep.EmpresaRetirada AS EmpresaRetirada
FROM vendas
INNER JOIN vendasprodutos vp ON vendas.Codigo = vp.CodigoVenda
LEFT JOIN produtos ON vp.CodigoProduto = produtos.Codigo
LEFT JOIN clientes ON vendas.CodigoCliente = clientes.Codigo
LEFT JOIN entregaprevista ep
    ON ep.CodigoMovimento = vendas.Codigo
   AND ep.SeqProdMovimento = vp.Sequencia
WHERE vendas.Status = 'F'
  AND vp.Cancelada IS NULL
  AND IFNULL(vp.MarcadoEntregue, 0) = 0
  AND vendas.Empresa IN ({{empresas}})
  AND {{periodo}}
  AND {$tipoEntregaFiltro}
GROUP BY vp.Sequencia, vendas.Codigo
SQL;

$sqlPorVenda = <<<SQL
SELECT
    QuantDevolvida,
    tipo,
    Codigo,
    Referencia,
    CodigoCliente,
    RazaoCliente,
    CNPJ,
    CodigoVendedor,
    Vendedor,
    CepCli,
    Telefone1,
    Telefone2,
    BairroCli,
    Tabela,
    FormaParcelamento,
    Complemento,
    NumeroCli,
    Descricao,
    CodigoBarras,
    CodigoProduto,
    (COALESCE(QtdeVenda, 0) - QuantDevolvida) AS QtdeVenda,
    NomeFantasia,
    EndCli,
    CidadeCli,
    CpfCnpj,
    IeRg,
    COALESCE(QtdeEntregue, 0) AS QtdeEntregue,
    ((COALESCE(QtdeVenda, 0) - QuantDevolvida) - COALESCE(QtdeEntregue, 0)) AS QtdePendente,
    ValorUnitario,
    ValorTotal,
    VendedorCli,
    DataPrevisao,
    Agendamento,
    Contribuinte_Icms,
    TipoEntregaCodigo,
    TipoEntrega,
    EmpresaRetirada
FROM (
{$baseInner}
) AS Tabela
ORDER BY Codigo, CodigoProduto
SQL;

$sqlPorCliente = <<<SQL
SELECT
    SUM(QuantDevolvida) AS QuantDevolvida,
    MAX(tipo) AS tipo,
    MAX(Codigo) AS Codigo,
    CodigoCliente,
    MAX(RazaoCliente) AS RazaoCliente,
    MAX(CNPJ) AS CNPJ,
    MAX(CodigoVendedor) AS CodigoVendedor,
    MAX(Vendedor) AS Vendedor,
    MAX(CepCli) AS CepCli,
    MAX(Telefone1) AS Telefone1,
    MAX(Telefone2) AS Telefone2,
    MAX(BairroCli) AS BairroCli,
    MAX(Tabela) AS Tabela,
    MAX(FormaParcelamento) AS FormaParcelamento,
    MAX(Complemento) AS Complemento,
    MAX(NumeroCli) AS NumeroCli,
    MAX(Descricao) AS Descricao,
    MAX(CodigoBarras) AS CodigoBarras,
    CodigoProduto,
    SUM(COALESCE(QtdeVenda, 0) - QuantDevolvida) AS QtdeVenda,
    MAX(NomeFantasia) AS NomeFantasia,
    MAX(EndCli) AS EndCli,
    MAX(CidadeCli) AS CidadeCli,
    MAX(CpfCnpj) AS CpfCnpj,
    MAX(IeRg) AS IeRg,
    SUM(COALESCE(QtdeEntregue, 0)) AS QtdeEntregue,
    SUM((COALESCE(QtdeVenda, 0) - QuantDevolvida) - COALESCE(QtdeEntregue, 0)) AS QtdePendente,
    MAX(ValorUnitario) AS ValorUnitario,
    SUM(COALESCE((QtdeVenda - QuantDevolvida) * ValorUnitario, 0)) AS ValorTotal,
    MAX(VendedorCli) AS VendedorCli,
    MAX(DataPrevisao) AS DataPrevisao,
    MAX(Agendamento) AS Agendamento,
    MAX(Contribuinte_Icms) AS Contribuinte_Icms,
    MAX(TipoEntregaCodigo) AS TipoEntregaCodigo,
    MAX(TipoEntrega) AS TipoEntrega,
    MAX(EmpresaRetirada) AS EmpresaRetirada
FROM (
{$baseInner}
) AS Tabela
GROUP BY CodigoCliente, CodigoProduto
ORDER BY RazaoCliente, CodigoProduto
SQL;

$sqlPorProduto = <<<SQL
SELECT
    SUM(QuantDevolvida) AS QuantDevolvida,
    MAX(tipo) AS tipo,
    MAX(Codigo) AS Codigo,
    MAX(CodigoCliente) AS CodigoCliente,
    MAX(RazaoCliente) AS RazaoCliente,
    MAX(CNPJ) AS CNPJ,
    MAX(CodigoVendedor) AS CodigoVendedor,
    MAX(Vendedor) AS Vendedor,
    MAX(CepCli) AS CepCli,
    MAX(Telefone1) AS Telefone1,
    MAX(Telefone2) AS Telefone2,
    MAX(BairroCli) AS BairroCli,
    MAX(Tabela) AS Tabela,
    MAX(FormaParcelamento) AS FormaParcelamento,
    MAX(Complemento) AS Complemento,
    MAX(NumeroCli) AS NumeroCli,
    MAX(Descricao) AS Descricao,
    MAX(CodigoBarras) AS CodigoBarras,
    CodigoProduto,
    SUM(COALESCE(QtdeVenda, 0) - QuantDevolvida) AS QtdeVenda,
    MAX(NomeFantasia) AS NomeFantasia,
    MAX(EndCli) AS EndCli,
    MAX(CidadeCli) AS CidadeCli,
    MAX(CpfCnpj) AS CpfCnpj,
    MAX(IeRg) AS IeRg,
    SUM(COALESCE(QtdeEntregue, 0)) AS QtdeEntregue,
    SUM((COALESCE(QtdeVenda, 0) - QuantDevolvida) - COALESCE(QtdeEntregue, 0)) AS QtdePendente,
    MAX(ValorUnitario) AS ValorUnitario,
    SUM(COALESCE(ValorTotal, 0)) AS ValorTotal,
    MAX(VendedorCli) AS VendedorCli,
    MAX(DataPrevisao) AS DataPrevisao,
    MAX(Agendamento) AS Agendamento,
    MAX(Contribuinte_Icms) AS Contribuinte_Icms,
    MAX(TipoEntregaCodigo) AS TipoEntregaCodigo,
    MAX(TipoEntrega) AS TipoEntrega,
    MAX(EmpresaRetirada) AS EmpresaRetirada
FROM (
{$baseInner}
) AS Tabela
GROUP BY CodigoProduto
ORDER BY Descricao, CodigoProduto
SQL;

$statusGrupo = "{{status_grupo|Todos=1=1|Pendentes=gp.StatusEntrega='P' AND gp.UsuarioExclusao IS NULL|Entregues=gp.StatusEntrega='E' AND gp.UsuarioExclusao IS NULL|Em andamento=gp.StatusEntrega='A' AND gp.UsuarioExclusao IS NULL|Canceladas=gp.UsuarioExclusao IS NOT NULL}}";

$sqlGrupos = <<<SQL
SELECT
    gp.Dispositivo_VsApp,
    gp.ID AS IdGrupo,
    e.ID AS IdEntrega,
    e.CodigoVenda AS CodigoVenda,
    vendas.CodigoCliente AS CodigoCliente,
    vendas.RazaoCliente AS RazaoCliente,
    vendas.Data AS Data,
    e.DataEntrega AS DataEntrega,
    DATE(gp.DataHora) AS DataLancamentoEntrega,
    DATE(gp.Agendamento) AS DataAgendamento,
    gp.Usuario AS UsuarioLancamento,
    vendas.CodigoVendedor AS Vendedor,
    CONCAT(gp.IdVeiculo, ' - ', gp.DescricaoVeiculo) AS Veiculo,
    IF(CONCAT(gp.IdEntregador, ' - ', gp.NomeEntregador) IS NULL, 'Sem Entregador', CONCAT(gp.IdEntregador, ' - ', gp.NomeEntregador)) AS Entregador,
    IF(r.Nome IS NULL, 'Sem Rota', CONCAT(r.Codigo, ' - ', r.Nome)) AS Rota,
    IF(gp.DescricaoRegiao IS NULL, 'Sem Região', CONCAT(gp.IdRegiao, ' - ', gp.DescricaoRegiao)) AS Regiao,
    gp.Descricao AS ObsEntrega,
    gp.TipoEntrega AS TipoEntrega,
    gp.StatusEntrega AS Status,
    SUM(COALESCE(pe.QtdeEntregue, 0) - COALESCE(pe.QtdeDevolvida, 0)) AS QtdeItens,
    (CASE
        WHEN gp.StatusEntrega = 'P' AND gp.UsuarioExclusao IS NULL THEN 'Pendentes'
        WHEN gp.StatusEntrega = 'E' AND gp.UsuarioExclusao IS NULL THEN 'Entregues'
        WHEN gp.StatusEntrega = 'A' AND gp.UsuarioExclusao IS NULL THEN 'Em Andamento'
        ELSE 'Canceladas'
    END) AS TipoStatus,
    IFNULL(vp.ValorTotal, 0) AS ValorTotal,
    IFNULL(vp.MarcadoEntregue, 0) AS MarcadoEntregue,
    IFNULL(vendas.TotalPedido, 0) AS TotalPedido,
    IFNULL(vendas.npedido, 0) AS NPedido,
    j.CodigoCliente AS CodigoAjudante,
    j.RazaoSocial AS NomeAjudante,
    gp.MotivoExclusao,
    gp.QtdeVendas,
    gp.Descricao
FROM grupo_entregas gp
LEFT JOIN entregas e ON e.Idgrupo = gp.ID AND e.Cancelada IS NULL
LEFT JOIN produtos_entregues pe ON pe.IDEntrega = e.ID AND pe.Cancelado IS NULL
LEFT JOIN vendasprodutos vp ON vp.Sequencia = pe.SeqVendaProd AND pe.IDEntrega = e.ID AND vp.Cancelada IS NULL
LEFT JOIN vendas ON vendas.Codigo = vp.CodigoVenda AND vendas.Codigo = e.CodigoVenda
LEFT JOIN clientes c ON vendas.CodigoCliente = c.Codigo
LEFT JOIN rotas r ON COALESCE(vendas.CodigoRota, c.Rota) = r.Codigo
LEFT JOIN ajudantes_entregas j ON j.IDGRUPO_ENTREGA = gp.ID
WHERE e.ID IS NOT NULL
  AND gp.Empresa IN ({{empresas}})
  AND {{periodo}}
  AND {$statusGrupo}
GROUP BY gp.ID, e.CodigoVenda

UNION ALL

SELECT
    gp.Dispositivo_VsApp,
    gp.ID AS IdGrupo,
    e.ID AS IdEntrega,
    vendas.Codigo AS CodigoVenda,
    vendas.CodigoCliente AS CodigoCliente,
    vendas.RazaoCliente AS RazaoCliente,
    vendas.Data AS Data,
    e.DataEntrega AS DataEntrega,
    DATE(gp.DataHora) AS DataLancamentoEntrega,
    DATE(gp.Agendamento) AS DataAgendamento,
    gp.Usuario AS UsuarioLancamento,
    vendas.CodigoVendedor AS Vendedor,
    CONCAT(gp.IdVeiculo, ' - ', gp.DescricaoVeiculo) AS Veiculo,
    IF(CONCAT(gp.IdEntregador, ' - ', gp.NomeEntregador) IS NULL, 'Sem Entregador', CONCAT(gp.IdEntregador, ' - ', gp.NomeEntregador)) AS Entregador,
    IF(r.Nome IS NULL, 'Sem Rota', CONCAT(r.Codigo, ' - ', r.Nome)) AS Rota,
    IF(gp.DescricaoRegiao IS NULL, 'Sem Região', CONCAT(gp.IdRegiao, ' - ', gp.DescricaoRegiao)) AS Regiao,
    gp.Descricao AS ObsEntrega,
    gp.TipoEntrega AS TipoEntrega,
    gp.StatusEntrega AS Status,
    SUM(COALESCE(pe.QtdeEntregue, 0)) AS QtdeItens,
    (CASE
        WHEN gp.StatusEntrega = 'P' AND gp.UsuarioExclusao IS NULL THEN 'Pendentes'
        WHEN gp.StatusEntrega = 'E' AND gp.UsuarioExclusao IS NULL THEN 'Entregues'
        WHEN gp.StatusEntrega = 'A' AND gp.UsuarioExclusao IS NULL THEN 'Em Andamento'
        ELSE 'Canceladas'
    END) AS TipoStatus,
    IFNULL(vp.ValorTotal, 0) AS ValorTotal,
    IFNULL(vp.MarcadoEntregue, 0) AS MarcadoEntregue,
    IFNULL(vendas.TotalPedido, 0) AS TotalPedido,
    IFNULL(vendas.npedido, 0) AS NPedido,
    j.CodigoCliente AS CodigoAjudante,
    j.RazaoSocial AS NomeAjudante,
    gp.MotivoExclusao,
    gp.QtdeVendas,
    gp.Descricao
FROM grupo_entregas gp
INNER JOIN entregas_pendentes e ON e.GrupoEntrega = gp.ID AND e.Cancelada IS NULL
LEFT JOIN entregas_pendentes_produtos pe ON pe.IDEntrega = e.ID AND pe.Cancelado IS NULL
LEFT JOIN vendasprodutos vp ON vp.Sequencia = pe.SeqVendaProd AND pe.IDEntrega = e.ID AND vp.Cancelada IS NULL
LEFT JOIN vendas ON vendas.Codigo = vp.CodigoVenda AND vendas.Codigo = e.CodigoVenda
LEFT JOIN clientes c ON vendas.CodigoCliente = c.Codigo
LEFT JOIN rotas r ON COALESCE(vendas.CodigoRota, c.Rota) = r.Codigo
LEFT JOIN ajudantes_entregas j ON j.IDGRUPO_ENTREGA = gp.ID
WHERE e.ID IS NOT NULL
  AND gp.Empresa IN ({{empresas}})
  AND {{periodo}}
  AND {$statusGrupo}
GROUP BY gp.ID, CodigoVenda
SQL;

foreach ([
    'por_venda' => $sqlPorVenda,
    'por_cliente' => $sqlPorCliente,
    'por_produto' => $sqlPorProduto,
    'grupos' => $sqlGrupos,
] as $label => $candidate) {
    $clean = sql_clean($candidate);
    if ($err = sql_validate($clean)) {
        fwrite(STDERR, "validação {$label}: {$err}\n");
        if (!empty($GLOBALS['SEED_CONNECTION_ID'])) { return; }
        exit(1);
    }
}

$sqlPorVenda = sql_clean($sqlPorVenda);
$sqlPorCliente = sql_clean($sqlPorCliente);
$sqlPorProduto = sql_clean($sqlPorProduto);
$sqlGrupos = sql_clean($sqlGrupos);

$pdo = db();
$userId = (int) $pdo->query("SELECT id FROM users WHERE email = 'teste@teste.com'")->fetchColumn();
$connIds = seed_target_connection_ids();
if (!$connIds) {
    if (!seed_quiet()) {
        fwrite(STDERR, "nenhuma conexão\n");
    }
    return;
}

$title = 'Entregas';
$existing = $pdo->query('SELECT id FROM reports WHERE title = ' . $pdo->quote($title))->fetchColumn();
$data = [
    'title' => $title,
    'description' => 'Pendências de entrega por venda, cliente ou produto, e grupos/roteiros. Tipo de entrega no item (entregaprevista): programada, sem previsão, rede, retira pátio ou fornecedor.',
    'category' => 'Logística',
    'connection_id' => (int) ($connIds[0] ?? 0),
    'sql_query' => $sqlPorVenda,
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
$insTab->execute([$id, 'por-venda', 'Por venda', 'bi-receipt', $sqlPorVenda, 1]);
$insTab->execute([$id, 'por-cliente', 'Por cliente', 'bi-people', $sqlPorCliente, 2]);
$insTab->execute([$id, 'por-produto', 'Por produto', 'bi-box-seam', $sqlPorProduto, 3]);
$insTab->execute([$id, 'grupos', 'Grupos / roteiros', 'bi-truck', $sqlGrupos, 4]);

if ($id > 0) {
    db()->prepare('UPDATE reports SET package_key = ? WHERE id = ? AND (package_key = \'\' OR package_key IS NULL)')->execute(['mycommerce:entregas', $id]);
    db()->prepare('UPDATE reports SET package_key = ? WHERE id = ?')->execute(['mycommerce:entregas', $id]);
}
echo "relatório id={$id}\n";

$report = $pdo->query("SELECT * FROM reports WHERE id = {$id}")->fetch();
$tabs = [
    'por-venda' => [$sqlPorVenda, 'Data da venda'],
    'por-cliente' => [$sqlPorCliente, 'Data da venda'],
    'por-produto' => [$sqlPorProduto, 'Data da venda'],
    'grupos' => [$sqlGrupos, 'Data lançamento do grupo'],
];
foreach ($tabs as $slug => [$tabSql, $periodo]) {
    $request = report_request($report, [
        'tab' => $slug,
        'c' => [
            'periodo' => $periodo,
            'tipo_entrega' => 'Todos',
            'status_grupo' => 'Todos',
        ],
        'p' => ['data_inicio' => '2026-11-01', 'data_fim' => '2026-12-08'],
        'b' => [(int) ($connIds[0] ?? 1)],
    ], $tabSql);
    $result = run_report($request['sql'], $request, 2000);
    echo "=== {$slug} === ", count($result['rows']), " linhas · {$result['time_ms']} ms\n";
    foreach ($result['sources'] as $s) {
        echo "  {$s['name']}: {$s['rows']}", $s['error'] ? " ERRO {$s['error']}" : '', "\n";
    }
    if (!empty($result['error'])) {
        echo "  ERRO: {$result['error']}\n";
    }
    echo '  cols: ', implode(', ', array_slice($result['columns'] ?? [], 0, 14)), " ...\n";
}
