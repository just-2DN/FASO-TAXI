-- Schéma commun FASO-TAXI (authentification + modules métier + administration)
-- MySQL 8.x / InnoDB / utf8mb4
-- La table utilisateur conserve exactement les colonnes attendues par connexion.php
-- et admin/utilisateurs.php (id_utilisateur, nom, prenom, tel, email, mot_de_passe, role).
-- Le script est additif : CREATE DATABASE/TABLE IF NOT EXISTS, aucun DROP ni DELETE.
-- Les commandes ne référencent pas encore id_tarif : le mode d'application et d'historisation
-- d'un tarif par commande doit être validé avec les membres responsables des réservations.

CREATE DATABASE IF NOT EXISTS faso_taxi
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE faso_taxi;

CREATE TABLE IF NOT EXISTS utilisateur (
  id_utilisateur INT AUTO_INCREMENT PRIMARY KEY,
  nom VARCHAR(50) NOT NULL,
  prenom VARCHAR(80) NOT NULL,
  tel VARCHAR(20) NOT NULL UNIQUE,
  email VARCHAR(100) NULL UNIQUE,
  mot_de_passe VARCHAR(255) NOT NULL,
  role ENUM('client','chauffeur','livreur','admin') NOT NULL DEFAULT 'client',
  date_inscription DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS chauffeurs (
  id_chauffeur INT AUTO_INCREMENT PRIMARY KEY,
  id_utilisateur INT NOT NULL UNIQUE,
  numero_permis VARCHAR(50) NOT NULL UNIQUE,
  date_validite_permis DATE NULL,
  statut_disponibilite ENUM('disponible','indisponible') NOT NULL DEFAULT 'disponible',
  CONSTRAINT fk_chauffeurs_utilisateur
    FOREIGN KEY (id_utilisateur) REFERENCES utilisateur(id_utilisateur)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS vehicules (
  id_vehicule INT AUTO_INCREMENT PRIMARY KEY,
  immatriculation VARCHAR(30) NOT NULL UNIQUE,
  marque VARCHAR(100) NOT NULL,
  modele VARCHAR(100) NOT NULL,
  nombre_places SMALLINT NOT NULL,
  statut ENUM('disponible','affecte','maintenance','hors_service') NOT NULL DEFAULT 'disponible',
  CONSTRAINT chk_vehicules_nombre_places CHECK (nombre_places > 0)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS affectations_vehicules (
  id_affectation INT AUTO_INCREMENT PRIMARY KEY,
  id_chauffeur INT NOT NULL,
  id_vehicule INT NOT NULL,
  date_debut DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_fin DATETIME NULL,
  statut ENUM('active','terminee') NOT NULL DEFAULT 'active',
  CONSTRAINT fk_affectations_chauffeur
    FOREIGN KEY (id_chauffeur) REFERENCES chauffeurs(id_chauffeur)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_affectations_vehicule
    FOREIGN KEY (id_vehicule) REFERENCES vehicules(id_vehicule)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_affectations_vehicule_statut (id_vehicule, statut),
  INDEX idx_affectations_chauffeur_statut (id_chauffeur, statut),
  INDEX idx_affectations_dates (date_debut, date_fin)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS commandes (
  id_commande INT AUTO_INCREMENT PRIMARY KEY,
  id_utilisateur INT NOT NULL,
  id_chauffeur INT NULL,
  id_vehicule INT NULL,
  type_service ENUM('taxi','colis') NOT NULL,
  date_creation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_reservation DATETIME NULL,
  date_souhaitee DATETIME NULL,
  montant_estime DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  montant_final DECIMAL(12,2) NULL,
  statut VARCHAR(30) NOT NULL DEFAULT 'en_attente',
  CONSTRAINT fk_commandes_utilisateur
    FOREIGN KEY (id_utilisateur) REFERENCES utilisateur(id_utilisateur)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_commandes_chauffeur
    FOREIGN KEY (id_chauffeur) REFERENCES chauffeurs(id_chauffeur)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_commandes_vehicule
    FOREIGN KEY (id_vehicule) REFERENCES vehicules(id_vehicule)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT chk_commandes_montants CHECK (montant_estime >= 0 AND (montant_final IS NULL OR montant_final >= 0)),
  INDEX idx_commandes_client_date (id_utilisateur, date_creation),
  INDEX idx_commandes_statut_date (statut, date_creation),
  INDEX idx_commandes_service (type_service)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS course_taxi (
  id_commande INT PRIMARY KEY,
  localite_depart VARCHAR(150) NOT NULL,
  destination VARCHAR(150) NOT NULL,
  nombre_passagers TINYINT NOT NULL,
  statut_course ENUM('en_attente','acceptee','refusee','en_cours','terminee') NOT NULL DEFAULT 'en_attente',
  CONSTRAINT fk_course_taxi_commande
    FOREIGN KEY (id_commande) REFERENCES commandes(id_commande)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT chk_course_taxi_passagers CHECK (nombre_passagers > 0)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS colis (
  id_commande INT PRIMARY KEY,
  localite_depart VARCHAR(150) NOT NULL,
  destination VARCHAR(150) NOT NULL,
  nom_destinataire VARCHAR(120) NOT NULL,
  telephone_destinataire VARCHAR(20) NOT NULL,
  description TEXT NULL,
  CONSTRAINT fk_colis_commande
    FOREIGN KEY (id_commande) REFERENCES commandes(id_commande)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tarifs (
  id_tarif INT AUTO_INCREMENT PRIMARY KEY,
  type_service ENUM('taxi','colis') NOT NULL,
  prix_base DECIMAL(12,2) NOT NULL,
  prix_par_km DECIMAL(12,2) NULL,
  description VARCHAR(500) NULL,
  date_debut DATE NOT NULL,
  date_fin DATE NULL,
  statut ENUM('actif','inactif') NOT NULL DEFAULT 'actif',
  CONSTRAINT chk_tarifs_prix CHECK (prix_base >= 0 AND (prix_par_km IS NULL OR prix_par_km >= 0)),
  CONSTRAINT chk_tarifs_dates CHECK (date_fin IS NULL OR date_fin >= date_debut),
  INDEX idx_tarifs_service_statut_dates (type_service, statut, date_debut, date_fin)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS paiements (
  id_paiement INT AUTO_INCREMENT PRIMARY KEY,
  id_commande INT NOT NULL,
  id_administrateur_validation INT NULL,
  montant DECIMAL(12,2) NOT NULL,
  type_paiement ENUM('acompte','solde','total') NOT NULL,
  mode_paiement VARCHAR(40) NOT NULL,
  statut_paiement ENUM('en_attente','valide','rejete') NOT NULL DEFAULT 'en_attente',
  date_paiement DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_validation DATETIME NULL,
  reference_transaction VARCHAR(120) NULL,
  CONSTRAINT fk_paiements_commande
    FOREIGN KEY (id_commande) REFERENCES commandes(id_commande)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_paiements_administrateur
    FOREIGN KEY (id_administrateur_validation) REFERENCES utilisateur(id_utilisateur)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT chk_paiements_montant CHECK (montant > 0),
  INDEX idx_paiements_commande_date (id_commande, date_paiement),
  INDEX idx_paiements_statut_date (statut_paiement, date_paiement),
  INDEX idx_paiements_reference (reference_transaction)
) ENGINE=InnoDB;
