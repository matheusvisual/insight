<?php
/**
 * Consulta de produto em todas as bases MyCommerce.
 */

function consulta_produto_connections(?array $ids = null): array
{
    $all = db()->query('SELECT id, name, database_name, host, port, username, password_enc, charset FROM connections ORDER BY name COLLATE NOCASE')->fetchAll(PDO::FETCH_ASSOC);
    if ($ids === null || $ids === []) {
        return $all;
    }
    $want = array_flip(array_map('intval', $ids));
    return array_values(array_filter($all, static fn ($c) => isset($want[(int) $c['id']])));
}

function consulta_produto_search(string $busca, ?array $connectionIds = null, int $limitPerDb = 40): array
{
    $busca = trim($busca);
    if ($busca === '') {
        return ['ok' => false, 'error' => 'Informe código, barras, referência ou descrição.'];
    }
    if (mb_strlen($busca) > 120) {
        $busca = mb_substr($busca, 0, 120);
    }

    $limitPerDb = max(5, min(80, $limitPerDb));
    $connections = consulta_produto_connections($connectionIds);
    if (!$connections) {
        return ['ok' => false, 'error' => 'Nenhuma conexão disponível.'];
    }

    $digits = preg_replace('/\D+/', '', $busca) ?? '';
    $isBarcode = (bool) preg_match('/^\d{8,14}$/', $digits);
    $isCodigo = (bool) preg_match('/^\d{1,7}$/', trim($busca));
    $like = '%' . $busca . '%';

    $rows = [];
    $sources = [];
    $t0 = microtime(true);

    foreach ($connections as $conn) {
        $cid = (int) $conn['id'];
        $src = [
            'connection_id' => $cid,
            'name' => (string) $conn['name'],
            'database' => (string) $conn['database_name'],
            'rows' => 0,
            'error' => null,
            'time_ms' => 0,
        ];
        $s0 = microtime(true);
        try {
            $pdo = mysql_pdo($conn);
            $where = 'IFNULL(p.Status, \'\') <> \'X\'';
            $params = [];

            if ($isBarcode) {
                $where .= ' AND (
                    p.CodigoBarras = ?
                    OR EXISTS (
                        SELECT 1 FROM produtosbarcode pb
                        WHERE pb.CodigoProduto = p.Codigo
                          AND IFNULL(pb.Excluido, 0) = 0
                          AND pb.BarCode = ?
                    )
                )';
                $params = [$digits, $digits];
            } elseif ($isCodigo) {
                $where .= ' AND p.Codigo = ?';
                $params = [(int) trim($busca)];
            } else {
                $where .= ' AND (
                    p.Descricao LIKE ?
                    OR IFNULL(p.Referencia, \'\') LIKE ?
                    OR IFNULL(p.CodigoBarras, \'\') LIKE ?
                    OR EXISTS (
                        SELECT 1 FROM produtosbarcode pb
                        WHERE pb.CodigoProduto = p.Codigo
                          AND IFNULL(pb.Excluido, 0) = 0
                          AND pb.BarCode LIKE ?
                    )
                )';
                $params = [$like, $like, $like, $like];
            }

            $sql = <<<SQL
SELECT
    p.Codigo,
    CAST(IFNULL(p.Descricao, '') AS CHAR CHARACTER SET utf8mb4) AS Descricao,
    CAST(IFNULL(p.Referencia, '') AS CHAR CHARACTER SET utf8mb4) AS Referencia,
    CAST(IFNULL(p.CodigoBarras, '') AS CHAR CHARACTER SET utf8mb4) AS CodigoBarras,
    CAST(IFNULL(p.UNVenda, '') AS CHAR CHARACTER SET utf8mb4) AS UnVenda,
    CAST(IFNULL(TRIM(p.Secao), '') AS CHAR CHARACTER SET utf8mb4) AS Secao,
    CAST(IFNULL(TRIM(p.Grupo), '') AS CHAR CHARACTER SET utf8mb4) AS Grupo,
    CAST(IFNULL(TRIM(p.SubGrupo), '') AS CHAR CHARACTER SET utf8mb4) AS SubGrupo,
    CAST(IFNULL(TRIM(p.Fabricante), '') AS CHAR CHARACTER SET utf8mb4) AS Marca,
    p.CustoFinal,
    p.VendaT1,
    p.VendaPDV,
    p.Ativo,
    (
        SELECT img.Codigo
        FROM imgprodutos img
        WHERE img.CodigoProduto = p.Codigo
          AND IFNULL(img.Img_Excluida, 0) = 0
          AND img.Imagem IS NOT NULL
        ORDER BY IFNULL(img.ordem_imagem, 9999), img.Sequencia
        LIMIT 1
    ) AS ImagemId,
    (
        SELECT GROUP_CONCAT(DISTINCT pb.BarCode ORDER BY pb.Sequencia SEPARATOR ', ')
        FROM produtosbarcode pb
        WHERE pb.CodigoProduto = p.Codigo
          AND IFNULL(pb.Excluido, 0) = 0
    ) AS BarrasExtra
FROM produtos p
WHERE {$where}
ORDER BY
    CASE WHEN p.Ativo = -1 THEN 0 ELSE 1 END,
    p.Descricao
LIMIT {$limitPerDb}
SQL;
            $st = $pdo->prepare($sql);
            $st->execute($params);
            $found = $st->fetchAll(PDO::FETCH_ASSOC);
            $codigos = array_map(static fn ($r) => (int) $r['Codigo'], $found);

            $estoqueMap = [];
            $precoMap = [];
            if ($codigos) {
                $in = implode(',', $codigos);
                $estRows = $pdo->query(
                    "SELECT CodigoProduto, Empresa, Estoque
                     FROM produtosestoque
                     WHERE CodigoProduto IN ({$in})
                     ORDER BY Empresa"
                )->fetchAll(PDO::FETCH_ASSOC);
                foreach ($estRows as $er) {
                    $pid = (int) $er['CodigoProduto'];
                    $estoqueMap[$pid][] = [
                        'empresa' => (int) $er['Empresa'],
                        'estoque' => (float) $er['Estoque'],
                    ];
                }

                try {
                    $precoRows = $pdo->query(
                        "SELECT tpp.CodigoProduto, tpp.Empresa, tpp.IDTabela, tpp.Preco, tpp.PrecoPromocao,
                                CAST(IFNULL(t.Descricao, CONCAT('Tab ', tpp.IDTabela)) AS CHAR CHARACTER SET utf8mb4) AS Tabela
                         FROM tabelas_preco_produto tpp
                         LEFT JOIN tabelas t ON t.Codigo = tpp.IDTabela
                         WHERE tpp.CodigoProduto IN ({$in})
                           AND IFNULL(t.Cancelada, 0) = 0
                         ORDER BY tpp.CodigoProduto, t.Descricao, tpp.Empresa"
                    )->fetchAll(PDO::FETCH_ASSOC);
                    foreach ($precoRows as $pr) {
                        $pid = (int) $pr['CodigoProduto'];
                        $precoMap[$pid][] = [
                            'empresa' => (int) $pr['Empresa'],
                            'tabela_id' => (int) $pr['IDTabela'],
                            'tabela' => (string) $pr['Tabela'],
                            'preco' => (float) $pr['Preco'],
                            'preco_promocao' => (float) ($pr['PrecoPromocao'] ?? 0),
                        ];
                    }
                } catch (Throwable) {
                    // base sem tabelas_preco_produto
                }
            }

            foreach ($found as $r) {
                $pid = (int) $r['Codigo'];
                $imgId = (int) ($r['ImagemId'] ?? 0);
                $barras = trim((string) ($r['CodigoBarras'] ?? ''));
                $extra = trim((string) ($r['BarrasExtra'] ?? ''));
                if ($barras === '' && $extra !== '') {
                    $barras = explode(',', $extra)[0] ?? '';
                    $barras = trim($barras);
                }
                $estoques = $estoqueMap[$pid] ?? [];
                $qtdeTotal = array_sum(array_map(static fn ($e) => (float) $e['estoque'], $estoques));
                $rows[] = [
                    'connection_id' => $cid,
                    'banco' => (string) $conn['name'],
                    'database' => (string) $conn['database_name'],
                    'codigo' => $pid,
                    'descricao' => (string) ($r['Descricao'] ?? ''),
                    'referencia' => (string) ($r['Referencia'] ?? ''),
                    'codigo_barras' => $barras,
                    'barras_extra' => $extra,
                    'un_venda' => (string) ($r['UnVenda'] ?? ''),
                    'secao' => (string) ($r['Secao'] ?? ''),
                    'grupo' => (string) ($r['Grupo'] ?? ''),
                    'subgrupo' => (string) ($r['SubGrupo'] ?? ''),
                    'marca' => (string) ($r['Marca'] ?? ''),
                    'custo_final' => isset($r['CustoFinal']) ? (float) $r['CustoFinal'] : null,
                    'venda_t1' => isset($r['VendaT1']) ? (float) $r['VendaT1'] : null,
                    'venda_pdv' => isset($r['VendaPDV']) ? (float) $r['VendaPDV'] : null,
                    'ativo' => (int) ($r['Ativo'] ?? 0) === -1,
                    'imagem_id' => $imgId ?: null,
                    'imagem' => $imgId > 0
                        ? ('produto_imagem.php?c=' . $cid . '&p=' . $pid . '&id=' . $imgId)
                        : null,
                    'estoque_total' => $qtdeTotal,
                    'estoques' => $estoques,
                    'precos_tabela' => $precoMap[$pid] ?? [],
                ];
            }
            $src['rows'] = count($found);
        } catch (Throwable $e) {
            $src['error'] = $e->getMessage();
        }
        $src['time_ms'] = round((microtime(true) - $s0) * 1000, 1);
        $sources[] = $src;
    }

    $rows = consulta_produto_marcar_mais_barato($rows, $busca);

    usort($rows, static function (array $a, array $b): int {
        $ka = (string) ($a['match_key'] ?? '');
        $kb = (string) ($b['match_key'] ?? '');
        if ($ka !== $kb) {
            return strcasecmp($ka, $kb);
        }
        $pa = $a['preco_venda'] ?? null;
        $pb = $b['preco_venda'] ?? null;
        if ($pa !== null && $pb !== null && abs($pa - $pb) > 0.00001) {
            return $pa <=> $pb;
        }
        if (($a['mais_barato'] ?? false) !== ($b['mais_barato'] ?? false)) {
            return ($a['mais_barato'] ?? false) ? -1 : 1;
        }
        return strcasecmp($a['banco'], $b['banco']);
    });

    return [
        'ok' => true,
        'busca' => $busca,
        'rows' => $rows,
        'total' => count($rows),
        'comparativo' => consulta_produto_comparativo($rows),
        'sources' => $sources,
        'time_ms' => round((microtime(true) - $t0) * 1000, 1),
    ];
}

/** Menor valor de venda da base: VendaT1 ou menor preço (incl. promo) das tabelas. */
function consulta_produto_preco_venda(array $row): ?float
{
    $candidates = [];
    foreach (['venda_t1', 'venda_pdv'] as $k) {
        if (isset($row[$k]) && is_numeric($row[$k]) && (float) $row[$k] > 0) {
            $candidates[] = (float) $row[$k];
        }
    }
    foreach ($row['precos_tabela'] ?? [] as $p) {
        foreach (['preco', 'preco_promocao'] as $k) {
            if (isset($p[$k]) && is_numeric($p[$k]) && (float) $p[$k] > 0) {
                $candidates[] = (float) $p[$k];
            }
        }
    }
    return $candidates ? round(min($candidates), 4) : null;
}

function consulta_produto_match_key(array $row, string $busca = ''): string
{
    $busca = trim($busca);
    // Busca por código interno: força agrupamento do mesmo código entre bases
    if (preg_match('/^\d{1,7}$/', $busca)) {
        return 'cod:' . (int) $busca;
    }

    $bar = preg_replace('/\D+/', '', (string) ($row['codigo_barras'] ?? '')) ?? '';
    if (strlen($bar) >= 8) {
        return 'ean:' . $bar;
    }
    $extra = (string) ($row['barras_extra'] ?? '');
    if ($extra !== '') {
        foreach (explode(',', $extra) as $part) {
            $b = preg_replace('/\D+/', '', trim($part)) ?? '';
            if (strlen($b) >= 8) {
                return 'ean:' . $b;
            }
        }
    }
    // Busca por EAN: agrupa pelo termo digitado
    $buscaDigits = preg_replace('/\D+/', '', $busca) ?? '';
    if (preg_match('/^\d{8,14}$/', $buscaDigits)) {
        return 'ean:' . $buscaDigits;
    }

    $ref = mb_strtolower(trim((string) ($row['referencia'] ?? '')));
    if ($ref !== '') {
        return 'ref:' . $ref;
    }
    $desc = mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) ($row['descricao'] ?? '')) ?? ''));
    if ($desc !== '') {
        return 'desc:' . $desc;
    }
    return 'id:' . (int) ($row['connection_id'] ?? 0) . ':' . (int) ($row['codigo'] ?? 0);
}

/**
 * Agrupa o mesmo produto entre bases e marca onde o valor de venda é menor.
 *
 * @param list<array> $rows
 * @return list<array>
 */
function consulta_produto_marcar_mais_barato(array $rows, string $busca = ''): array
{
    $groups = [];
    foreach ($rows as $i => $row) {
        $key = consulta_produto_match_key($row, $busca);
        $rows[$i]['match_key'] = $key;
        $rows[$i]['preco_venda'] = consulta_produto_preco_venda($row);
        $rows[$i]['mais_barato'] = false;
        $rows[$i]['diferenca_pct'] = null;
        $rows[$i]['preco_mais_barato'] = null;
        $rows[$i]['banco_mais_barato'] = null;
        $groups[$key][] = $i;
    }

    foreach ($groups as $indices) {
        $min = null;
        $minIdx = null;
        foreach ($indices as $i) {
            $p = $rows[$i]['preco_venda'];
            if ($p === null) {
                continue;
            }
            if ($min === null || $p < $min - 0.00001) {
                $min = $p;
                $minIdx = $i;
            }
        }
        if ($min === null || $minIdx === null) {
            continue;
        }
        $bancoBarato = (string) $rows[$minIdx]['banco'];
        foreach ($indices as $i) {
            $rows[$i]['preco_mais_barato'] = $min;
            $rows[$i]['banco_mais_barato'] = $bancoBarato;
            $p = $rows[$i]['preco_venda'];
            if ($p === null) {
                continue;
            }
            if (abs($p - $min) < 0.00001) {
                $rows[$i]['mais_barato'] = true;
                $rows[$i]['diferenca_pct'] = 0.0;
            } else {
                $rows[$i]['diferenca_pct'] = round((($p - $min) / $min) * 100, 2);
            }
        }
    }

    return $rows;
}

/**
 * Resumo “onde está mais barato” por produto agrupado.
 *
 * @param list<array> $rows
 * @return list<array>
 */
function consulta_produto_comparativo(array $rows): array
{
    $byKey = [];
    foreach ($rows as $row) {
        $key = (string) ($row['match_key'] ?? '');
        if ($key === '') {
            continue;
        }
        $byKey[$key][] = $row;
    }

    $out = [];
    foreach ($byKey as $key => $group) {
        if (count($group) < 2) {
            continue;
        }
        $comPreco = array_values(array_filter($group, static fn ($r) => $r['preco_venda'] !== null));
        if (count($comPreco) < 2) {
            continue;
        }
        usort($comPreco, static fn ($a, $b) => $a['preco_venda'] <=> $b['preco_venda']);
        $best = $comPreco[0];
        $worst = $comPreco[count($comPreco) - 1];
        $out[] = [
            'match_key' => $key,
            'descricao' => (string) ($best['descricao'] ?? ''),
            'codigo_barras' => (string) ($best['codigo_barras'] ?? ''),
            'bases' => array_map(static fn ($r) => [
                'banco' => (string) $r['banco'],
                'connection_id' => (int) $r['connection_id'],
                'codigo' => (int) $r['codigo'],
                'preco_venda' => $r['preco_venda'],
                'venda_t1' => $r['venda_t1'],
                'mais_barato' => !empty($r['mais_barato']),
                'diferenca_pct' => $r['diferenca_pct'],
            ], $comPreco),
            'banco_mais_barato' => (string) $best['banco'],
            'preco_mais_barato' => $best['preco_venda'],
            'banco_mais_caro' => (string) $worst['banco'],
            'preco_mais_caro' => $worst['preco_venda'],
            'economia' => round((float) $worst['preco_venda'] - (float) $best['preco_venda'], 2),
        ];
    }

    usort($out, static fn ($a, $b) => ($b['economia'] ?? 0) <=> ($a['economia'] ?? 0));
    return $out;
}

/**
 * Cadastro completo do produto em uma base.
 *
 * @return array{ok:bool,error?:string,produto?:array,campos?:array,estoques?:array,precos?:array,barras?:array,imagem?:?string}
 */
function consulta_produto_detalhe(int $connectionId, int $codigoProduto): array
{
    if ($connectionId <= 0 || $codigoProduto <= 0) {
        return ['ok' => false, 'error' => 'Informe a conexão e o código do produto.'];
    }
    $conn = find_connection($connectionId);
    if (!$conn) {
        return ['ok' => false, 'error' => 'Conexão não encontrada.'];
    }

    try {
        $pdo = mysql_pdo($conn);
        $st = $pdo->prepare('SELECT * FROM produtos WHERE Codigo = ? LIMIT 1');
        $st->execute([$codigoProduto]);
        $prod = $st->fetch(PDO::FETCH_ASSOC);
        if (!$prod) {
            return ['ok' => false, 'error' => 'Produto não encontrado nesta base.'];
        }

        // Serializa valores para JSON (evita resource/blob)
        $campos = [];
        foreach ($prod as $k => $v) {
            if (is_resource($v)) {
                continue;
            }
            if (is_string($v) && strlen($v) > 4000) {
                $v = mb_substr($v, 0, 4000) . '…';
            }
            $campos[] = ['campo' => (string) $k, 'valor' => $v];
        }

        $estoques = $pdo->prepare(
            'SELECT pe.Empresa, pe.Estoque, pe.EstoqueMinimo, pe.EstoqueIdeal,
                    CAST(IFNULL(CONCAT(\'Empresa \', pe.Empresa), \'\') AS CHAR CHARACTER SET utf8mb4) AS NomeEmpresa
             FROM produtosestoque pe
             WHERE pe.CodigoProduto = ?
             ORDER BY pe.Empresa'
        );
        $estoques->execute([$codigoProduto]);
        $estRows = $estoques->fetchAll(PDO::FETCH_ASSOC);

        // Tenta enriquecer nome da empresa
        try {
            $empMap = $pdo->query(
                'SELECT Codigo, CAST(IFNULL(NULLIF(NomeFantasia, \'\'), RazaoSocial) AS CHAR CHARACTER SET utf8mb4) AS Nome
                 FROM empresas'
            )->fetchAll(PDO::FETCH_KEY_PAIR);
            foreach ($estRows as &$er) {
                $cod = (int) $er['Empresa'];
                if (!empty($empMap[$cod])) {
                    $er['NomeEmpresa'] = $empMap[$cod];
                }
            }
            unset($er);
        } catch (Throwable) {
        }

        $barras = $pdo->prepare(
            'SELECT Sequencia, BarCode, Fracionario
             FROM produtosbarcode
             WHERE CodigoProduto = ? AND IFNULL(Excluido, 0) = 0
             ORDER BY Sequencia'
        );
        $barras->execute([$codigoProduto]);
        $barRows = $barras->fetchAll(PDO::FETCH_ASSOC);

        $precoRows = [];
        try {
            $precos = $pdo->prepare(
                'SELECT tpp.Empresa, tpp.IDTabela, tpp.Preco, tpp.PrecoPromocao, tpp.Margem, tpp.VendaPDV,
                        CAST(IFNULL(t.Descricao, CONCAT(\'Tab \', tpp.IDTabela)) AS CHAR CHARACTER SET utf8mb4) AS Tabela
                 FROM tabelas_preco_produto tpp
                 LEFT JOIN tabelas t ON t.Codigo = tpp.IDTabela
                 WHERE tpp.CodigoProduto = ?
                   AND IFNULL(t.Cancelada, 0) = 0
                 ORDER BY t.Descricao, tpp.Empresa'
            );
            $precos->execute([$codigoProduto]);
            $precoRows = $precos->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable) {
        }

        $imgId = null;
        try {
            $imgSt = $pdo->prepare(
                'SELECT Codigo FROM imgprodutos
                 WHERE CodigoProduto = ? AND IFNULL(Img_Excluida, 0) = 0 AND Imagem IS NOT NULL
                 ORDER BY IFNULL(ordem_imagem, 9999), Sequencia
                 LIMIT 1'
            );
            $imgSt->execute([$codigoProduto]);
            $imgId = (int) ($imgSt->fetchColumn() ?: 0) ?: null;
        } catch (Throwable) {
        }

        $resumo = [
            'connection_id' => $connectionId,
            'banco' => (string) $conn['name'],
            'database' => (string) ($conn['database_name'] ?? ''),
            'codigo' => (int) $prod['Codigo'],
            'descricao' => (string) ($prod['Descricao'] ?? ''),
            'referencia' => (string) ($prod['Referencia'] ?? ''),
            'codigo_barras' => (string) ($prod['CodigoBarras'] ?? ''),
            'custo_final' => isset($prod['CustoFinal']) ? (float) $prod['CustoFinal'] : null,
            'venda_t1' => isset($prod['VendaT1']) ? (float) $prod['VendaT1'] : null,
            'venda_pdv' => isset($prod['VendaPDV']) ? (float) $prod['VendaPDV'] : null,
            'un_venda' => (string) ($prod['UNVenda'] ?? ''),
            'secao' => (string) ($prod['Secao'] ?? ''),
            'grupo' => (string) ($prod['Grupo'] ?? ''),
            'subgrupo' => (string) ($prod['SubGrupo'] ?? ''),
            'marca' => (string) ($prod['Fabricante'] ?? ''),
            'ncm' => (string) ($prod['NCM'] ?? ''),
            'ativo' => (int) ($prod['Ativo'] ?? 0) === -1,
            'imagem' => $imgId
                ? ('produto_imagem.php?c=' . $connectionId . '&p=' . $codigoProduto . '&id=' . $imgId)
                : null,
        ];

        return [
            'ok' => true,
            'produto' => $resumo,
            'campos' => $campos,
            'estoques' => array_map(static fn ($e) => [
                'empresa' => (int) $e['Empresa'],
                'nome_empresa' => (string) ($e['NomeEmpresa'] ?? ('Empresa ' . $e['Empresa'])),
                'estoque' => (float) $e['Estoque'],
                'estoque_minimo' => isset($e['EstoqueMinimo']) ? (float) $e['EstoqueMinimo'] : null,
                'estoque_ideal' => isset($e['EstoqueIdeal']) ? (float) $e['EstoqueIdeal'] : null,
            ], $estRows),
            'precos' => array_map(static fn ($p) => [
                'empresa' => (int) $p['Empresa'],
                'tabela_id' => (int) $p['IDTabela'],
                'tabela' => (string) $p['Tabela'],
                'preco' => (float) $p['Preco'],
                'preco_promocao' => (float) ($p['PrecoPromocao'] ?? 0),
                'margem' => isset($p['Margem']) ? (float) $p['Margem'] : null,
                'venda_pdv' => isset($p['VendaPDV']) ? (float) $p['VendaPDV'] : null,
            ], $precoRows),
            'barras' => array_map(static fn ($b) => [
                'sequencia' => (int) $b['Sequencia'],
                'barcode' => (string) $b['BarCode'],
                'fracionario' => isset($b['Fracionario']) ? (float) $b['Fracionario'] : null,
            ], $barRows),
        ];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}
