<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/appointments.php';

$horarios = [[
    'dia_semana' => 1,
    'hora_inicio' => '09:00:00',
    'hora_fim' => '10:00:00',
    'duracao_minutos' => 30,
    'ativo' => 1,
]];
$inicio = new DateTimeImmutable('2026-01-05 09:00:00');
$fim = new DateTimeImmutable('2026-01-06 00:00:00');

$vagas = gerarVagas($horarios, $inicio, $fim);
if (array_column($vagas, 'data_hora') !== [
    '2026-01-05 09:00:00',
    '2026-01-05 09:30:00',
]) {
    throw new RuntimeException('As vagas devem ser geradas com o intervalo configurado.');
}

$vagas = gerarVagas($horarios, $inicio, $fim, [[
    'data_hora' => '2026-01-05 09:30:00',
    'duracao_minutos' => 30,
]]);
if (array_column($vagas, 'data_hora') !== ['2026-01-05 09:00:00']) {
    throw new RuntimeException('As vagas reservadas não devem aparecer como disponíveis.');
}

$horarios[0]['duracao_minutos'] = 40;
$vagas = gerarVagas($horarios, $inicio, $fim);
if (array_column($vagas, 'data_hora') !== ['2026-01-05 09:00:00']) {
    throw new RuntimeException('A vaga deve caber por completo no horário configurado.');
}

$horarios[0]['duracao_minutos'] = 30;
$vagas = gerarVagas($horarios, $inicio, $fim, [[
    'data_hora' => '2026-01-05 09:10:00',
    'duracao_minutos' => 45,
]]);
if ($vagas !== []) {
    throw new RuntimeException('Marcações sobrepostas devem bloquear a geração da vaga.');
}

echo "Testes de geração de vagas concluídos.\n";
