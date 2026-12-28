<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
    ]);
    session_start();
}

function utilizadorLogado(): bool
{
    return !empty($_SESSION['user_id']);
}

function exigirLogin(): void
{
    if (!utilizadorLogado()) {
        header('Location: login.php');
        exit;
    }
}

function fazerLogin(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id']     = (int) $user['id'];
    $_SESSION['user_nome']   = $user['nome'];
    $_SESSION['user_perfil'] = $user['perfil'];
}

function fazerLogout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}