<?php
require __DIR__ . '/app/bootstrap.php';
$me = require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    if ($action === 'delete') {
        if ($id === (int) $me['id']) {
            flash('error', 'Você não pode excluir o próprio usuário.');
        } else {
            db()->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
            flash('success', 'Usuário excluído.');
        }
        redirect('users.php');
    }

    if ($action === 'save') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $role = ($_POST['role'] ?? 'user') === 'admin' ? 'admin' : 'user';
        $password = (string) ($_POST['password'] ?? '');

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Informe nome e um e-mail válido.');
            redirect('users.php');
        }
        if ($id === (int) $me['id']) {
            $role = 'admin';
        }

        $stmt = db()->prepare('SELECT id FROM users WHERE email = ? AND id <> ?');
        $stmt->execute([$email, $id]);
        if ($stmt->fetch()) {
            flash('error', 'Já existe um usuário com este e-mail.');
            redirect('users.php');
        }

        if ($id > 0) {
            db()->prepare('UPDATE users SET name = ?, email = ?, role = ? WHERE id = ?')->execute([$name, $email, $role, $id]);
            if ($password !== '') {
                db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
            }
            flash('success', 'Usuário atualizado.');
        } else {
            if ($password === '') {
                flash('error', 'Informe uma senha para o novo usuário.');
                redirect('users.php');
            }
            db()->prepare('INSERT INTO users (name, email, role, password_hash) VALUES (?, ?, ?, ?)')
                ->execute([$name, $email, $role, password_hash($password, PASSWORD_DEFAULT)]);
            flash('success', 'Usuário criado.');
        }
        redirect('users.php');
    }
}

$users = db()->query('SELECT id, name, email, role, last_login, created_at FROM users ORDER BY name COLLATE NOCASE')->fetchAll();

$pageTitle = 'Usuários';
$pageSubtitle = 'Quem pode acessar o sistema';
$active = 'users';
require __DIR__ . '/app/partials/header.php';
?>

<div class="page-actions">
    <div class="search-box">
        <i class="bi bi-search"></i>
        <input type="search" placeholder="Buscar usuário..." data-filter=".user-row">
    </div>
    <button class="btn btn-primary" type="button" data-open-user><i class="bi bi-person-plus"></i> Novo usuário</button>
</div>

<div class="card">
    <div class="table-wrap">
        <table class="data-table users-table">
            <thead>
            <tr><th>Usuário</th><th>Perfil</th><th>Último acesso</th><th class="actions-col"></th></tr>
            </thead>
            <tbody>
            <?php foreach ($users as $u):
                $payload = ['id' => (int) $u['id'], 'name' => $u['name'], 'email' => $u['email'], 'role' => $u['role']]; ?>
                <tr class="user-row" data-search="<?= e(mb_strtolower($u['name'] . ' ' . $u['email'])) ?>">
                    <td>
                        <div class="user-cell">
                            <div class="avatar avatar-sm"><?= e(initials($u['name'])) ?></div>
                            <div><strong><?= e($u['name']) ?></strong><span class="muted"><?= e($u['email']) ?></span></div>
                        </div>
                    </td>
                    <td><span class="badge <?= $u['role'] === 'admin' ? '' : 'badge-soft' ?>"><?= $u['role'] === 'admin' ? 'Administrador' : 'Usuário' ?></span></td>
                    <td class="muted"><?= e(format_datetime($u['last_login'])) ?></td>
                    <td class="actions-col">
                        <button class="icon-btn" type="button" title="Editar" data-open-user='<?= e(json_encode($payload, JSON_UNESCAPED_UNICODE)) ?>'><i class="bi bi-pencil"></i></button>
                        <?php if ((int) $u['id'] !== (int) $me['id']): ?>
                            <form method="post" data-confirm="Excluir o usuário “<?= e($u['name']) ?>”?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                <button class="icon-btn btn-danger-text" type="submit" title="Excluir"><i class="bi bi-trash3"></i></button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal" id="user-modal" aria-hidden="true">
    <div class="modal-backdrop" data-modal-close></div>
    <form class="modal-dialog modal-sm" method="post" autocomplete="off">
        <div class="modal-header">
            <div><h2 data-modal-title>Novo usuário</h2><p class="muted">Dados de acesso ao sistema</p></div>
            <button type="button" class="icon-btn" data-modal-close><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="modal-body">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="">
            <div class="form-grid">
                <label class="field col-span-2"><span>Nome</span><input type="text" name="name" required></label>
                <label class="field col-span-2"><span>E-mail</span><input type="email" name="email" required></label>
                <label class="field">
                    <span>Senha</span>
                    <input type="password" name="password" autocomplete="new-password">
                    <small class="hint" data-password-hint hidden>Em branco mantém a atual.</small>
                </label>
                <label class="field">
                    <span>Perfil</span>
                    <select name="role">
                        <option value="user">Usuário</option>
                        <option value="admin">Administrador</option>
                    </select>
                </label>
            </div>
        </div>
        <div class="modal-footer">
            <div class="spacer"></div>
            <button type="button" class="btn btn-ghost" data-modal-close>Cancelar</button>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Salvar</button>
        </div>
    </form>
</div>

<?php
$inlineScript = 'Insight.initUsers();';
require __DIR__ . '/app/partials/footer.php';
