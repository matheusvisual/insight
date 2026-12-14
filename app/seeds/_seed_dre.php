<?php
$__insightRoot = is_file(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php')
    ? dirname(__DIR__)
    : dirname(__DIR__, 2);
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) {
    require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';
}
require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'report_packages.php';

/**
 * DRE – Análise de Resultado
 * Receitas, custos, despesas operacionais e resultado com AV%.
 */
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) { require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php'; }

$dateFields = encode_date_fields([
    'Finalização' => 'IFNULL(vendas.DataFinalizacao, vendas.Data)',
    'Lançamento' => 'vendas.Data',
]);

$situacao = "{{situacao|Finalizadas=IN ('F')|Abertas e finalizadas=IN ('O','F')|Todas (exceto excluídas)=NOT IN ('X')}}";
$tipo = "{{tipo_doc|Vendas/OS sem devolução=NOT IN ('DV')|Com devoluções=IS NOT NULL|Somente VP/VD/PD=IN ('VP','VD','PD')}}";

$metrics = <<<SQL
SELECT
    COALESCE((
        SELECT SUM(vp.ValorTotal)
        FROM vendas
        INNER JOIN vendasprodutos vp
            ON vp.CodigoVenda = vendas.Codigo
           AND COALESCE(vp.Cancelada, 0) = 0
           AND vp.SequenciaDevolucao IS NULL
        WHERE vendas.Cancelada IS NULL
          AND vendas.Status {$situacao}
          AND vendas.Tipo {$tipo}
          AND vendas.Empresa IN ({{empresas}})
          AND {{periodo}}
    ), 0) AS VendasMercadorias,
    COALESCE((
        SELECT SUM(COALESCE(vendas.ValorFrete, 0))
        FROM vendas
        WHERE vendas.Cancelada IS NULL
          AND vendas.Status {$situacao}
          AND vendas.Tipo {$tipo}
          AND vendas.Empresa IN ({{empresas}})
          AND {{periodo}}
    ), 0) AS FreteVendas,
    COALESCE((
        SELECT SUM(COALESCE(vs.ValorTotal, 0))
        FROM vendas
        INNER JOIN vendasservicos vs
            ON vs.CodigoVenda = vendas.Codigo
           AND COALESCE(vs.Cancelada, 0) = 0
        WHERE vendas.Cancelada IS NULL
          AND vendas.Status {$situacao}
          AND vendas.Tipo {$tipo}
          AND vendas.Empresa IN ({{empresas}})
          AND {{periodo}}
    ), 0) AS ServicosPrestados,
    0 AS JurosVendas,
    COALESCE((
        SELECT SUM(vp.Quantidade * COALESCE(vp.ValorCustoGerencial, vp.ValorCusto, 0))
        FROM vendas
        INNER JOIN vendasprodutos vp
            ON vp.CodigoVenda = vendas.Codigo
           AND COALESCE(vp.Cancelada, 0) = 0
           AND vp.SequenciaDevolucao IS NULL
        WHERE vendas.Cancelada IS NULL
          AND vendas.Status {$situacao}
          AND vendas.Tipo {$tipo}
          AND vendas.Empresa IN ({{empresas}})
          AND {{periodo}}
    ), 0) AS CMV,
    0 AS CMD,
    0 AS CMC,
    0 AS CMP,
    COALESCE((
        SELECT SUM(COALESCE(vp.ValorComissao, 0))
        FROM vendas
        INNER JOIN vendasprodutos vp
            ON vp.CodigoVenda = vendas.Codigo
           AND COALESCE(vp.Cancelada, 0) = 0
        WHERE vendas.Cancelada IS NULL
          AND vendas.Status {$situacao}
          AND vendas.Tipo {$tipo}
          AND vendas.Empresa IN ({{empresas}})
          AND {{periodo}}
    ), 0) AS ComissaoProdutos,
    COALESCE((
        SELECT SUM(COALESCE(vs.CustoTotal, 0))
        FROM vendas
        INNER JOIN vendasservicos vs
            ON vs.CodigoVenda = vendas.Codigo
           AND COALESCE(vs.Cancelada, 0) = 0
        WHERE vendas.Cancelada IS NULL
          AND vendas.Status {$situacao}
          AND vendas.Tipo {$tipo}
          AND vendas.Empresa IN ({{empresas}})
          AND {{periodo}}
    ), 0) AS CSP,
    COALESCE((
        SELECT SUM(COALESCE(cs.ValorComissao, 0))
        FROM vendas
        INNER JOIN vendasservicos vs
            ON vs.CodigoVenda = vendas.Codigo
           AND COALESCE(vs.Cancelada, 0) = 0
        LEFT JOIN comissoesservico cs
            ON cs.SequenciaServico = vs.Sequencia
           AND cs.ComissaoVendedor IS NULL
        WHERE vendas.Cancelada IS NULL
          AND vendas.Status {$situacao}
          AND vendas.Tipo {$tipo}
          AND vendas.Empresa IN ({{empresas}})
          AND {{periodo}}
    ), 0) AS ComissaoServicos,
    COALESCE((
        SELECT SUM(COALESCE(contasapagar.Valor, 0))
        FROM contasapagar
        LEFT JOIN plano_subcontas psc ON psc.ID = contasapagar.Historico
        LEFT JOIN plano_contas pc ON pc.ID = psc.IDConta
        WHERE contasapagar.Cancelada IS NULL
          AND contasapagar.Empresa IN ({{empresas}})
          AND contasapagar.Vencimento >= :data_inicio
          AND contasapagar.Vencimento < DATE_ADD(:data_fim, INTERVAL 1 DAY)
          AND UPPER(TRIM(IFNULL(pc.Descricao, ''))) NOT IN ('FORNECEDORES', 'COMERCIAL', '')
    ), 0) AS TotalDespesas
SQL;

$sql = <<<SQL
SELECT
    map.Ordem,
    CAST(map.Descricao AS CHAR CHARACTER SET utf8mb4) AS Descricao,
    CAST(map.Natureza AS CHAR CHARACTER SET utf8mb4) AS Natureza,
    CASE map.Campo
        WHEN 'VendasMercadorias' THEN m.VendasMercadorias
        WHEN 'FreteVendas' THEN m.FreteVendas
        WHEN 'ServicosPrestados' THEN m.ServicosPrestados
        WHEN 'JurosVendas' THEN m.JurosVendas
        WHEN 'TotalVendas' THEN (m.VendasMercadorias + m.FreteVendas + m.ServicosPrestados + m.JurosVendas)
        WHEN 'CMV' THEN m.CMV
        WHEN 'CMD' THEN m.CMD
        WHEN 'CMC' THEN m.CMC
        WHEN 'CMP' THEN m.CMP
        WHEN 'ComissaoProdutos' THEN m.ComissaoProdutos
        WHEN 'CSP' THEN m.CSP
        WHEN 'ComissaoServicos' THEN m.ComissaoServicos
        WHEN 'LucroBruto' THEN (
            (m.VendasMercadorias + m.FreteVendas + m.ServicosPrestados + m.JurosVendas)
            - m.CMV - m.CMD - m.CMC - m.CMP - m.ComissaoProdutos - m.CSP - m.ComissaoServicos
        )
        WHEN 'TotalDespesas' THEN m.TotalDespesas
        WHEN 'ResultadoLiquido' THEN (
            (m.VendasMercadorias + m.FreteVendas + m.ServicosPrestados + m.JurosVendas)
            - m.CMV - m.CMD - m.CMC - m.CMP - m.ComissaoProdutos - m.CSP - m.ComissaoServicos
            - m.TotalDespesas
        )
        ELSE 0
    END AS Valor,
    1 AS ExibeDRE
FROM (
    {$metrics}
) AS m
CROSS JOIN (
    SELECT 10 AS Ordem, '(+) Vendas de Mercadorias' AS Descricao, 'receita' AS Natureza, 'VendasMercadorias' AS Campo
    UNION ALL SELECT 20, '(+) Frete Cobrado em Vendas', 'receita', 'FreteVendas'
    UNION ALL SELECT 30, '(+) Serviços Prestados', 'receita', 'ServicosPrestados'
    UNION ALL SELECT 40, '(+) Juros das Vendas', 'receita', 'JurosVendas'
    UNION ALL SELECT 50, '(=) Total de Vendas', 'total', 'TotalVendas'
    UNION ALL SELECT 60, '(-) CMV (Custo Mercadorias Vendidas)', 'custo', 'CMV'
    UNION ALL SELECT 70, '(-) CMD (Custo Mercadorias Doadas)', 'custo', 'CMD'
    UNION ALL SELECT 80, '(-) CMC (Custo Mercadorias Consumidas)', 'custo', 'CMC'
    UNION ALL SELECT 90, '(-) CMP (Custo Mercadorias Perdidas)', 'custo', 'CMP'
    UNION ALL SELECT 100, '(-) Comissão sobre Produtos', 'custo', 'ComissaoProdutos'
    UNION ALL SELECT 110, '(-) CSP (Custo Serviços Prestados)', 'custo', 'CSP'
    UNION ALL SELECT 120, '(-) Comissão sobre Serviços', 'custo', 'ComissaoServicos'
    UNION ALL SELECT 200, '(=) Lucro Bruto', 'resultado', 'LucroBruto'
    UNION ALL SELECT 300, '(-) Total de Despesas', 'despesa', 'TotalDespesas'
    UNION ALL SELECT 900, '(=) Resultado Líquido', 'resultado', 'ResultadoLiquido'
) AS map

UNION ALL

SELECT
    (310 + COALESCE(pc.ID, 0)) AS Ordem,
    CAST(CONCAT('(-) ', UPPER(TRIM(IFNULL(pc.Descricao, '(sem plano)')))) AS CHAR CHARACTER SET utf8mb4) AS Descricao,
    CAST('despesa_detalhe' AS CHAR CHARACTER SET utf8mb4) AS Natureza,
    SUM(COALESCE(contasapagar.Valor, 0)) AS Valor,
    1 AS ExibeDRE
FROM contasapagar
LEFT JOIN plano_subcontas psc ON psc.ID = contasapagar.Historico
LEFT JOIN plano_contas pc ON pc.ID = psc.IDConta
WHERE contasapagar.Cancelada IS NULL
  AND contasapagar.Empresa IN ({{empresas}})
  AND contasapagar.Vencimento >= :data_inicio
  AND contasapagar.Vencimento < DATE_ADD(:data_fim, INTERVAL 1 DAY)
  AND UPPER(TRIM(IFNULL(pc.Descricao, ''))) NOT IN ('FORNECEDORES', 'COMERCIAL', '')
GROUP BY pc.ID, UPPER(TRIM(IFNULL(pc.Descricao, '(sem plano)')))
HAVING SUM(COALESCE(contasapagar.Valor, 0)) <> 0

ORDER BY Ordem, Descricao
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

$title = 'DRE – Análise de Resultado';
$existing = $pdo->query('SELECT id FROM reports WHERE title = ' . $pdo->quote($title))->fetchColumn();
$data = [
    'title' => $title,
    'description' => 'DRE com vendas, CMV, comissões, serviços, despesas por plano de contas, lucro bruto/líquido e análise vertical (AV%).',
    'category' => 'Financeiro',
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
    db()->prepare('UPDATE reports SET package_key = ? WHERE id = ? AND (package_key = \'\' OR package_key IS NULL)')->execute(['mycommerce:dre', $id]);
    db()->prepare('UPDATE reports SET package_key = ? WHERE id = ?')->execute(['mycommerce:dre', $id]);
}
echo "relatório id={$id}\n";
$report = $pdo->query("SELECT * FROM reports WHERE id = {$id}")->fetch();
$req = report_request($report, [
    'c' => [
        'periodo' => 'Finalização',
        'situacao' => 'Finalizadas',
        'tipo_doc' => 'Vendas/OS sem devolução',
    ],
    'p' => ['data_inicio' => '2026-12-01', 'data_fim' => '2026-12-31'],
    'b' => [(int) ($connIds[0] ?? 1)],
]);
$res = run_report($req['sql'], $req, 500);
echo 'linhas: ', count($res['rows']), " · {$res['time_ms']} ms\n";
foreach ($res['sources'] as $s) {
    echo "  {$s['name']}: {$s['rows']}", $s['error'] ? " ERRO {$s['error']}" : '', "\n";
}
if (!empty($res['error'])) {
    echo "ERRO: {$res['error']}\n";
}
$c = array_flip($res['columns'] ?? []);
foreach ($res['rows'] as $r) {
    echo $r[$c['Ordem']], ' | ', $r[$c['Descricao']], ' | ', $r[$c['Valor']], "\n";
}
