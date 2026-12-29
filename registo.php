<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/mail.php';
require_once __DIR__ . '/includes/auth.php';

$erro = '';
$sucesso = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nome  = trim($_POST['nome'] ?? '');
    $email = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL);
    $pass  = $_POST['password'] ?? '';
    $perfil = $_POST['perfil'] ?? 'cliente';

    if (!csrf_validate($_POST['csrf_token'] ?? '')) {
        $erro = 'Sessão expirada. Recarrega a página e tenta novamente.';
    } elseif (!rate_limit($pdo, 'registo', 5, 900, $email ?: null)) {
        $erro = 'Demasiadas tentativas. Aguarda 15 minutos e tenta novamente.';
    } elseif (
        $nome === ''
        || !$email
        || strlen($pass) < 8
        || !in_array($perfil, ['cliente', 'profissional'], true)
    ) {
        $erro = 'Preenche todos os campos (a password deve ter pelo menos 8 caracteres).';
    } else {
        $stmt = $pdo->prepare('SELECT id FROM utilizadores WHERE email = ?');
        $stmt->execute([$email]);

        if ($stmt->fetch()) {
            $erro = 'Já existe uma conta registada com esse email.';
        } else {
            $hash   = password_hash($pass, PASSWORD_DEFAULT);
            $token  = bin2hex(random_bytes(32));
            $expira = date('Y-m-d H:i:s', time() + 86400); // 24 horas

            $ins = $pdo->prepare(
                'INSERT INTO utilizadores (nome, email, password_hash, perfil, token_confirmacao, token_confirmacao_expira)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $ins->execute([$nome, $email, $hash, $perfil, $token, $expira]);

            $protocolo = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
            $baseUrl   = $protocolo . '://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['PHP_SELF']), '/\\');
            $link      = $baseUrl . '/confirmar_email.php?token=' . urlencode($token);

            $corpo = '<p>Olá ' . e($nome) . ',</p>'
                   . '<p>Confirma a tua conta clicando no link abaixo (válido por 24 horas):</p>'
                   . '<p><a href="' . e($link) . '">' . e($link) . '</a></p>';

            try {
                enviarMail($email, 'Confirmação de conta - Marca-o-de-Consultas', $corpo);
                $sucesso = 'Conta criada! Verifica o teu email para ativar o acesso.';
            } catch (RuntimeException $ex) {
                $erro = 'Conta criada, mas não foi possível enviar o email de confirmação neste momento.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <title>Registo</title>
</head>
<body>
    <h1>Criar conta</h1>
    <?php if ($erro): ?><p style="color:red;"><?= e($erro) ?></p><?php endif; ?>
    <?php if ($sucesso): ?><p style="color:green;"><?= e($sucesso) ?></p><?php endif; ?>

    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <div>
            <label>Nome: <input type="text" name="nome" required></label>
        </div>
        <div>
            <label>Email: <input type="email" name="email" required></label>
        </div>
        <div>
            <label>Password (mín. 8 caracteres): <input type="password" name="password" minlength="8" required></label>
        </div>
        <div>
            <label>Tipo de conta:
                <select name="perfil" required>
                    <option value="cliente" <?= (($_POST['perfil'] ?? 'cliente') === 'cliente') ? 'selected' : '' ?>>Cliente</option>
                    <option value="profissional" <?= (($_POST['perfil'] ?? '') === 'profissional') ? 'selected' : '' ?>>Profissional</option>
                </select>
            </label>
        </div>
        <button type="submit">Registar</button>
    </form>
    <p><a href="login.php">Já tenho conta (Entrar)</a></p>
</body>
</html>