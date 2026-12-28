CREATE DATABASE faso_taxi CHARACTER SET utf8mb4;
USE faso_taxi;

CREATE TABLE utilisateur (
  id_utilisateur INT AUTO_INCREMENT PRIMARY KEY,
  nom VARCHAR(50) NOT NULL,
  prenom VARCHAR(80) NOT NULL,
  tel VARCHAR(20) NOT NULL UNIQUE,
  email VARCHAR(100) NULL UNIQUE,
  mot_de_passe VARCHAR(255) NOT NULL,
  role ENUM('client','chauffeur','livreur','admin') NOT NULL DEFAULT 'client',
  date_inscription DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;