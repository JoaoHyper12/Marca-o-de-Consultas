<?php
declare(strict_types=1);

function enviarMail(
    string $destinatario,
    string $assunto,
    string $corpoHtml,
    ?string $corpoTexto = null
): bool {
    $configPath = dirname(__DIR__) . '/config.php';
    if (!is_file($configPath)) {
        throw new RuntimeException('Missing config.php; copy config.example.php and configure SMTP.');
    }
    require_once $configPath;

    $autoloadPath = dirname(__DIR__) . '/vendor/autoload.php';
    if (!is_file($autoloadPath)) {
        throw new RuntimeException('PHPMailer is not installed; run composer install.');
    }
    require_once $autoloadPath;

    foreach (['SMTP_HOST', 'SMTP_PORT', 'SMTP_USER', 'SMTP_PASS', 'SMTP_FROM', 'SMTP_FROM_NAME'] as $setting) {
        if (!defined($setting)) {
            throw new RuntimeException('Missing SMTP configuration: ' . $setting);
        }
    }

    $port = (int) SMTP_PORT;
    if (!in_array($port, [465, 587], true)) {
        throw new RuntimeException('SMTP_PORT must be 465 (SSL) or 587 (STARTTLS).');
    }

    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = (string) SMTP_HOST;
    $mail->SMTPAuth = true;
    $mail->Username = (string) SMTP_USER;
    $mail->Password = (string) SMTP_PASS;
    $mail->Port = $port;
    $mail->SMTPSecure = $port === 465
        ? PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
        : PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    $mail->CharSet = PHPMailer\PHPMailer\PHPMailer::CHARSET_UTF8;
    $mail->Timeout = 15;
    $mail->setFrom((string) SMTP_FROM, (string) SMTP_FROM_NAME);
    $mail->addAddress($destinatario);
    $mail->isHTML(true);
    $mail->Subject = $assunto;
    $mail->Body = $corpoHtml;
    $mail->AltBody = $corpoTexto ?? trim(html_entity_decode(
        strip_tags($corpoHtml),
        ENT_QUOTES | ENT_HTML5,
        'UTF-8'
    ));

    try {
        return $mail->send();
    } catch (PHPMailer\PHPMailer\Exception $exception) {
        throw new RuntimeException('Email delivery failed: ' . $exception->getMessage(), 0, $exception);
    }
}
