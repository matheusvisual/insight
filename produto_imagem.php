<?php
require __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/mix_fiscal.php';
require_login();

$connectionId = (int) ($_GET['c'] ?? $_GET['connection_id'] ?? 0) ?: null;
$imagemId = (int) ($_GET['id'] ?? 0) ?: null;
$codigoProduto = (int) ($_GET['produto'] ?? $_GET['p'] ?? 0) ?: null;

$res = mix_fiscal_produto_imagem_blob($connectionId, $imagemId, $codigoProduto);
if (!$res['ok']) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo $res['error'] ?? 'Não encontrado';
    exit;
}

header('Content-Type: ' . ($res['mime'] ?? 'image/jpeg'));
header('Cache-Control: private, max-age=300');
header('Content-Length: ' . strlen($res['bytes']));
echo $res['bytes'];
