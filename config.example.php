<?php
// Copiar para config.php e preencher localmente; instalar PHPMailer com `composer install`.

define('DB_HOST', 'localhost');
define('DB_NAME', 'nome_da_bd');
define('DB_USER', 'utilizador_bd');
define('DB_PASS', '');

define('SMTP_HOST', 'smtp.hostinger.com');
// Hostinger: 465 usa SSL; 587 usa STARTTLS.
define('SMTP_PORT', 465);
define('SMTP_USER', 'conta@seudominio.pt');
define('SMTP_PASS', '');
define('SMTP_FROM', 'conta@seudominio.pt');
define('SMTP_FROM_NAME', 'Marca-o-de-Consultas');