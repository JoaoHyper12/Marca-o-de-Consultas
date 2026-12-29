# Marca-o-de-Consultas

Plataforma web para agendamento de consultas (clínica, cabeleireiro, oficina) com controlo de concorrência, emails de confirmação/cancelamento e lembretes automáticos (`cron.php`).

**Online:** https://joadan.antrob.eu/

## Autores

- Daniel Ferreira
- João Iftinca

## Ideia do protótipo

- **Problema:** evita conflitos de horário, reservas duplicadas e faltas por esquecimento.
- **Público-alvo:** profissionais que gerem agendas e clientes que querem marcar ou cancelar consultas online.

## Estado

- **Fase 1 (Base, segurança e deploy):** concluída.
- **Fase 2 (Núcleo funcional):** autenticação, perfil profissional e horários semanais implementados; marcações e cancelamento por token por fazer.
- **Fase 3 (Marcações e `cron.php`):** por fazer.
- **Fase 4 (Testes e documentação final):** por fazer.

## Estrutura

- `.github/workflows/deploy.yml` — deploy automático por FTP (Hostinger).
- `includes/` — base de dados (`db.php`), sessão (`auth.php`), segurança (`security.php`) e email (`mail.php`).
- `sql/database.sql` — estrutura da base de dados MySQL.
- `config.example.php` — exemplo de configuração (copiar para `config.php`).
- `registo.php`, `confirmar_email.php`, `login.php`, `logout.php`, `recuperar_password.php`, `redefinir_password.php` — autenticação.
- `perfil.php` — perfil e horários semanais do profissional.

## Instalação local

1. Correr `composer install`.
2. Importar `sql/database.sql` no phpMyAdmin.
3. Copiar `config.example.php` para `config.php` e preencher os dados da BD e SMTP.
4. Abrir no servidor local (ex.: XAMPP) em `login.php`.

No registo, escolhe “Profissional” para configurar o nome e um intervalo de disponibilidade por dia em `perfil.php`.
