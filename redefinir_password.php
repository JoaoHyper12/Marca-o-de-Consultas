<?php
// redefinir_password.php
declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/security.php';

$token = $_GET['token'] ?? ($_POST['token'] ?? '');
$erro = '';
$sucesso = '';

if ($token === '') {
    $erro = 'Token em falta.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pass = $_POST['password'] ?? '';

    if (!csrf_validate($_POST['csrf_token'] ?? '')) {
        $erro = 'Token CSRF inválido.';
    } elseif (strlen($pass) < 8) {
        $erro = 'A nova password deve ter pelo menos 8 caracteres.';
    } else {
        $stmt = $pdo->prepare(
            'SELECT id FROM utilizadores
             WHERE token_reset_pass = ? AND token_reset_expira > NOW()'
        );
        $stmt->execute([$token]);
        $user = $stmt->fetch();

        if (!$user) {
            $erro = 'Link inválido ou expirado.';
        } else {
            $hash = password_hash($pass, PASSWORD_DEFAULT);
            $upd = $pdo->prepare(
                'UPDATE utilizadores
                 SET password_hash = ?, token_reset_pass = NULL, token_reset_expira = NULL
                 WHERE id = ?'
            );
            $upd->execute([$hash, $user['id']]);
            $sucesso = 'Password alterada com sucesso! Já podes iniciar sessão.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <title>Redefinir Password</title>
</head>
<body>
    <h1>Redefinir password</h1>
    <?php if ($erro): ?><p style="color:red;"><?= e($erro) ?></p><?php endif; ?>
    <?php if ($sucesso): ?>
        <p style="color:green;"><?= e($sucesso) ?></p>
        <p><a href="login.php">Ir para login</a></p>
    <?php else: ?>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="token" value="<?= e($token) ?>">
            <div>
                <label>Nova password (mín. 8 caracteres): <input type="password" name="password" minlength="8" required></label>
            </div>
            <button type="submit">Guardar nova password</button>
        </form>
    <?php endif; ?>
</body>
</html>