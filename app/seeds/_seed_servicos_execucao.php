<?php
$__insightRoot = is_file(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php')
    ? dirname(__DIR__)
    : dirname(__DIR__, 2);
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) {
    require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';
}
require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'report_packages.php';

/**
 * Serviços em Execução – OS/vendas abertas com comissões de serviço
 */
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) { require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php'; }

$dateFields = encode_date_fields([
    'Data da OS' => 'vendas.Data',
    'Prazo de entrega' => 'vendas.PrazoEntrega',
]);

$situacao = "{{situacao|Em execução / abertas=IN ('O','A')|Finalizadas=IN ('F')|Em edição=IN ('E')|Abertas e finalizadas=IN ('O','A','F')|Todas (exceto excluídas)=NOT IN ('X')}}";

$sql = <<<SQL
SELECT DISTINCT
    vendas.Codigo AS CodigoVenda,
    vendas.Empresa,
    vendasservicos.Sequencia AS SequenciaServicoVenda,
    comissoesservico.SequenciaServico,
    comissoesservico.CodigoServico,
    CAST(IFNULL(comissoesservico.Descricao, '') AS CHAR CHARACTER SET utf8mb4) AS DescricaoServico,
    CAST(IFNULL(vendasservicos.DescExpandida, '') AS CHAR CHARACTER SET utf8mb4) AS DescExpandida,
    COALESCE(comissoesservico.Quantidade, 0) AS Quantidade,
    COALESCE(comissoesservico.NFunc_Serv, 0) AS NFuncServ,
    COALESCE(vendasservicos.ValorTotal, 0) AS ValorTotalServico,
    COALESCE(comissoesservico.ValorTotal, 0) AS ValorTotalComissaoBase,
    CASE
        WHEN COALESCE(comissoesservico.Quantidade, 0) <> 0
        THEN comissoesservico.ValorTotal / comissoesservico.Quantidade
        ELSE 0
    END AS ValorUnitario,
    COALESCE(vendasservicos.CustoTotal, 0) AS CustoTotal,
    COALESCE(vendasservicos.Acrescimo, 0) AS Acrescimo,
    COALESCE(vendasservicos.Desconto, 0) AS Desconto,
    COALESCE(comissoesservico.ValorComissao, 0) AS ValorComissao,
    comissoesservico.CodigoFuncionario,
    CAST(IFNULL(comissoesservico.NomeFuncionario, '') AS CHAR CHARACTER SET utf8mb4) AS NomeFuncionario,
    CAST(IFNULL(func.Tipo, '') AS CHAR CHARACTER SET utf8mb4) AS TipoFuncionario,
    vendas.Data,
    vendas.PrazoEntrega,
    vendas.CodigoCliente,
    CAST(IFNULL(vendas.RazaoCliente, '') AS CHAR CHARACTER SET utf8mb4) AS RazaoCliente,
    CAST(IFNULL(cli.Endereco, '') AS CHAR CHARACTER SET utf8mb4) AS CliEndereco,
    CAST(IFNULL(cli.Numero, '') AS CHAR CHARACTER SET utf8mb4) AS CliNumero,
    CAST(IFNULL(cli.Bairro, '') AS CHAR CHARACTER SET utf8mb4) AS CliBairro,
    CAST(IFNULL(cli.Cep, '') AS CHAR CHARACTER SET utf8mb4) AS CliCep,
    CAST(IFNULL(cli.Cidade, '') AS CHAR CHARACTER SET utf8mb4) AS CliCidade,
    CAST(IFNULL(cli.UF, '') AS CHAR CHARACTER SET utf8mb4) AS CliUF,
    CAST(IFNULL(cli.Telefone1, '') AS CHAR CHARACTER SET utf8mb4) AS Telefone1,
    CAST(IFNULL(cli.Telefone2, '') AS CHAR CHARACTER SET utf8mb4) AS Telefone2,
    CAST(IFNULL(cli.Rota, '') AS CHAR CHARACTER SET utf8mb4) AS Rota,
    CAST(IFNULL(cli.NomeRota, '') AS CHAR CHARACTER SET utf8mb4) AS NomeRota,
    COALESCE(vendas.TotalPedido, 0) AS TotalPedido,
    COALESCE(vendas.ValorFinalPagamentos, 0) AS ValorFinalPagamentos,
    CAST(IFNULL(vendas.Tabela, '') AS CHAR CHARACTER SET utf8mb4) AS Tabela,
    CAST(IFNULL(vendas.FormaParcelamento, '') AS CHAR CHARACTER SET utf8mb4) AS FormaParcelamento,
    vendas.CodigoVendedor,
    CAST(IFNULL(vendas.Vendedor, '') AS CHAR CHARACTER SET utf8mb4) AS Vendedor,
    CAST(IFNULL(vendas.Modelo, '') AS CHAR CHARACTER SET utf8mb4) AS Modelo,
    CAST(IFNULL(vendas.NSerial, '') AS CHAR CHARACTER SET utf8mb4) AS NSerial,
    CAST(IFNULL(vendas.Marca, '') AS CHAR CHARACTER SET utf8mb4) AS Marca,
    CAST(IFNULL(vendas.Cor, '') AS CHAR CHARACTER SET utf8mb4) AS Cor,
    COALESCE(vendas.Peso, 0) AS Peso,
    COALESCE(vendas.KM, 0) AS Km,
    CAST(IFNULL(vendas.StatusOS, '') AS CHAR CHARACTER SET utf8mb4) AS StatusOS,
    CAST(IFNULL(vendas.NomeMotorista, '') AS CHAR CHARACTER SET utf8mb4) AS NomeMotorista,
    CAST(IFNULL(vendas.ServicosExecutar, '') AS CHAR CHARACTER SET utf8mb4) AS ServicosExecutar,
    CAST(IFNULL(vendas.Objeto, '') AS CHAR CHARACTER SET utf8mb4) AS Objeto,
    vendas.CodCategoria,
    CAST(IFNULL(cat.Nome, '') AS CHAR CHARACTER SET utf8mb4) AS NomeCategoria,
    ca.Agendado,
    CAST(IFNULL(emp.RazaoSocial, '') AS CHAR CHARACTER SET utf8mb4) AS RazaoEmpresa,
    CAST(IFNULL(emp.NomeFantasia, '') AS CHAR CHARACTER SET utf8mb4) AS FantasiaEmpresa,
    1 AS ExibeServicosExecucao
FROM comissoesservico
INNER JOIN vendasservicos
    ON vendasservicos.Sequencia = comissoesservico.SequenciaServico
INNER JOIN vendas
    ON vendas.Codigo = vendasservicos.CodigoVenda
LEFT JOIN clientes AS func
    ON comissoesservico.CodigoFuncionario = func.Codigo
LEFT JOIN clientes AS cli
    ON vendas.CodigoCliente = cli.Codigo
LEFT JOIN crm_atendimento ca
    ON vendas.Codigo = ca.CodigoVenda
LEFT JOIN categoriasos cat
    ON cat.ID = vendas.CodCategoria
LEFT JOIN empresas emp
    ON emp.Codigo = vendas.Empresa
WHERE vendas.Status {$situacao}
  AND vendas.Empresa IN ({{empresas}})
  AND {{periodo}}
  AND {{status_os}}
  AND comissoesservico.ComissaoVendedor IS NULL
  AND COALESCE(vendasservicos.Cancelada, 0) = 0
ORDER BY vendas.Data, vendas.Codigo, comissoesservico.SequenciaServico, comissoesservico.Sequencia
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

$title = 'Serviços em Execução';
$existing = $pdo->query('SELECT id FROM reports WHERE title = ' . $pdo->quote($title))->fetchColumn();
$data = [
    'title' => $title,
    'description' => 'Serviços em OS/vendas abertas com funcionário, comissão, cliente, status OS, categoria e agendamento.',
    'category' => 'Ordens de Serviço',
    'connection_id' => (int) ($connIds[1] ?? $connIds[0] ?? 0),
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
    db()->prepare('UPDATE reports SET package_key = ? WHERE id = ? AND (package_key = \'\' OR package_key IS NULL)')->execute(['mycommerce:servicos_execucao', $id]);
    db()->prepare('UPDATE reports SET package_key = ? WHERE id = ?')->execute(['mycommerce:servicos_execucao', $id]);
}
echo "relatório id={$id}\n";
$report = $pdo->query("SELECT * FROM reports WHERE id = {$id}")->fetch();
// testa no banco que tem OS
$loja = null;
foreach ($connIds as $cid) {
    $conn = find_connection((int) $cid);
    if ($conn && stripos($conn['name'], 'Loja') !== false) {
        $loja = (int) $cid;
        break;
    }
}
$req = report_request($report, [
    'c' => [
        'periodo' => 'Data da OS',
        'situacao' => 'Em execução / abertas',
    ],
    'p' => ['data_inicio' => '2026-01-01', 'data_fim' => '2026-12-31'],
    'b' => [$loja ?: (int) ($connIds[1] ?? $connIds[0] ?? 1)],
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
    echo 'exemplo: OS=', $r0[$c['CodigoVenda']],
        ' serv=', $r0[$c['CodigoServico']],
        ' func=', $r0[$c['NomeFuncionario']],
        ' tot=', $r0[$c['ValorTotalServico']],
        "\n";
}
