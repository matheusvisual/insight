<?php
require __DIR__ . '/app/bootstrap.php';
require_login();

$id = (int) ($_GET['id'] ?? 0);
$stmt = db()->prepare('SELECT * FROM reports WHERE id = ?');
$stmt->execute([$id]);
$report = $stmt->fetch();
if (!$report) {
    flash('error', 'Relatório não encontrado.');
    redirect('reports.php');
}

$parent = report_suite_parent($report);
$tabs = report_tabs((int) $parent['id']);
$tabSlug = (string) ($_GET['tab'] ?? '');
$tab = null;
if ($tabs) {
    $report = $parent;
    $id = (int) $parent['id'];
    if ($tabSlug === '' || !report_tab($id, $tabSlug)) {
        $tabSlug = $tabs[0]['slug'];
    }
    $tab = report_tab($id, $tabSlug);
}

set_time_limit(300);

try {
    $request = report_request($report, $_GET + ['tab' => $tabSlug], $tab['sql_query'] ?? null);
    $result = run_report($request['sql'], $request);
} catch (Throwable $e) {
    flash('error', 'Erro ao exportar: ' . $e->getMessage());
    redirect('report_view.php?' . http_build_query(['id' => $id] + $_GET));
}

$title = $report['title'] . ($tab ? '-' . $tab['title'] : '');
$slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $title) ?: 'relatorio')), '-');
$filename = ($slug ?: 'relatorio') . '-' . date('Ymd-His') . '.csv';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, $result['columns'], ';');
foreach ($result['rows'] as $row) {
    fputcsv($out, array_map(static fn ($v) => is_numeric($v) && str_contains((string) $v, '.') ? str_replace('.', ',', (string) $v) : $v, $row), ';');
}
fclose($out);
