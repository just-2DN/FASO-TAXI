<?php
declare(strict_types=1);

function app_csrf_token(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function app_verify_csrf(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    $sent = $_POST['csrf_token'] ?? null;
    $stored = $_SESSION['csrf_token'] ?? null;

    if (!is_string($sent) || !is_string($stored) || $sent === '' || !hash_equals($stored, $sent)) {
        http_response_code(419);
        exit('Requête expirée. Rechargez la page puis réessayez.');
    }
}
