<?php
declare(strict_types=1);

// Valeurs par défaut adaptées à Wamp local. En production, définir les variables
// d'environnement DB_HOST, DB_NAME, DB_USER et DB_PASSWORD.
$host = getenv('DB_HOST') ?: 'localhost';
$dbname = getenv('DB_NAME') ?: 'faso_taxi';
$username = getenv('DB_USER') ?: 'root';
$password = getenv('DB_PASSWORD') !== false ? (string) getenv('DB_PASSWORD') : '';

try {
    $pdo = new PDO(
        "mysql:host={$host};dbname={$dbname};charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $exception) {
    error_log('Connexion à la base FASO-TAXI impossible : ' . $exception->getMessage());
    http_response_code(500);
    exit('Connexion à la base de données impossible.');
}
