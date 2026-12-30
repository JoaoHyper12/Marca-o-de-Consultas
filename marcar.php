<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/mail.php';
require_once __DIR__ . '/includes/appointments.php';

exigirLogin();
if (($_SESSION['user_perfil'] ?? '') !== 'cliente') {
    http_response_code(403);
    exit('Esta página está disponível apenas para clientes.');
}

$idEnviado = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? ($_POST['profissional_id'] ?? null)
    : ($_GET['profissional_id'] ?? null);
$profissionalSelecionado = is_string($idEnviado) || is_int($idEnviado)
    ? filter_var($idEnviado, FILTER_VALIDATE_INT)
    : false;
$profissionalSelecionado = $profissionalSelecionado === false ? null : $profissionalSelecionado;
$erro = '';
$sucesso = is_string($_SESSION['marcacao_sucesso'] ?? null) ? $_SESSION['marcacao_sucesso'] : '';
$linkCancelamentoManual = is_string($_SESSION['marcacao_link_cancelamento'] ?? null)
    ? $_SESSION['marcacao_link_cancelamento']
    : '';
unset($_SESSION['marcacao_sucesso']);
unset($_SESSION['marcacao_link_cancelamento']);

$stmt = $pdo->query(
    "SELECT id, nome FROM utilizadores
     WHERE perfil = 'profissional' AND email_confirmado = 1
     ORDER BY nome"
);
$profissionais = $stmt->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $dataHoraEnviada = is_string($_POST['data_hora'] ?? null) ? $_POST['data_hora'] : '';
    if (!csrf_validate(is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '')) {
        $erro = 'Sessão expirada. Recarrega a página e tenta novamente.';
    } elseif (!rate_limit($pdo, 'marcar_consulta', 8, 900)) {
        $erro = 'Demasiadas tentativas de marcação. Aguarda 15 minutos.';
    } elseif (
        $profissionalSelecionado === null
        || !preg_match('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:00\z/', $dataHoraEnviada)
    ) {
        $erro = 'Seleciona um profissional e uma vaga válidos.';
    } else {
        $agora = new DateTimeImmutable();
        $limite = $agora->modify('+30 days');
        $dataVaga = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $dataHoraEnviada);
        $errosData = DateTimeImmutable::getLastErrors();

        if (
            !$dataVaga
            || ($errosData !== false && ($errosData['warning_count'] > 0 || $errosData['error_count'] > 0))
            || $dataVaga->format('Y-m-d H:i:s') !== $dataHoraEnviada
            || $dataVaga < $agora
            || $dataVaga >= $limite
        ) {
            $erro = 'A vaga selecionada já não está disponível. Atualiza a página e tenta novamente.';
        } else {
            $duracaoVaga = null;
            $marcacaoId = null;
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare(
                    "SELECT id FROM utilizadores
                     WHERE id = ? AND perfil = 'profissional' AND email_confirmado = 1
                     FOR UPDATE"
                );
                $stmt->execute([$profissionalSelecionado]);

                if (!$stmt->fetchColumn()) {
                    $erro = 'O profissional já não está disponível.';
                } else {
                    $agora = new DateTimeImmutable();
                    $limite = $agora->modify('+30 days');
                    if ($dataVaga < $agora || $dataVaga >= $limite) {
                        $erro = 'A vaga selecionada já não está disponível. Atualiza a página e tenta novamente.';
                    } else {
                        $vagas = obterVagasDisponiveis(
                            $pdo,
                            $profissionalSelecionado,
                            $agora,
                            $limite
                        );
                        foreach ($vagas as $vaga) {
                            if ($vaga['data_hora'] === $dataHoraEnviada) {
                                $duracaoVaga = (int) $vaga['duracao_minutos'];
                                break;
                            }
                        }

                        if ($duracaoVaga === null) {
                            $erro = 'A vaga selecionada já não está disponível. Atualiza a página e tenta novamente.';
                        } else {
                            $tokenCancelamento = bin2hex(random_bytes(32));
                            $stmt = $pdo->prepare(
                                "INSERT INTO marcacoes
                                 (profissional_id, cliente_id, data_hora, duracao_minutos, estado,
                                  token_cancelamento, token_cancelamento_expira)
                                 VALUES (?, ?, ?, ?, 'confirmada', ?, ?)"
                            );
                            $stmt->execute([
                                $profissionalSelecionado,
                                (int) $_SESSION['user_id'],
                                $dataHoraEnviada,
                                $duracaoVaga,
                                $tokenCancelamento,
                                $dataHoraEnviada,
                            ]);
                            $marcacaoId = (int) $pdo->lastInsertId();
                            $pdo->commit();
                        }
                    }
                }

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
            } catch (PDOException $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $erroInfo = $exception->errorInfo ?? [];
                if ($exception->getCode() === '23000' && (int) ($erroInfo[1] ?? 0) === 1062) {
                    $erro = 'Outra pessoa acabou de reservar essa vaga. Escolhe outra hora.';
                    $duracaoVaga = null;
                } else {
                    throw $exception;
                }
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }

            if ($erro === '' && $duracaoVaga !== null && $marcacaoId !== null) {
                $stmt = $pdo->prepare(
                    'SELECT m.data_hora, c.nome AS cliente_nome, c.email, p.nome AS profissional_nome
                     FROM marcacoes m
                     JOIN utilizadores c ON c.id = m.cliente_id
                     JOIN utilizadores p ON p.id = m.profissional_id
                     WHERE m.id = ?'
                );
                $stmt->execute([$marcacaoId]);
                $detalhes = $stmt->fetch();
                if (!$detalhes) {
                    throw new RuntimeException('Não foi possível carregar os dados da marcação confirmada.');
                }

                $protocolo = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
                $baseUrl = $protocolo . '://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['PHP_SELF']), '/\\');
                $linkCancelamento = $baseUrl . '/cancelar_marcacao.php?token=' . urlencode($tokenCancelamento);
                $dataFormatada = (new DateTimeImmutable($detalhes['data_hora']))->format('d/m/Y \à\s H:i');
                $corpo = '<p>Olá ' . e($detalhes['cliente_nome']) . ',</p>'
                    . '<p>A tua marcação com ' . e($detalhes['profissional_nome']) . ' para '
                    . e($dataFormatada) . ' foi confirmada.</p>'
                    . '<p>Para cancelar sem iniciar sessão, utiliza este link até à hora da marcação:</p>'
                    . '<p><a href="' . e($linkCancelamento) . '">' . e($linkCancelamento) . '</a></p>';

                try {
                    if (!enviarMail($detalhes['email'], 'Marcação confirmada', $corpo)) {
                        throw new RuntimeException('O serviço de email não confirmou o envio.');
                    }
                    $_SESSION['marcacao_sucesso'] = 'email';
                } catch (RuntimeException $exception) {
                    error_log('Falha ao enviar email da marcação ' . $marcacaoId . ': ' . $exception->getMessage());
                    $_SESSION['marcacao_sucesso'] = 'manual';
                    $_SESSION['marcacao_link_cancelamento'] = $linkCancelamento;
                }

                header('Location: marcar.php?profissional_id=' . (int) $profissionalSelecionado);
                exit;
            }
        }
    }
}

$profissional = null;
$vagas = [];
if ($profissionalSelecionado !== null) {
    $stmt = $pdo->prepare(
        "SELECT id, nome FROM utilizadores
         WHERE id = ? AND perfil = 'profissional' AND email_confirmado = 1"
    );
    $stmt->execute([$profissionalSelecionado]);
    $profissional = $stmt->fetch();

    if ($profissional) {
        $agora = new DateTimeImmutable();
        $vagas = obterVagasDisponiveis(
            $pdo,
            (int) $profissional['id'],
            $agora,
            $agora->modify('+30 days')
        );
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <title>Marcar consulta</title>
</head>
<body>
    <h1>Marcar consulta</h1>
    <?php if ($erro !== ''): ?><p role="alert"><?= e($erro) ?></p><?php endif; ?>
    <?php if ($sucesso === 'email'): ?><p>Marcação confirmada. Enviámos o link de cancelamento por email.</p><?php endif; ?>
    <?php if ($sucesso === 'manual'): ?>
        <p>Marcação confirmada, mas não foi possível enviar o email. Guarda o link de cancelamento abaixo.</p>
        <p><a href="<?= e($linkCancelamentoManual) ?>"><?= e($linkCancelamentoManual) ?></a></p>
    <?php endif; ?>

    <form method="get">
        <label>Profissional:
            <select name="profissional_id" required>
                <option value="">Seleciona</option>
                <?php foreach ($profissionais as $item): ?>
                    <option value="<?= e($item['id']) ?>" <?= $profissionalSelecionado === (int) $item['id'] ? 'selected' : '' ?>>
                        <?= e($item['nome']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <button type="submit">Ver vagas</button>
    </form>

    <?php if ($profissional): ?>
        <h2>Vagas de <?= e($profissional['nome']) ?> nos próximos 30 dias</h2>
        <?php if (!$vagas): ?>
            <p>Não há vagas disponíveis neste período.</p>
        <?php else: ?>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="profissional_id" value="<?= e($profissional['id']) ?>">
                <label>Vaga:
                    <select name="data_hora" required>
                        <option value="">Seleciona uma hora</option>
                        <?php foreach ($vagas as $vaga): ?>
                            <option value="<?= e($vaga['data_hora']) ?>">
                                <?= e((new DateTimeImmutable($vaga['data_hora']))->format('d/m/Y \à\s H:i')) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button type="submit">Confirmar marcação</button>
            </form>
        <?php endif; ?>
    <?php elseif ($profissionalSelecionado !== null): ?>
        <p>Profissional não encontrado ou ainda não confirmado.</p>
    <?php endif; ?>
    <p><a href="logout.php">Terminar sessão</a></p>
</body>
</html>
