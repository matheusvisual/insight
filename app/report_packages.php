<?php
/**
 * Pacotes de relatórios padrão por sistema (MyCommerce etc.).
 */

function report_packages_ensure_schema(): void
{
    $pdo = db();
    $connCols = array_column($pdo->query('PRAGMA table_info(connections)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!in_array('sistema', $connCols, true)) {
        $pdo->exec("ALTER TABLE connections ADD COLUMN sistema TEXT NOT NULL DEFAULT ''");
    }
    $reportCols = array_column($pdo->query('PRAGMA table_info(reports)')->fetchAll(PDO::FETCH_ASSOC), 'name');
    if (!in_array('package_key', $reportCols, true)) {
        $pdo->exec("ALTER TABLE reports ADD COLUMN package_key TEXT NOT NULL DEFAULT ''");
    }
}

/**
 * @return array<string, array{label:string,seeds:list<string>}>
 */
function report_packages_catalog(): array
{
    return [
        'mycommerce' => [
            'label' => 'MyCommerce',
            'seeds' => [
                '_seed_vendas.php',
                '_seed_vendas_produtos.php',
                '_seed_resumo_diario.php',
                '_seed_resumo_vendedor.php',
                '_seed_orcamentos.php',
                '_seed_entregas.php',
                '_seed_devolucoes.php',
                '_seed_servicos_execucao.php',
                '_seed_compras.php',
                '_seed_notas_fiscais.php',
                '_seed_caixa.php',
                '_seed_contas_receber.php',
                '_seed_contas_pagar.php',
                '_seed_fluxo_contas.php',
                '_seed_resumo_financeiro.php',
                '_seed_dre.php',
                '_seed_eficiencia_estoque.php',
            ],
        ],
    ];
}

function seed_target_connection_ids(): array
{
    if (!empty($GLOBALS['SEED_CONNECTION_ID'])) {
        return [(int) $GLOBALS['SEED_CONNECTION_ID']];
    }
    return array_map('intval', db()->query('SELECT id FROM connections ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
}

function seed_quiet(): bool
{
    return !empty($GLOBALS['SEED_QUIET']);
}

/**
 * Upsert de relatório padrão (por package_key ou título).
 *
 * @param array{
 *   package_key:string,
 *   title:string,
 *   description?:string,
 *   category?:string,
 *   sql_query:string,
 *   date_fields?:string,
 *   tabs?:list<array{slug:string,title:string,icon?:string,sql_query:string,sort_order?:int}>
 * } $data
 */
function seed_upsert_report(array $data): int
{
    report_packages_ensure_schema();
    $pdo = db();
    $connIds = seed_target_connection_ids();
    if (!$connIds) {
        throw new RuntimeException('Nenhuma conexão disponível para gravar o relatório.');
    }
    $primary = (int) $connIds[0];
    $packageKey = trim((string) ($data['package_key'] ?? ''));
    $title = trim((string) ($data['title'] ?? ''));
    if ($title === '') {
        throw new InvalidArgumentException('Título do relatório obrigatório.');
    }

    $existingId = 0;
    if ($packageKey !== '') {
        $st = $pdo->prepare('SELECT id FROM reports WHERE package_key = ? LIMIT 1');
        $st->execute([$packageKey]);
        $existingId = (int) ($st->fetchColumn() ?: 0);
    }
    if (!$existingId) {
        $st = $pdo->prepare('SELECT id FROM reports WHERE title = ? LIMIT 1');
        $st->execute([$title]);
        $existingId = (int) ($st->fetchColumn() ?: 0);
    }

    $userId = (int) ($pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 1")->fetchColumn() ?: 0);
    $payload = [
        'title' => $title,
        'description' => (string) ($data['description'] ?? ''),
        'category' => (string) ($data['category'] ?? ''),
        'connection_id' => $primary,
        'sql_query' => (string) $data['sql_query'],
        'date_fields' => (string) ($data['date_fields'] ?? ''),
        'package_key' => $packageKey,
    ];

    if ($existingId > 0) {
        $payload['id'] = $existingId;
        $pdo->prepare("UPDATE reports SET
            title = :title,
            description = :description,
            category = :category,
            connection_id = :connection_id,
            sql_query = :sql_query,
            date_fields = :date_fields,
            package_key = :package_key,
            updated_at = datetime('now','localtime')
            WHERE id = :id")->execute($payload);
        $id = $existingId;
    } else {
        $payload['created_by'] = $userId ?: null;
        $pdo->prepare('INSERT INTO reports
            (title, description, category, connection_id, sql_query, date_fields, package_key, created_by)
            VALUES (:title, :description, :category, :connection_id, :sql_query, :date_fields, :package_key, :created_by)')
            ->execute($payload);
        $id = (int) $pdo->lastInsertId();
    }

    // Modo pacote (1 conexão): só garante o vínculo dessa conexão, sem remover outras.
    if (!empty($GLOBALS['SEED_CONNECTION_ID'])) {
        $link = $pdo->prepare('INSERT OR IGNORE INTO report_connections (report_id, connection_id) VALUES (?, ?)');
        foreach ($connIds as $cid) {
            $link->execute([$id, (int) $cid]);
        }
        // Garante connection_id principal apontando para a conexão alvo
        $pdo->prepare('UPDATE reports SET connection_id = ? WHERE id = ?')->execute([$primary, $id]);
    } else {
        $pdo->prepare('DELETE FROM report_connections WHERE report_id = ?')->execute([$id]);
        $link = $pdo->prepare('INSERT INTO report_connections (report_id, connection_id) VALUES (?, ?)');
        foreach ($connIds as $cid) {
            $link->execute([$id, (int) $cid]);
        }
    }

    if (array_key_exists('tabs', $data)) {
        $pdo->prepare('DELETE FROM report_tabs WHERE report_id = ?')->execute([$id]);
        $insTab = $pdo->prepare('INSERT INTO report_tabs (report_id, slug, title, icon, sql_query, sort_order) VALUES (?, ?, ?, ?, ?, ?)');
        $order = 1;
        foreach ((array) $data['tabs'] as $tab) {
            $insTab->execute([
                $id,
                (string) $tab['slug'],
                (string) $tab['title'],
                (string) ($tab['icon'] ?? 'bi-table'),
                (string) $tab['sql_query'],
                (int) ($tab['sort_order'] ?? $order),
            ]);
            $order++;
        }
    }

    if (!seed_quiet()) {
        echo "relatório id={$id} · {$title}\n";
    }
    return $id;
}

/**
 * @return array<string,string> title => package_key
 */
function report_package_title_keys(string $package): array
{
    if ($package !== 'mycommerce') {
        return [];
    }
    return [
        'Vendas Analítico' => 'mycommerce:vendas',
        'Vendas Produtos' => 'mycommerce:vendas_produtos',
        'Resumo Vendas Diário' => 'mycommerce:resumo_diario',
        'Vendas Resumo Vendedor' => 'mycommerce:resumo_vendedor',
        'Orçamentos – Conversão' => 'mycommerce:orcamentos',
        'Entregas' => 'mycommerce:entregas',
        'Devoluções' => 'mycommerce:devolucoes',
        'Serviços em Execução' => 'mycommerce:servicos_execucao',
        'Compras' => 'mycommerce:compras',
        'Notas Fiscais Emitidas' => 'mycommerce:notas_fiscais',
        'Relatório de Caixa' => 'mycommerce:caixa',
        'Contas a Receber' => 'mycommerce:contas_receber',
        'Contas a Pagar' => 'mycommerce:contas_pagar',
        'Fluxo de Contas' => 'mycommerce:fluxo_contas',
        'Resumo Financeiro' => 'mycommerce:resumo_financeiro',
        'DRE – Análise de Resultado' => 'mycommerce:dre',
        'Eficiência de Estoque' => 'mycommerce:eficiencia_estoque',
    ];
}

/**
 * Instala/restaura o pacote de relatórios padrão em uma conexão.
 *
 * @return array{ok:bool,package:string,installed:int,failed:list<string>,reports:list<string>,error?:string}
 */
function install_report_package(string $package, int $connectionId): array
{
    report_packages_ensure_schema();
    $catalog = report_packages_catalog();
    if (!isset($catalog[$package])) {
        return ['ok' => false, 'package' => $package, 'installed' => 0, 'failed' => [], 'reports' => [], 'error' => 'Pacote desconhecido.'];
    }
    $conn = find_connection($connectionId);
    if (!$conn) {
        return ['ok' => false, 'package' => $package, 'installed' => 0, 'failed' => [], 'reports' => [], 'error' => 'Conexão inválida.'];
    }

    $GLOBALS['SEED_CONNECTION_ID'] = $connectionId;
    $GLOBALS['SEED_QUIET'] = true;
    $GLOBALS['SEED_PACKAGE'] = $package;

    $installed = 0;
    $failed = [];
    $reports = [];
    $seedDir = BASE_PATH . DIRECTORY_SEPARATOR . 'data';
    $titleKeys = report_package_title_keys($package);

    foreach ($catalog[$package]['seeds'] as $file) {
        $path = $seedDir . DIRECTORY_SEPARATOR . $file;
        if (!is_file($path)) {
            $failed[] = "{$file}: arquivo ausente";
            continue;
        }
        try {
            ob_start();
            (static function (string $__seedPath): void {
                require $__seedPath;
            })($path);
            ob_end_clean();
            $installed++;
            $reports[] = $file;
        } catch (Throwable $e) {
            if (ob_get_level() > 0) {
                ob_end_clean();
            }
            $failed[] = "{$file}: " . $e->getMessage();
        }
    }

    // Garante package_key nos relatórios do pacote
    $upd = db()->prepare('UPDATE reports SET package_key = ? WHERE title = ?');
    foreach ($titleKeys as $title => $key) {
        $upd->execute([$key, $title]);
    }

    unset($GLOBALS['SEED_CONNECTION_ID'], $GLOBALS['SEED_QUIET'], $GLOBALS['SEED_PACKAGE']);

    // Marca a conexão
    db()->prepare('UPDATE connections SET sistema = ?, updated_at = datetime(\'now\',\'localtime\') WHERE id = ?')
        ->execute([$package, $connectionId]);

    return [
        'ok' => $installed > 0 && count($failed) === 0,
        'package' => $package,
        'label' => $catalog[$package]['label'],
        'installed' => $installed,
        'total' => count($catalog[$package]['seeds']),
        'failed' => $failed,
        'reports' => $reports,
        'error' => $failed ? ('Falhas: ' . implode(' · ', array_slice($failed, 0, 3))) : null,
    ];
}

/**
 * Status do pacote na conexão (quantos padrão existem / faltam).
 *
 * @return array{package:string,label:string,expected:int,present:int,missing:int}
 */
function report_package_status(string $package, int $connectionId): array
{
    report_packages_ensure_schema();
    $catalog = report_packages_catalog();
    $expected = count($catalog[$package]['seeds'] ?? []);
    $prefix = $package . ':%';
    $st = db()->prepare(
        "SELECT COUNT(DISTINCT r.id) FROM reports r
         INNER JOIN report_connections rc ON rc.report_id = r.id
         WHERE rc.connection_id = ? AND r.package_key LIKE ?"
    );
    $st->execute([$connectionId, $prefix]);
    $present = (int) $st->fetchColumn();
    // fallback: títulos conhecidos se package_key ainda vazio
    if ($present === 0) {
        $st2 = db()->prepare(
            'SELECT COUNT(DISTINCT r.id) FROM reports r
             INNER JOIN report_connections rc ON rc.report_id = r.id
             WHERE rc.connection_id = ?'
        );
        $st2->execute([$connectionId]);
        $present = min($expected, (int) $st2->fetchColumn());
    }
    return [
        'package' => $package,
        'label' => $catalog[$package]['label'] ?? $package,
        'expected' => $expected,
        'present' => $present,
        'missing' => max(0, $expected - $present),
    ];
}
