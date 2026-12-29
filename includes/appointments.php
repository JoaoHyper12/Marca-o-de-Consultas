<?php
declare(strict_types=1);

function gerarVagas(
    array $horarios,
    DateTimeImmutable $inicio,
    DateTimeImmutable $fim,
    array $ocupadas = []
): array {
    if ($fim <= $inicio) {
        return [];
    }

    $intervalosOcupados = [];
    foreach ($ocupadas as $ocupada) {
        if (
            !is_array($ocupada)
            || !is_string($ocupada['data_hora'] ?? null)
            || !preg_match('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\z/', $ocupada['data_hora'])
            || (int) ($ocupada['duracao_minutos'] ?? 0) < 1
        ) {
            throw new UnexpectedValueException('Uma marcação ocupada guardada na base de dados é inválida.');
        }

        $intervalosOcupados[] = [
            'inicio' => new DateTimeImmutable($ocupada['data_hora']),
            'duracao_minutos' => (int) $ocupada['duracao_minutos'],
        ];
    }

    $vagas = [];
    $dia = $inicio->setTime(0, 0);
    while ($dia < $fim) {
        $diaSemana = (int) $dia->format('N');

        foreach ($horarios as $horario) {
            if ((int) $horario['ativo'] !== 1 || (int) $horario['dia_semana'] !== $diaSemana) {
                continue;
            }

            $horaInicio = (string) $horario['hora_inicio'];
            $horaFim = (string) $horario['hora_fim'];
            $duracao = (int) $horario['duracao_minutos'];
            if (
                !preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?\z/', $horaInicio)
                || !preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?\z/', $horaFim)
                || $duracao < 1
            ) {
                throw new UnexpectedValueException('O horário semanal guardado na base de dados é inválido.');
            }

            $inicioDia = $dia->setTime((int) substr($horaInicio, 0, 2), (int) substr($horaInicio, 3, 2));
            $fimDia = $dia->setTime((int) substr($horaFim, 0, 2), (int) substr($horaFim, 3, 2));
            if ($fimDia <= $inicioDia) {
                throw new UnexpectedValueException('O fim do horário semanal deve ser posterior ao início.');
            }

            for (
                $vaga = $inicioDia;
                $vaga->modify('+' . $duracao . ' minutes') <= $fimDia;
                $vaga = $vaga->modify('+' . $duracao . ' minutes')
            ) {
                $fimVaga = $vaga->modify('+' . $duracao . ' minutes');
                $sobrepoeMarcacao = false;
                foreach ($intervalosOcupados as $intervalo) {
                    $fimOcupado = $intervalo['inicio']->modify(
                        '+' . $intervalo['duracao_minutos'] . ' minutes'
                    );
                    if ($vaga < $fimOcupado && $intervalo['inicio'] < $fimVaga) {
                        $sobrepoeMarcacao = true;
                        break;
                    }
                }

                if ($vaga >= $inicio && $vaga < $fim && !$sobrepoeMarcacao) {
                    $vagas[] = [
                        'data_hora' => $vaga->format('Y-m-d H:i:s'),
                        'duracao_minutos' => $duracao,
                    ];
                }
            }
        }

        $dia = $dia->modify('+1 day');
    }

    usort($vagas, static function (array $a, array $b): int {
        return strcmp($a['data_hora'], $b['data_hora']);
    });

    return $vagas;
}

function obterVagasDisponiveis(
    PDO $pdo,
    int $profissionalId,
    DateTimeImmutable $inicio,
    DateTimeImmutable $fim
): array {
    $stmt = $pdo->prepare(
        'SELECT dia_semana, hora_inicio, hora_fim, duracao_minutos, ativo
         FROM horarios_profissional
         WHERE profissional_id = ? AND ativo = 1'
    );
    $stmt->execute([$profissionalId]);
    $horarios = $stmt->fetchAll();

    $stmt = $pdo->prepare(
        "SELECT DATE_FORMAT(data_hora, '%Y-%m-%d %H:%i:%s') AS data_hora, duracao_minutos
         FROM marcacoes
         WHERE profissional_id = ? AND estado = 'confirmada'
           AND data_hora >= ? AND data_hora < ?"
    );
    $stmt->execute([
        $profissionalId,
        $inicio->modify('-480 minutes')->format('Y-m-d H:i:s'),
        $fim->format('Y-m-d H:i:s'),
    ]);

    return gerarVagas($horarios, $inicio, $fim, $stmt->fetchAll());
}
