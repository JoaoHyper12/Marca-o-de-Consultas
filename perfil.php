<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/auth.php';

exigirLogin();
if (($_SESSION['user_perfil'] ?? '') !== 'profissional') {
    http_response_code(403);
    exit('Esta página está disponível apenas para profissionais.');
}

$dias = [
    1 => 'Segunda-feira',
    2 => 'Terça-feira',
    3 => 'Quarta-feira',
    4 => 'Quinta-feira',
    5 => 'Sexta-feira',
    6 => 'Sábado',
    7 => 'Domingo',
];
$erro = '';
$sucesso = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate(is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '')) {
        $erro = 'Sessão expirada. Recarrega a página e tenta novamente.';
    } elseif (!rate_limit($pdo, 'perfil_horarios', 10, 900)) {
        $erro = 'Demasiadas alterações. Aguarda 15 minutos e tenta novamente.';
    } else {
        $nome = trim(is_string($_POST['nome'] ?? null) ? $_POST['nome'] : '');
        $horariosEnviados = $_POST['horarios'] ?? [];
        $horariosGuardados = [];

        if (!preg_match('/\A.{1,120}\z/us', $nome) || !is_array($horariosEnviados)) {
            $erro = 'Indica um nome válido e horários corretamente preenchidos.';
        } else {
            foreach ($dias as $numeroDia => $nomeDia) {
                $horario = $horariosEnviados[$numeroDia] ?? [];
                if (!is_array($horario) || !isset($horario['ativo'])) {
                    continue;
                }

                $horaInicio = is_string($horario['hora_inicio'] ?? null) ? $horario['hora_inicio'] : '';
                $horaFim = is_string($horario['hora_fim'] ?? null) ? $horario['hora_fim'] : '';
                $duracao = filter_var($horario['duracao_minutos'] ?? null, FILTER_VALIDATE_INT);

                if (
                    !preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d\z/', $horaInicio)
                    || !preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d\z/', $horaFim)
                    || $horaFim <= $horaInicio
                    || $duracao === false
                    || $duracao < 5
                    || $duracao > 480
                ) {
                    $erro = 'Revê o início, o fim e a duração das vagas de ' . $nomeDia . '.';
                    break;
                }

                $minutosDisponiveis = ((int) substr($horaFim, 0, 2) * 60 + (int) substr($horaFim, 3, 2))
                    - ((int) substr($horaInicio, 0, 2) * 60 + (int) substr($horaInicio, 3, 2));
                if ($duracao > $minutosDisponiveis) {
                    $erro = 'A duração da vaga não cabe no horário de ' . $nomeDia . '.';
                    break;
                }

                $horariosGuardados[] = [
                    'dia_semana' => $numeroDia,
                    'hora_inicio' => $horaInicio . ':00',
                    'hora_fim' => $horaFim . ':00',
                    'duracao_minutos' => $duracao,
                ];
            }
        }

        if ($erro === '') {
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare('UPDATE utilizadores SET nome = ? WHERE id = ? AND perfil = ?');
                $stmt->execute([$nome, (int) $_SESSION['user_id'], 'profissional']);

                $stmt = $pdo->prepare('DELETE FROM horarios_profissional WHERE profissional_id = ?');
                $stmt->execute([(int) $_SESSION['user_id']]);

                $stmt = $pdo->prepare(
                    'INSERT INTO horarios_profissional
                     (profissional_id, dia_semana, hora_inicio, hora_fim, duracao_minutos, ativo)
                     VALUES (?, ?, ?, ?, ?, 1)'
                );
                foreach ($horariosGuardados as $horario) {
                    $stmt->execute([
                        (int) $_SESSION['user_id'],
                        $horario['dia_semana'],
                        $horario['hora_inicio'],
                        $horario['hora_fim'],
                        $horario['duracao_minutos'],
                    ]);
                }

                $pdo->commit();
                $_SESSION['user_nome'] = $nome;
                $sucesso = 'Perfil e horários guardados.';
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }
        }
    }
}

$stmt = $pdo->prepare('SELECT nome FROM utilizadores WHERE id = ? AND perfil = ?');
$stmt->execute([(int) $_SESSION['user_id'], 'profissional']);
$profissional = $stmt->fetch();
if (!$profissional) {
    http_response_code(403);
    exit('Perfil profissional não encontrado.');
}

$stmt = $pdo->prepare(
    'SELECT dia_semana, hora_inicio, hora_fim, duracao_minutos
     FROM horarios_profissional WHERE profissional_id = ? AND ativo = 1'
);
$stmt->execute([(int) $_SESSION['user_id']]);
$horariosAtuais = [];
foreach ($stmt->fetchAll() as $horario) {
    $horariosAtuais[(int) $horario['dia_semana']] = $horario;
}
$nomeForm = is_string($_POST['nome'] ?? null) ? $_POST['nome'] : $profissional['nome'];
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <title>Perfil profissional e horários</title>
</head>
<body>
    <h1>Perfil profissional</h1>
    <?php if ($erro !== ''): ?><p role="alert"><?= e($erro) ?></p><?php endif; ?>
    <?php if ($sucesso !== ''): ?><p><?= e($sucesso) ?></p><?php endif; ?>

    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <p>
            <label>Nome profissional:
                <input type="text" name="nome" maxlength="120" required value="<?= e($nomeForm) ?>">
            </label>
        </p>
        <h2>Horários semanais</h2>
        <p>Define um intervalo por dia e a duração pretendida por consulta.</p>
        <?php foreach ($dias as $numeroDia => $nomeDia):
            $atual = $horariosAtuais[$numeroDia] ?? [];
            $enviado = is_array($_POST['horarios'][$numeroDia] ?? null) ? $_POST['horarios'][$numeroDia] : [];
            $ativo = $_SERVER['REQUEST_METHOD'] === 'POST'
                ? isset($enviado['ativo'])
                : isset($atual['dia_semana']);
            $horaInicio = is_string($enviado['hora_inicio'] ?? null)
                ? $enviado['hora_inicio']
                : (isset($atual['hora_inicio']) ? substr($atual['hora_inicio'], 0, 5) : '09:00');
            $horaFim = is_string($enviado['hora_fim'] ?? null)
                ? $enviado['hora_fim']
                : (isset($atual['hora_fim']) ? substr($atual['hora_fim'], 0, 5) : '17:00');
            $duracao = is_scalar($enviado['duracao_minutos'] ?? null)
                ? (string) $enviado['duracao_minutos']
                : (string) ($atual['duracao_minutos'] ?? '30');
        ?>
            <fieldset>
                <legend><?= e($nomeDia) ?></legend>
                <label>
                    <input type="checkbox" name="horarios[<?= $numeroDia ?>][ativo]" value="1" <?= $ativo ? 'checked' : '' ?>>
                    Disponível
                </label>
                <label>Início:
                    <input type="time" name="horarios[<?= $numeroDia ?>][hora_inicio]" value="<?= e($horaInicio) ?>">
                </label>
                <label>Fim:
                    <input type="time" name="horarios[<?= $numeroDia ?>][hora_fim]" value="<?= e($horaFim) ?>">
                </label>
                <label>Duração da vaga (minutos):
                    <input type="number" name="horarios[<?= $numeroDia ?>][duracao_minutos]" min="5" max="480" step="1" value="<?= e($duracao) ?>">
                </label>
            </fieldset>
        <?php endforeach; ?>
        <button type="submit">Guardar perfil e horários</button>
    </form>
    <p><a href="logout.php">Terminar sessão</a></p>
</body>
</html>
