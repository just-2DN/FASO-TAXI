<?php
$pdo = new PDO(
  "mysql:host=localhost;port=3306;dbname=faso_taxi;charset=utf8mb4",
  "root", "",
  [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);