<?php
declare(strict_types=1);

function csrf_token(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE && !session_start()) {
        throw new RuntimeException('Unable to start the session for CSRF protection.');
    }

    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_validate(string $token): bool
{
    if (session_status() !== PHP_SESSION_ACTIVE && !session_start()) {
        throw new RuntimeException('Unable to start the session for CSRF protection.');
    }

    return isset($_SESSION['csrf_token'])
        && is_string($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function rate_limit(
    PDO $pdo,
    string $action,
    int $maxAttempts = 5,
    int $windowSeconds = 900,
    ?string $email = null
): bool {
    if ($action === '' || strlen($action) > 40) {
        throw new InvalidArgumentException('Rate-limit action must contain 1 to 40 characters.');
    }
    if ($maxAttempts < 1 || $windowSeconds < 1) {
        throw new InvalidArgumentException('Rate-limit values must be positive integers.');
    }
    if ($email !== null && strlen($email) > 190) {
        throw new InvalidArgumentException('Rate-limit email must not exceed 190 characters.');
    }

    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!filter_var($ip, FILTER_VALIDATE_IP)) {
        throw new RuntimeException('A valid client IP address is required for rate limiting.');
    }

    $count = $pdo->prepare(
        'SELECT COUNT(*) FROM tentativas_acesso
         WHERE ip = :ip AND acao = :acao
           AND criado_em >= (NOW() - INTERVAL ' . $windowSeconds . ' SECOND)'
    );
    $count->execute(['ip' => $ip, 'acao' => $action]);

    if ((int) $count->fetchColumn() >= $maxAttempts) {
        return false;
    }

    $insert = $pdo->prepare(
        'INSERT INTO tentativas_acesso (email, ip, acao) VALUES (:email, :ip, :acao)'
    );
    $insert->execute(['email' => $email, 'ip' => $ip, 'acao' => $action]);

    return true;
}
