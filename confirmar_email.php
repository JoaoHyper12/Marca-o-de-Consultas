<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/security.php';

$token = $_GET['token'] ?? '';
$msg = 'Link de confirmação inválido, expirado ou já utilizado.';

if ($token !== '') {
    $stmt = $pdo->prepare(
        'SELECT id FROM utilizadores
         WHERE token_confirmacao = ? AND token_confirmacao_expira > NOW()'
    );
    $stmt->execute([$token]);
    $user = $stmt->fetch();

    if ($user) {
        $upd = $pdo->prepare(
            'UPDATE utilizadores
             SET email_confirmado = 1, token_confirmacao = NULL, token_confirmacao_expira = NULL
             WHERE id = ?'
        );
        $upd->execute([$user['id']]);
        $msg = 'Email confirmado com sucesso! Já podes iniciar sessão.';
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <title>Confirmação de Email</title>
</head>
<body>
    <p><?= e($msg) ?></p>
    <p><a href="login.php">Ir para login</a></p>
</body>
</html>