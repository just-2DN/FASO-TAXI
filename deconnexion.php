<?php
session_start();
require_once "includes/security.php";
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  http_response_code(405);
  exit("Méthode non autorisée.");
}
app_verify_csrf();
$_SESSION = [];
session_destroy();
header("Location: connexion.php");
exit;