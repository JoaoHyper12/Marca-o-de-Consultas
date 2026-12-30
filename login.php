<?php
// login.php
declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/auth.php';

$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['password'] ?? '';

    if (!csrf_validate($_POST['csrf_token'] ?? '')) {
        $erro = 'Token inválido. Recarrega a página e tenta novamente.';
    } elseif (!rate_limit($pdo, 'login', 5, 900, $email ?: null)) {
        $erro = 'Demasiadas tentativas de login. Aguarda 15 minutos.';
    } else {
        $stmt = $pdo->prepare('SELECT * FROM utilizadores WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($pass, $user['password_hash'])) {
            $erro = 'Email ou password incorretos.';
        } elseif ((int) $user['email_confirmado'] !== 1) {
            $erro = 'Confirma primeiro o teu email antes de entrar.';
        } else {
            fazerLogin($user);
            header('Location: ' . ($user['perfil'] === 'profissional' ? 'perfil.php' : 'marcar.php'));
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <title>Login</title>
</head>
<body>
    <h1>Entrar</h1>
    <?php if ($erro): ?><p style="color:red;"><?= e($erro) ?></p><?php endif; ?>

    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <div>
            <label>Email: <input type="email" name="email" required></label>
        </div>
        <div>
            <label>Password: <input type="password" name="password" required></label>
        </div>
        <button type="submit">Entrar</button>
    </form>
    <p><a href="recuperar_password.php">Esqueci a password</a></p>
    <p><a href="registo.php">Criar conta</a></p>
</body>
</html>