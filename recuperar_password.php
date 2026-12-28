<?php
// recuperar_password.php
declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/mail.php';

$erro = '';
$sucesso = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL);

    if (!csrf_validate($_POST['csrf_token'] ?? '')) {
        $erro = 'Token inválido. Tenta novamente.';
    } elseif (!rate_limit($pdo, 'reset_pass', 5, 900, $email ?: null)) {
        $erro = 'Demasiadas tentativas. Aguarda 15 minutos.';
    } else {
        if ($email) {
            $stmt = $pdo->prepare('SELECT id, nome FROM utilizadores WHERE email = ?');
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user) {
                $token  = bin2hex(random_bytes(32));
                $expira = date('Y-m-d H:i:s', time() + 3600); // 1 hora

                $upd = $pdo->prepare(
                    'UPDATE utilizadores SET token_reset_pass = ?, token_reset_expira = ? WHERE id = ?'
                );
                $upd->execute([$token, $expira, $user['id']]);

                $protocolo = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
                $baseUrl   = $protocolo . '://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['PHP_SELF']), '/\\');
                $link      = $baseUrl . '/redefinir_password.php?token=' . urlencode($token);

                $corpo = '<p>Olá ' . e($user['nome']) . ',</p>'
                       . '<p>Para redefinir a tua password, clica no link abaixo (válido por 1 hora):</p>'
                       . '<p><a href="' . e($link) . '">' . e($link) . '</a></p>';

                try {
                    enviarMail($email, 'Recuperação de password - Marca-o-de-Consultas', $corpo);
                } catch (RuntimeException $ex) {
                    // Silencioso por segurança (não revelar se o email existe)
                }
            }
        }
        $sucesso = 'Se o email existir na nossa base de dados, receberás um link de recuperação.';
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <title>Recuperar Password</title>
</head>
<body>
    <h1>Recuperar password</h1>
    <?php if ($erro): ?><p style="color:red;"><?= e($erro) ?></p><?php endif; ?>
    <?php if ($sucesso): ?><p style="color:green;"><?= e($sucesso) ?></p><?php endif; ?>

    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <div>
            <label>Email: <input type="email" name="email" required></label>
        </div>
        <button type="submit">Enviar link</button>
    </form>
    <p><a href="login.php">Voltar ao login</a></p>
</body>
</html>