# Marca-o-de-Consultas

Plataforma web para agendamento de consultas (clínica, cabeleireiro, oficina), com disponibilidade semanal, controlo de concorrência e emails de confirmação/cancelamento. Os lembretes automáticos (`cron.php`) estão previstos para uma fase seguinte.

**Online:** https://joadan.antrob.eu/

## Autores

- Daniel Ferreira
- João Iftinca

## Ideia do protótipo

- **Problema:** evita conflitos de horário, reservas duplicadas e faltas por esquecimento.
- **Público-alvo:** profissionais que gerem agendas e clientes que querem marcar ou cancelar consultas online.

## Estado

- **Fase 1 (Base, segurança e deploy):** concluída.
- **Fase 2 (Núcleo funcional):** autenticação, perfil profissional, horários semanais, geração de vagas, marcação e cancelamento por token implementados.
- **Fase 3 (`cron.php`):** por fazer.
- **Fase 4 (Testes e documentação final):** por fazer.

## Estrutura

- `.github/workflows/deploy.yml` — deploy automático por FTP (Hostinger).
- `includes/` — base de dados (`db.php`), sessão (`auth.php`), segurança (`security.php`) e email (`mail.php`).
- `includes/appointments.php` — geração das vagas disponíveis a partir dos horários semanais.
- `sql/database.sql` — estrutura da base de dados MySQL.
- `sql/migration_marcacoes_duracao.sql` — migração para guardar a duração das marcações em bases existentes.
- `sql/migration_cancelamento.sql` — migração para libertar vagas canceladas e permitir invalidar tokens.
- `config.example.php` — exemplo de configuração (copiar para `config.php`).
- `registo.php`, `confirmar_email.php`, `login.php`, `logout.php`, `recuperar_password.php`, `redefinir_password.php` — autenticação.
- `perfil.php` — perfil e horários semanais do profissional.
- `marcar.php` — consulta de vagas e marcação de consultas.
- `cancelar_marcacao.php` — confirmação e cancelamento por token único, sem login.

## Instalação local

1. Correr `composer install`.
2. Importar `sql/database.sql` no phpMyAdmin.
3. Copiar `config.example.php` para `config.php` e preencher os dados da BD e SMTP.
4. Abrir no servidor local (ex.: XAMPP) em `login.php`.

No registo, escolhe “Profissional” para configurar o nome e um intervalo de disponibilidade por dia em `perfil.php`.

Se a base de dados já existir, executar uma vez `sql/migration_marcacoes_duracao.sql` e depois `sql/migration_cancelamento.sql`.

Os clientes autenticados podem consultar e reservar vagas nos próximos 30 dias em `marcar.php`.

Após a reserva, o cliente recebe por email um link de cancelamento válido até à hora da consulta. O link só pode ser usado uma vez; ao cancelar, a vaga fica novamente disponível.

Para testar a geração de vagas, executar `php tests/appointments_test.php`.
