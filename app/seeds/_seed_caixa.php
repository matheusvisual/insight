<?php
$__insightRoot = is_file(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php')
    ? dirname(__DIR__)
    : dirname(__DIR__, 2);
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) {
    require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';
}
require_once $__insightRoot . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'report_packages.php';

/**
 * Relatório de Caixa – fechamento, conferência (cego × sistema),
 * movimentos e formas de recebimento/pagamento.
 */
if (empty($GLOBALS['SEED_SKIP_BOOTSTRAP']) && !defined('BASE_PATH') && !defined('INSIGHT_BOOTSTRAP_LOADED')) { require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php'; }

$dateFields = encode_date_fields([
    'Data de abertura' => 'ca.Data',
    'Data de fechamento' => 'IFNULL(ca.DataFechamento, ca.Data)',
]);

$statusCaixa = "{{status_caixa|Todos=1=1|Fechados=ca.DataFechamento IS NOT NULL|Abertos=ca.DataFechamento IS NULL}}";

/* ---------- Fechamento + Conferência + Formas da abertura ---------- */
$sqlFechamento = <<<SQL
SELECT
    CAST('ABERTURA' AS CHAR CHARACTER SET utf8mb4) AS TipoLinha,
    ca.Sequencia AS Abertura,
    ca.CodigoCaixa,
    CAST(IFNULL(ca.Caixa, '') AS CHAR CHARACTER SET utf8mb4) AS Caixa,
    CAST(IFNULL(ca.Usuario, '') AS CHAR CHARACTER SET utf8mb4) AS Usuario,
    ca.Empresa,
    ca.Data AS DataAbertura,
    ca.Hora AS HoraAbertura,
    ca.DataFechamento,
    ca.HoraFechamento,
    CAST(IFNULL(ca.Status, '') AS CHAR CHARACTER SET utf8mb4) AS Status,
    COALESCE(ca.SaldoInicial, 0) AS SaldoInicial,
    COALESCE(ca.SaldoFinal, 0) AS SaldoFinal,
    COALESCE(ca.VenAvista, 0) AS VenAvista,
    COALESCE(ca.VenAPrazo, 0) AS VenAPrazo,
    COALESCE(ca.RecAvista, 0) AS RecAvista,
    COALESCE(ca.RecAPrazo, 0) AS RecAPrazo,
    COALESCE(ca.Transferencias, 0) AS Transferencias,
    COALESCE(ca.TicketMedio, 0) AS TicketMedio,
    COALESCE(ca.Estornos, 0) AS Estornos,
    COALESCE(ca.EstornosCXAtual, 0) AS EstornosCXAtual,
    COALESCE(ca.EstornosCXAnt, 0) AS EstornosCXAnt,
    COALESCE(ca.Sangria, 0) AS Sangria,
    COALESCE(ca.Reforco, 0) AS Reforco,
    COALESCE(ca.SangriaCaixaCego, 0) AS SangriaCaixaCego,
    COALESCE(ca.ReforcoCaixaCego, 0) AS ReforcoCaixaCego,
    COALESCE(ca.TransferenciaCaixaCego, 0) AS TransferenciaCaixaCego,
    COALESCE(ca.TransferenciasContaCartao, 0) AS TransferenciasContaCartao,
    COALESCE(ca.TransferenciasSangriaPDV, 0) AS TransferenciasSangriaPDV,
    COALESCE(ca.TransferenciasContaCorrente, 0) AS TransferenciasContaCorrente,
    COALESCE(ca.TransferenciasContaCorrenteCaixa, 0) AS TransferenciasContaCorrenteCaixa,
    COALESCE(ca.VenDesconto, 0) AS VenDesconto,
    COALESCE(ca.TotalDevolucaoAvista, 0) AS TotalDevolucaoAvista,
    COALESCE(ca.TotalDevolucaoAprazo, 0) AS TotalDevolucaoAprazo,
    CAST(IFNULL(ca.ObservacaoFechamento, '') AS CHAR CHARACTER SET utf8mb4) AS ObservacaoFechamento,
    CAST(NULL AS CHAR CHARACTER SET utf8mb4) AS ItemConferencia,
    NULL AS OrdemItem,
    NULL AS LancadoUsuario,
    NULL AS LancadoSistema,
    NULL AS Diferenca,
    CAST(NULL AS CHAR CHARACTER SET utf8mb4) AS Forma,
    NULL AS ValorForma,
    1 AS ExibeCaixaFechamento
FROM caixaaberturas ca
WHERE ca.Empresa IN ({{empresas}})
  AND {{periodo}}
  AND {$statusCaixa}

UNION ALL

SELECT
    CAST('CONFERENCIA' AS CHAR CHARACTER SET utf8mb4) AS TipoLinha,
    ca.Sequencia AS Abertura,
    ca.CodigoCaixa,
    CAST(IFNULL(ca.Caixa, '') AS CHAR CHARACTER SET utf8mb4) AS Caixa,
    CAST(IFNULL(ca.Usuario, '') AS CHAR CHARACTER SET utf8mb4) AS Usuario,
    ca.Empresa,
    ca.Data AS DataAbertura,
    ca.Hora AS HoraAbertura,
    ca.DataFechamento,
    ca.HoraFechamento,
    CAST(IFNULL(ca.Status, '') AS CHAR CHARACTER SET utf8mb4) AS Status,
    COALESCE(ca.SaldoInicial, 0) AS SaldoInicial,
    COALESCE(ca.SaldoFinal, 0) AS SaldoFinal,
    NULL AS VenAvista,
    NULL AS VenAPrazo,
    NULL AS RecAvista,
    NULL AS RecAPrazo,
    NULL AS Transferencias,
    NULL AS TicketMedio,
    NULL AS Estornos,
    NULL AS EstornosCXAtual,
    NULL AS EstornosCXAnt,
    NULL AS Sangria,
    NULL AS Reforco,
    NULL AS SangriaCaixaCego,
    NULL AS ReforcoCaixaCego,
    NULL AS TransferenciaCaixaCego,
    NULL AS TransferenciasContaCartao,
    NULL AS TransferenciasSangriaPDV,
    NULL AS TransferenciasContaCorrente,
    NULL AS TransferenciasContaCorrenteCaixa,
    NULL AS VenDesconto,
    NULL AS TotalDevolucaoAvista,
    NULL AS TotalDevolucaoAprazo,
    CAST(NULL AS CHAR CHARACTER SET utf8mb4) AS ObservacaoFechamento,
    CAST(conf.Item AS CHAR CHARACTER SET utf8mb4) AS ItemConferencia,
    conf.Ordem AS OrdemItem,
    conf.Usuario AS LancadoUsuario,
    conf.Sistema AS LancadoSistema,
    (conf.Usuario - conf.Sistema) AS Diferenca,
    CAST(NULL AS CHAR CHARACTER SET utf8mb4) AS Forma,
    NULL AS ValorForma,
    1 AS ExibeCaixaFechamento
FROM caixaaberturas ca
INNER JOIN (
    SELECT
        ca2.Sequencia AS Abertura,
        1 AS Ordem,
        'SANGRIA' AS Item,
        COALESCE(ca2.SangriaCaixaCego, 0) AS Usuario,
        COALESCE(ca2.Sangria, 0) AS Sistema
    FROM caixaaberturas ca2
    UNION ALL
    SELECT
        ca2.Sequencia,
        2,
        'REFORÇO',
        COALESCE(ca2.ReforcoCaixaCego, 0),
        COALESCE(ca2.Reforco, 0)
    FROM caixaaberturas ca2
    UNION ALL
    SELECT
        ca2.Sequencia,
        3,
        'TRANSFERÊNCIA C.C.',
        COALESCE(ca2.TransferenciaCaixaCego, 0),
        COALESCE(ca2.TransferenciasContaCorrente, 0)
    FROM caixaaberturas ca2
) AS conf ON conf.Abertura = ca.Sequencia
WHERE ca.Empresa IN ({{empresas}})
  AND {{periodo}}
  AND {$statusCaixa}

UNION ALL

SELECT
    CAST('FORMA' AS CHAR CHARACTER SET utf8mb4) AS TipoLinha,
    ca.Sequencia AS Abertura,
    ca.CodigoCaixa,
    CAST(IFNULL(ca.Caixa, '') AS CHAR CHARACTER SET utf8mb4) AS Caixa,
    CAST(IFNULL(ca.Usuario, '') AS CHAR CHARACTER SET utf8mb4) AS Usuario,
    ca.Empresa,
    ca.Data AS DataAbertura,
    ca.Hora AS HoraAbertura,
    ca.DataFechamento,
    ca.HoraFechamento,
    CAST(IFNULL(ca.Status, '') AS CHAR CHARACTER SET utf8mb4) AS Status,
    COALESCE(ca.SaldoInicial, 0) AS SaldoInicial,
    COALESCE(ca.SaldoFinal, 0) AS SaldoFinal,
    NULL AS VenAvista,
    NULL AS VenAPrazo,
    NULL AS RecAvista,
    NULL AS RecAPrazo,
    NULL AS Transferencias,
    NULL AS TicketMedio,
    NULL AS Estornos,
    NULL AS EstornosCXAtual,
    NULL AS EstornosCXAnt,
    NULL AS Sangria,
    NULL AS Reforco,
    NULL AS SangriaCaixaCego,
    NULL AS ReforcoCaixaCego,
    NULL AS TransferenciaCaixaCego,
    NULL AS TransferenciasContaCartao,
    NULL AS TransferenciasSangriaPDV,
    NULL AS TransferenciasContaCorrente,
    NULL AS TransferenciasContaCorrenteCaixa,
    NULL AS VenDesconto,
    NULL AS TotalDevolucaoAvista,
    NULL AS TotalDevolucaoAprazo,
    CAST(NULL AS CHAR CHARACTER SET utf8mb4) AS ObservacaoFechamento,
    CAST(NULL AS CHAR CHARACTER SET utf8mb4) AS ItemConferencia,
    NULL AS OrdemItem,
    NULL AS LancadoUsuario,
    NULL AS LancadoSistema,
    NULL AS Diferenca,
    CAST(IFNULL(caf.Forma, '') AS CHAR CHARACTER SET utf8mb4) AS Forma,
    COALESCE(caf.ValorFinal, caf.Valor, 0) AS ValorForma,
    1 AS ExibeCaixaFechamento
FROM caixaaberturas ca
INNER JOIN caixaaberturasformas caf ON caf.CodigoAbertura = ca.Sequencia
WHERE ca.Empresa IN ({{empresas}})
  AND {{periodo}}
  AND {$statusCaixa}
  AND ABS(COALESCE(caf.ValorFinal, caf.Valor, 0)) >= 0.005
ORDER BY Abertura, TipoLinha, OrdemItem, Forma
SQL;

/* ---------- Movimentos (consulta detalhada) ---------- */
$sqlMovimentos = <<<SQL
SELECT
    c.Sequencia AS SeqMov,
    c.Data AS DataMov,
    c.Hora AS HoraMov,
    ca.Sequencia AS Abertura,
    ca.CodigoCaixa,
    CAST(IFNULL(ca.Caixa, '') AS CHAR CHARACTER SET utf8mb4) AS Caixa,
    CAST(IFNULL(ca.Usuario, '') AS CHAR CHARACTER SET utf8mb4) AS UsuarioCaixa,
    ca.Empresa,
    ca.Data AS DataAbertura,
    ca.DataFechamento,
    CAST(IFNULL(c.TipoMovimento, '') AS CHAR CHARACTER SET utf8mb4) AS TipoMovimento,
    CAST(
        CASE
            WHEN c.DataDocumento = c.Data AND NOT c.ContaRP IN ('T', 'P', 'D', 'S') THEN 'VE'
            WHEN c.ContaRP = 'T' AND c.RazaoSocial = 'TRANSFERÊNCIA ENTRE CAIXAS' THEN 'SC'
            ELSE c.ContaRP
        END AS CHAR CHARACTER SET utf8mb4
    ) AS ContaRP,
    c.CodigoCliente,
    CAST(IFNULL(c.RazaoSocial, '') AS CHAR CHARACTER SET utf8mb4) AS RazaoSocial,
    CAST(IFNULL(c.nDocumento, '') AS CHAR CHARACTER SET utf8mb4) AS NDocumento,
    c.NVenda,
    c.NPagamento,
    CAST(IFNULL(c.Descricao, '') AS CHAR CHARACTER SET utf8mb4) AS Descricao,
    c.Vencimento,
    COALESCE(c.ValorDocumento, 0) AS ValorDocumento,
    IF(c.TipoMovimento = 'Débito' AND c.ContaRP = 'D', c.ValorPago * -1, COALESCE(c.ValorPago, 0)) AS ValorPago,
    COALESCE(c.ValorJuros, 0) AS ValorJuros,
    COALESCE(c.Saldo, 0) AS Saldo,
    COALESCE(c.ValorPendente, 0) AS ValorPendente,
    c.CodModalidade,
    CAST(IFNULL(m.Descricao, '') AS CHAR CHARACTER SET utf8mb4) AS Modalidade,
    CAST(IFNULL(psc.Descricao, '') AS CHAR CHARACTER SET utf8mb4) AS Plano_Descricao,
    CAST(IFNULL(c.Observacao, '') AS CHAR CHARACTER SET utf8mb4) AS Observacao,
    CAST(IFNULL(c.Historico, '') AS CHAR CHARACTER SET utf8mb4) AS Historico,
    COALESCE(ca.SaldoInicial, 0) AS SaldoInicial,
    COALESCE(ca.SaldoFinal, 0) AS SaldoFinal,
    1 AS ExibeCaixaMovimentos
FROM caixamovimentos c
INNER JOIN caixaaberturas ca ON c.CodigoAbertura = ca.Sequencia
LEFT JOIN modalidadecb m ON m.Codigo = c.CodModalidade
LEFT JOIN plano_subcontas psc ON c.Historico = psc.id
WHERE ca.Empresa IN ({{empresas}})
  AND {{periodo}}
  AND {$statusCaixa}
ORDER BY ca.Sequencia, c.Sequencia
SQL;

/* ---------- Formas de recebimento / pagamento ---------- */
$sqlFormas = <<<SQL
SELECT
    c.Sequencia AS SeqMov,
    c.Data AS DataMov,
    c.Hora AS HoraMov,
    ca.Sequencia AS Abertura,
    ca.CodigoCaixa,
    CAST(IFNULL(ca.Caixa, '') AS CHAR CHARACTER SET utf8mb4) AS Caixa,
    CAST(IFNULL(ca.Usuario, '') AS CHAR CHARACTER SET utf8mb4) AS UsuarioCaixa,
    ca.Empresa,
    CAST(IFNULL(c.TipoMovimento, '') AS CHAR CHARACTER SET utf8mb4) AS TipoMovimento,
    CAST(
        CASE
            WHEN c.DataDocumento = c.Data AND NOT c.ContaRP IN ('T', 'P', 'D', 'S') THEN 'VE'
            WHEN c.ContaRP = 'T' AND c.RazaoSocial = 'TRANSFERÊNCIA ENTRE CAIXAS' THEN 'SC'
            ELSE c.ContaRP
        END AS CHAR CHARACTER SET utf8mb4
    ) AS ContaRP,
    c.CodigoCliente,
    CAST(IFNULL(c.RazaoSocial, '') AS CHAR CHARACTER SET utf8mb4) AS RazaoSocial,
    c.NVenda,
    CAST(IFNULL(c.nDocumento, '') AS CHAR CHARACTER SET utf8mb4) AS NDocumento,
    COALESCE(c.ValorDocumento, 0) AS ValorDocumento,
    COALESCE(c.ValorPago, 0) AS ValorPago,
    cmf.CodigoForma,
    CAST(IFNULL(cmf.Forma, '') AS CHAR CHARACTER SET utf8mb4) AS Forma,
    CAST(IFNULL(cmf.Tipo, '') AS CHAR CHARACTER SET utf8mb4) AS TipoForma,
    COALESCE(cmf.Valor, 0) AS ValorForma,
    CAST(IFNULL(cmf.Mov, '') AS CHAR CHARACTER SET utf8mb4) AS MovForma,
    1 AS ExibeCaixaFormas
FROM caixamovimentos c
INNER JOIN caixaaberturas ca ON c.CodigoAbertura = ca.Sequencia
INNER JOIN caixamovimentosformas cmf
    ON cmf.CodigoAbertura = c.CodigoAbertura
   AND CAST(cmf.CodigoMovimento AS UNSIGNED) = c.Sequencia
WHERE ca.Empresa IN ({{empresas}})
  AND {{periodo}}
  AND {$statusCaixa}
ORDER BY ca.Sequencia, c.Sequencia, cmf.Forma
SQL;

foreach ([
    'fechamento' => $sqlFechamento,
    'movimentos' => $sqlMovimentos,
    'formas' => $sqlFormas,
] as $label => $candidate) {
    $clean = sql_clean($candidate);
    if ($err = sql_validate($clean)) {
        fwrite(STDERR, "validação {$label}: {$err}\n");
        if (!empty($GLOBALS['SEED_CONNECTION_ID'])) { return; }
        exit(1);
    }
}

$sqlFechamento = sql_clean($sqlFechamento);
$sqlMovimentos = sql_clean($sqlMovimentos);
$sqlFormas = sql_clean($sqlFormas);

$pdo = db();
$userId = (int) $pdo->query("SELECT id FROM users WHERE email = 'teste@teste.com'")->fetchColumn();
$connIds = seed_target_connection_ids();
if (!$connIds) {
    if (!seed_quiet()) {
        fwrite(STDERR, "nenhuma conexão\n");
    }
    return;
}

$title = 'Relatório de Caixa';
$existing = $pdo->query('SELECT id FROM reports WHERE title = ' . $pdo->quote($title))->fetchColumn();
$data = [
    'title' => $title,
    'description' => 'Fechamento de caixa com conferência (cego × sistema), movimentos e formas de recebimento/pagamento.',
    'category' => 'Financeiro',
    'connection_id' => (int) ($connIds[0] ?? 0),
    'sql_query' => $sqlFechamento,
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
$insTab->execute([$id, 'fechamento', 'Fechamento', 'bi-safe2', $sqlFechamento, 1]);
$insTab->execute([$id, 'movimentos', 'Movimentos', 'bi-arrow-left-right', $sqlMovimentos, 2]);
$insTab->execute([$id, 'formas', 'Formas', 'bi-credit-card', $sqlFormas, 3]);

if ($id > 0) {
    db()->prepare('UPDATE reports SET package_key = ? WHERE id = ? AND (package_key = \'\' OR package_key IS NULL)')->execute(['mycommerce:caixa', $id]);
    db()->prepare('UPDATE reports SET package_key = ? WHERE id = ?')->execute(['mycommerce:caixa', $id]);
}
echo "relatório id={$id}\n";

$report = $pdo->query("SELECT * FROM reports WHERE id = {$id}")->fetch();
foreach ([
    'fechamento' => $sqlFechamento,
    'movimentos' => $sqlMovimentos,
    'formas' => $sqlFormas,
] as $slug => $tabSql) {
    $request = report_request($report, [
        'tab' => $slug,
        'c' => [
            'periodo' => $slug === 'movimentos' || $slug === 'formas' ? 'Data de abertura' : 'Data de abertura',
            'status_caixa' => 'Todos',
        ],
        'p' => ['data_inicio' => '2026-12-05', 'data_fim' => '2026-12-05'],
        'b' => [(int) ($connIds[0] ?? 1)],
    ], $tabSql);
    $result = run_report($request['sql'], $request, 5000);
    echo "=== {$slug} === ", count($result['rows']), " linhas · {$result['time_ms']} ms\n";
    foreach ($result['sources'] as $s) {
        echo "  {$s['name']}: {$s['rows']}", $s['error'] ? " ERRO {$s['error']}" : '', "\n";
    }
    echo '  cols: ', implode(', ', array_slice($result['columns'], 0, 14)), " ...\n";
    if ($result['rows']) {
        echo '  sample: ';
        $sample = [];
        foreach (array_slice($result['columns'], 0, 8) as $i => $col) {
            $sample[] = $col . '=' . json_encode($result['rows'][0][$i] ?? null);
        }
        echo implode(' | ', $sample), "\n";
    }
}
