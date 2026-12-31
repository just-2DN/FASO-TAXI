<?php
declare(strict_types=1);

/**
 * Connexion PDO FASO-TAXI.
 * Les variables d'environnement sont prioritaires pour éviter de versionner
 * des identifiants de production. Les valeurs par défaut servent uniquement
 * au WAMP local.
 */
$host = getenv('FASO_TAXI_DB_HOST') ?: '127.0.0.1';
$port = getenv('FASO_TAXI_DB_PORT') ?: '3306';
$database = getenv('FASO_TAXI_DB_NAME') ?: 'faso_taxi';
$username = getenv('FASO_TAXI_DB_USER') ?: 'root';
$password = getenv('FASO_TAXI_DB_PASSWORD');
if ($password === false) {
    $password = '';
}

$dsn = sprintf(
    'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
    $host,
    $port,
    $database
);

$pdo = new PDO($dsn, $username, $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
