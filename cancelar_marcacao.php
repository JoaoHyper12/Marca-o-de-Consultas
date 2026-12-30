<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/auth.php';

$tokenEnviado = $_POST['token'] ?? $_GET['token'] ?? '';
$token = is_string($tokenEnviado) ? $tokenEnviado : '';
$erro = '';
$mensagem = '';
$marcacao = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate(is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '')) {
        $erro = 'Sessão expirada. Recarrega o link e tenta novamente.';
    } elseif (!rate_limit($pdo, 'cancelar_marcacao', 10, 900)) {
        $erro = 'Demasiadas tentativas. Aguarda 15 minutos e tenta novamente.';
    } elseif (!preg_match('/\A[a-f0-9]{64}\z/', $token)) {
        $erro = 'Este link é inválido, expirou ou já foi utilizado.';
    } else {
        $stmt = $pdo->prepare(
            "UPDATE marcacoes
             SET estado = 'cancelada', token_cancelamento = NULL, token_cancelamento_expira = NOW()
             WHERE token_cancelamento = ? AND estado = 'confirmada'
               AND token_cancelamento_expira > NOW() AND data_hora > NOW()"
        );
        $stmt->execute([$token]);
        if ($stmt->rowCount() === 1) {
            $mensagem = 'Marcação cancelada. A vaga foi libertada.';
        } else {
            $erro = 'Este link é inválido, expirou ou já foi utilizado.';
        }
    }
} elseif (preg_match('/\A[a-f0-9]{64}\z/', $token)) {
    $stmt = $pdo->prepare(
        "SELECT m.data_hora, u.nome AS profissional_nome
         FROM marcacoes m
         JOIN utilizadores u ON u.id = m.profissional_id
         WHERE m.token_cancelamento = ? AND m.estado = 'confirmada'
           AND m.token_cancelamento_expira > NOW() AND m.data_hora > NOW()"
    );
    $stmt->execute([$token]);
    $marcacao = $stmt->fetch();
    if (!$marcacao) {
        $erro = 'Este link é inválido, expirou ou já foi utilizado.';
    }
} else {
    $erro = 'Este link é inválido, expirou ou já foi utilizado.';
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <title>Cancelar marcação</title>
</head>
<body>
    <h1>Cancelar marcação</h1>
    <?php if ($erro !== ''): ?><p role="alert"><?= e($erro) ?></p><?php endif; ?>
    <?php if ($mensagem !== ''): ?><p><?= e($mensagem) ?></p><?php endif; ?>

    <?php if ($marcacao): ?>
        <p>
            Consulta com <?= e($marcacao['profissional_nome']) ?>
            em <?= e((new DateTimeImmutable($marcacao['data_hora']))->format('d/m/Y \à\s H:i')) ?>.
        </p>
        <form method="post">
            <input type="hidden" name="token" value="<?= e($token) ?>">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <button type="submit">Confirmar cancelamento</button>
        </form>
    <?php endif; ?>
</body>
</html>
