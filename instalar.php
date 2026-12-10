<?php
require __DIR__ . '/app/bootstrap.php';
require_login();

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$basePath = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
$basePath = rtrim($basePath, '/');
$appUrl = $scheme . '://' . $host . $basePath . '/';

$pageTitle = 'Instalar aplicativo';
$pageSubtitle = 'Um clique · vira app no Windows';
$active = 'install';
require __DIR__ . '/app/partials/header.php';
?>

<section class="hero card af-hero">
    <div class="hero-text">
        <span class="hero-date"><i class="bi bi-phone"></i> Aplicativo</span>
        <h2>Instalar o Insight</h2>
        <p>Use como app na máquina: janela própria, ícone no Iniciar e na barra de tarefas — sem abrir o site no navegador.</p>
    </div>
    <div class="hero-art" aria-hidden="true">
        <div class="af-hero-icon"><i class="bi bi-box-arrow-in-down"></i></div>
    </div>
</section>

<section class="card install-hero-card">
    <div class="install-hero-row">
        <img src="assets/icons/icon-192.png" width="72" height="72" alt="Insight" class="install-hero-icon">
        <div class="install-hero-copy">
            <strong><?= e(APP_NAME) ?></strong>
            <span class="muted"><?= e(APP_TAGLINE) ?> · v<?= e(app_version()) ?></span>
            <p class="muted" data-pwa-hint>Clique abaixo para instalar como aplicativo (PWA) neste computador.</p>
        </div>
        <div class="install-hero-actions">
            <button type="button" class="btn btn-primary btn-lg" data-pwa-install data-pwa-main>
                <i class="bi bi-download"></i> Instalar como aplicativo
            </button>
            <button type="button" class="btn btn-soft" data-pwa-edge-help hidden>
                <i class="bi bi-three-dots"></i> Como instalar no Edge/Chrome
            </button>
        </div>
    </div>
    <div class="install-edge-help" data-pwa-help-box hidden>
        <ol class="install-steps">
            <li>No <strong>Edge</strong> ou <strong>Chrome</strong>, clique no menu <strong>⋮</strong> (canto superior direito).</li>
            <li>Vá em <strong>Aplicativos</strong> → <strong>Instalar este site como um aplicativo</strong>.</li>
            <li>Confirme <strong>Instalar</strong>. Depois: botão direito no ícone da barra → <strong>Fixar na barra de tarefas</strong>.</li>
        </ol>
    </div>
</section>

<section class="card">
    <div class="card-header">
        <h3><i class="bi bi-windows"></i> Alternativa rápida: atalho no Windows</h3>
    </div>
    <div class="install-body">
        <p class="muted">
            Se o botão PWA não aparecer, baixe o instalador e dê <strong>dois cliques</strong> nele
            (arquivo <code>.vbs</code> — não precisa de PowerShell).
        </p>
        <p class="mono install-url"><?= e($appUrl) ?></p>
        <div class="install-actions">
            <a class="btn btn-primary" href="instalar/download-instalador.php?url=<?= urlencode($appUrl) ?>">
                <i class="bi bi-file-earmark-play"></i> Baixar e instalar (duplo clique)
            </a>
            <a class="btn btn-soft" href="instalar/Instalar-Insight.vbs" download="Instalar-Insight.vbs">
                <i class="bi bi-download"></i> Só baixar .vbs
            </a>
        </div>
        <p class="muted install-hint">
            Depois do download: abra a pasta → <strong>dois cliques</strong> em <em>Instalar-Insight.vbs</em>.
            Se o Windows avisar, escolha <em>Mais informações</em> → <em>Executar mesmo assim</em>.
        </p>
    </div>
</section>

<script>
(() => {
    const mainBtn = document.querySelector('[data-pwa-main]');
    const helpBtn = document.querySelector('[data-pwa-edge-help]');
    const helpBox = document.querySelector('[data-pwa-help-box]');
    const hint = document.querySelector('[data-pwa-hint]');
    let deferred = null;

    const showHelp = () => {
        if (helpBtn) helpBtn.hidden = false;
        if (hint) {
            hint.textContent = 'O navegador ainda não liberou o botão automático. Use o menu ⋮ → Aplicativos → Instalar, ou o instalador .vbs abaixo.';
        }
    };

    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        deferred = e;
        if (hint) hint.textContent = 'Pronto para instalar. Clique no botão verde.';
        if (mainBtn) {
            mainBtn.disabled = false;
            mainBtn.classList.add('is-ready');
        }
    });

    window.addEventListener('appinstalled', () => {
        deferred = null;
        if (hint) hint.textContent = 'Insight instalado como aplicativo neste computador.';
        if (mainBtn) {
            mainBtn.disabled = true;
            mainBtn.innerHTML = '<i class="bi bi-check2-circle"></i> Já instalado';
        }
    });

    mainBtn?.addEventListener('click', async () => {
        if (deferred) {
            deferred.prompt();
            const choice = await deferred.userChoice;
            deferred = null;
            if (choice?.outcome === 'accepted' && hint) {
                hint.textContent = 'Instalação confirmada.';
            }
            return;
        }
        // Sem prompt automático: tenta abrir o fluxo do Edge/Chrome e mostra ajuda
        showHelp();
        if (helpBox) helpBox.hidden = false;
        // Chrome/Edge às vezes expõem ícone na barra de endereço — destaca isso
        alert('Para instalar como PWA:\n\n1. Clique no ícone de instalação na barra de endereço (ou menu ⋮)\n2. Aplicativos → Instalar este site como um aplicativo\n\nSe preferir, use o botão "Baixar e instalar" abaixo (arquivo .vbs, dois cliques).');
    });

    helpBtn?.addEventListener('click', () => {
        if (helpBox) helpBox.hidden = !helpBox.hidden;
    });

    if (window.matchMedia('(display-mode: standalone)').matches) {
        if (hint) hint.textContent = 'Você já está no Insight como aplicativo.';
        if (mainBtn) {
            mainBtn.disabled = true;
            mainBtn.innerHTML = '<i class="bi bi-check2-circle"></i> Já instalado';
        }
    } else {
        // Se em 2,5s não veio o prompt, libera o caminho manual
        setTimeout(() => {
            if (!deferred) showHelp();
        }, 2500);
    }
})();
</script>

<?php require __DIR__ . '/app/partials/footer.php'; ?>
