<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
if (empty($_SESSION['id']) || !in_array(($_SESSION['role'] ?? ''), ['administrateur', 'administrateur_secours'], true)) {
    http_response_code(403);
    exit('Accès réservé aux administrateurs.');
}

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/vehicle_repository.php';
require_once dirname(__DIR__) . '/includes/vehicle_validator.php';
require_once dirname(__DIR__) . '/includes/vehicle_service.php';
require_once dirname(__DIR__) . '/includes/assignment_repository.php';
require_once dirname(__DIR__) . '/includes/assignment_validator.php';
require_once dirname(__DIR__) . '/includes/assignment_service.php';
require_once dirname(__DIR__) . '/includes/tariff_repository.php';
require_once dirname(__DIR__) . '/includes/tariff_validator.php';
require_once dirname(__DIR__) . '/includes/tariff_service.php';
require_once dirname(__DIR__) . '/includes/payment_repository.php';
require_once dirname(__DIR__) . '/includes/payment_validator.php';
require_once dirname(__DIR__) . '/includes/payment_service.php';

$vehicleService = new VehicleService(new VehicleRepository($pdo), new VehicleValidator());
$assignmentService = new AssignmentService(new AssignmentRepository($pdo), new AssignmentValidator());
$tariffService = new TariffService(new TariffRepository($pdo), new TariffValidator());
$paymentService = new PaymentService(new PaymentRepository($pdo), new PaymentValidator());

function h(mixed $value): string {
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function admin_csrf_token(): string {
    if (empty($_SESSION['admin_csrf'])) {
        $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['admin_csrf'];
}
function admin_verify_csrf(): void {
    $sent = $_POST['csrf_token'] ?? null;
    $stored = $_SESSION['admin_csrf'] ?? null;
    if (!is_string($sent) || !is_string($stored) || $sent === '' || !hash_equals($stored, $sent)) {
        http_response_code(419);
        exit('Session expirée. Rechargez la page puis réessayez.');
    }
}
function admin_flash(string $message, string $type = 'success'): void {
    $_SESSION['admin_flash'] = ['message' => $message, 'type' => $type];
}
function admin_flash_exception(Throwable $exception, string $fallback): void {
    error_log(sprintf(
        '[FASO-TAXI admin] %s in %s:%d',
        $exception->getMessage(),
        $exception->getFile(),
        $exception->getLine()
    ));

    if ($exception instanceof PDOException) {
        admin_flash($fallback . ' Les détails ont été enregistrés dans le journal serveur.', 'error');
        return;
    }

    if (method_exists($exception, 'getErrors')) {
        $errors = $exception->getErrors();
        if (is_array($errors) && $errors !== []) {
            admin_flash(implode(' ', array_map('strval', $errors)), 'error');
            return;
        }
    }

    admin_flash($exception->getMessage() !== '' ? $exception->getMessage() : $fallback, 'error');
}
function admin_layout_start(string $title): void {
    $flash = $_SESSION['admin_flash'] ?? null;
    unset($_SESSION['admin_flash']);
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<title>' . h($title) . ' · FASO-TAXI</title><link rel="stylesheet" href="assets/admin.css"></head><body>';
    echo '<aside class="sidebar"><a class="brand" href="index.php">FASO-TAXI <small>Administration</small></a>';
    echo '<nav><a href="index.php">Tableau de bord</a><a href="utilisateurs.php">Utilisateurs</a><a href="chauffeurs.php">Chauffeurs</a><a href="vehicules.php">Véhicules</a><a href="affectations.php">Affectations</a><a href="tarifs.php">Tarifs</a><a href="paiements.php">Paiements</a></nav></aside>';
    echo '<main class="main"><header><span>Espace administrateur</span><a href="../index.php">Retour au site</a></header><h1>' . h($title) . '</h1>';
    if ($flash) echo '<p class="flash ' . h($flash['type']) . '">' . h($flash['message']) . '</p>';
}
function admin_layout_end(): void { echo '</main></body></html>'; }
