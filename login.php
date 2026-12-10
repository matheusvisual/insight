<?php
require __DIR__ . '/app/bootstrap.php';

if (current_user()) {
    redirect('index.php');
}

$error = null;
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if (!csrf_valid($_POST['_csrf'] ?? null)) {
        $error = 'Sessão expirada. Tente novamente.';
    } else {
        $stmt = db()->prepare('SELECT * FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $user['id'];
            db()->prepare("UPDATE users SET last_login = datetime('now','localtime') WHERE id = ?")->execute([$user['id']]);
            redirect('index.php');
        }

        usleep(400000);
        $error = 'E-mail ou senha inválidos.';
    }
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#6366f1">
    <meta name="application-name" content="<?= e(APP_NAME) ?>">
    <title>Entrar · <?= e(APP_NAME) ?></title>
    <script>document.documentElement.dataset.theme = localStorage.getItem('theme') || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');</script>
    <link rel="manifest" href="manifest.php">
    <link rel="icon" type="image/png" sizes="32x32" href="assets/icons/icon-32.png">
    <link rel="apple-touch-icon" href="assets/icons/apple-touch-icon.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/app.css?v=55">
</head>
<body class="login-body">
<div class="login-shell">
    <section class="login-hero">
        <div class="blob blob-1"></div>
        <div class="blob blob-2"></div>
        <div class="blob blob-3"></div>
        <div class="login-hero-content">
            <div class="brand brand-light">
                <div class="brand-logo"><i class="bi bi-bar-chart-line-fill"></i></div>
                <div class="brand-text">
                    <strong><?= e(APP_NAME) ?></strong>
                    <span><?= e(APP_TAGLINE) ?></span>
                </div>
            </div>
            <h2>Seus indicadores,<br>em um só lugar.</h2>
            <p>Conecte suas bases MySQL, monte relatórios dinâmicos e acompanhe os números do negócio de qualquer dispositivo.</p>
            <ul class="login-features">
                <li><i class="bi bi-database-check"></i> Múltiplas conexões MySQL</li>
                <li><i class="bi bi-sliders"></i> Relatórios com filtros dinâmicos</li>
                <li><i class="bi bi-pie-chart"></i> Gráficos e exportação para Excel</li>
            </ul>
        </div>
    </section>

    <section class="login-panel">
        <form class="login-card" method="post" autocomplete="on">
            <div class="brand login-card-brand">
                <div class="brand-logo"><i class="bi bi-bar-chart-line-fill"></i></div>
                <div class="brand-text">
                    <strong><?= e(APP_NAME) ?></strong>
                    <span><?= e(APP_TAGLINE) ?></span>
                </div>
            </div>
            <h1>Bem-vindo de volta 👋</h1>
            <p class="muted">Entre com seu usuário e senha para continuar.</p>

            <?php if ($error): ?>
                <div class="alert alert-error"><i class="bi bi-exclamation-triangle-fill"></i><span><?= e($error) ?></span></div>
            <?php endif; ?>

            <?= csrf_field() ?>
            <label class="field">
                <span>E-mail</span>
                <div class="input-icon">
                    <i class="bi bi-envelope"></i>
                    <input type="email" name="email" value="<?= e($email) ?>" placeholder="voce@empresa.com" required autofocus>
                </div>
            </label>
            <label class="field">
                <span>Senha</span>
                <div class="input-icon">
                    <i class="bi bi-lock"></i>
                    <input type="password" name="password" placeholder="••••••" required id="password">
                    <button type="button" class="input-action" data-toggle-password="#password" aria-label="Mostrar senha"><i class="bi bi-eye"></i></button>
                </div>
            </label>

            <button type="submit" class="btn btn-primary btn-block btn-lg">
                Entrar <i class="bi bi-arrow-right"></i>
            </button>
            <p class="login-foot muted">© <?= date('Y') ?> <?= e(APP_NAME) ?> · Todos os direitos reservados</p>
        </form>
    </section>
</div>
<script src="assets/js/app.js?v=9"></script>
</body>
</html>
