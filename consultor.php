<?php
require __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/consultor.php';
require_login();

consultor_ensure_schema();
$config = consultor_config();
$user = current_user();
$isAdmin = is_admin();

$pageTitle = 'Consultor IA';
$pageSubtitle = 'Estratégia comercial, financeira e administrativa com base nos seus dados';
$active = 'consultor';
require __DIR__ . '/app/partials/header.php';
?>

<section class="hero card af-hero consultor-hero">
    <div class="hero-text">
        <span class="hero-date"><i class="bi bi-robot"></i> Anthropic Claude</span>
        <h2>Consultor da empresa</h2>
        <p>
            Converse com um especialista em administração, comercial e finanças.
            Ele consulta apenas os <strong>relatórios do Insight</strong> (leitura) para gerar
            diagnósticos, dicas, gráficos e planilhas.
        </p>
    </div>
    <div class="hero-art" aria-hidden="true">
        <div class="af-hero-icon"><i class="bi bi-chat-dots-fill"></i></div>
    </div>
</section>

<?php if ($isAdmin): ?>
<section class="card consultor-config" data-consultor-config>
    <div class="card-header">
        <h3><i class="bi bi-key"></i> Configuração (admin)</h3>
        <span class="badge <?= $config['enabled'] && $config['has_api_key'] ? 'badge-success-soft' : 'badge-soft' ?>">
            <?= $config['enabled'] && $config['has_api_key'] ? 'Pronto' : 'Pendente' ?>
        </span>
    </div>
    <form class="consultor-config-form" data-consultor-config-form>
        <div class="form-grid">
            <label class="field">
                <span>Chave API Anthropic</span>
                <input type="password" name="api_key" placeholder="<?= $config['has_api_key'] ? '•••••••• (mantém a atual se vazio)' : 'sk-ant-...' ?>" autocomplete="off">
            </label>
            <label class="field">
                <span>Modelo</span>
                <select name="model">
                    <?php
                    $models = [
                        'claude-sonnet-4-5' => 'Claude Sonnet 4.5 (recomendado)',
                        'claude-sonnet-4-20250514' => 'Claude Sonnet 4',
                        'claude-opus-4-5' => 'Claude Opus 4.5',
                        'claude-haiku-4-5-20251001' => 'Claude Haiku 4.5 (mais rápido)',
                    ];
                    foreach ($models as $val => $label): ?>
                        <option value="<?= e($val) ?>" <?= $config['model'] === $val ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="field field-check">
                <span>Ativo</span>
                <label class="switch">
                    <input type="checkbox" name="enabled" value="1" <?= $config['enabled'] ? 'checked' : '' ?>>
                    <span>Habilitar consultor para usuários</span>
                </label>
            </label>
        </div>
        <div class="form-actions">
            <button type="button" class="btn btn-ghost" data-consultor-clear-key <?= $config['has_api_key'] ? '' : 'hidden' ?>>
                Remover chave
            </button>
            <div class="spacer"></div>
            <button type="button" class="btn btn-soft" data-consultor-test>
                <i class="bi bi-plug"></i> Testar API
            </button>
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-save"></i> Salvar
            </button>
        </div>
    </form>
</section>
<?php endif; ?>

<section class="card consultor-chat-card" data-consultor-app
         data-ready="<?= $config['enabled'] && $config['has_api_key'] ? '1' : '0' ?>"
         data-is-admin="<?= $isAdmin ? '1' : '0' ?>">
    <div class="consultor-toolbar">
        <div>
            <strong>Conversa</strong>
            <p class="muted" data-consultor-status>
                <?= $config['enabled'] && $config['has_api_key']
                    ? 'Pergunte sobre vendas, margem, clientes, despesas, estoque…'
                    : ($isAdmin ? 'Configure a chave API acima para começar.' : 'Consultor ainda não configurado pelo administrador.') ?>
            </p>
        </div>
        <div class="consultor-toolbar-actions">
            <button type="button" class="btn btn-ghost btn-sm" data-consultor-new <?= $config['enabled'] && $config['has_api_key'] ? '' : 'disabled' ?>>
                <i class="bi bi-plus-lg"></i> Nova
            </button>
        </div>
    </div>

    <div class="consultor-messages" data-consultor-messages>
        <div class="consultor-empty" data-consultor-empty>
            <i class="bi bi-lightbulb"></i>
            <p>Exemplos: “Como está a margem este mês?”, “Quais clientes da curva A?”, “Receitas vs despesas e o que cortar?”</p>
        </div>
    </div>

    <form class="consultor-composer" data-consultor-form>
        <textarea name="message" rows="2" placeholder="Escreva sua pergunta…" data-consultor-input
                  <?= $config['enabled'] && $config['has_api_key'] ? '' : 'disabled' ?>></textarea>
        <button type="submit" class="btn btn-primary" data-consultor-send
                <?= $config['enabled'] && $config['has_api_key'] ? '' : 'disabled' ?>>
            <i class="bi bi-send-fill"></i> Enviar
        </button>
    </form>
</section>

<script type="application/json" id="consultor-boot"><?= json_encode([
    'enabled' => $config['enabled'],
    'has_api_key' => $config['has_api_key'],
    'model' => $config['model'],
    'user' => $user['name'] ?? '',
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>

<?php
$extraScripts = [
    'https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js',
    'https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js',
];
$inlineScript = 'Insight.initConsultor();';
require __DIR__ . '/app/partials/footer.php';
?>
