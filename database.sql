-- FASO-TAXI — schéma de référence validé depuis l'export phpMyAdmin du 31/12/2026.
-- MySQL 8.0+ / InnoDB / utf8mb4.
-- Ce fichier installe une base neuve. CREATE TABLE IF NOT EXISTS ne migre PAS
-- une table existante dont la structure serait différente.
-- Aucune instruction DROP, TRUNCATE ou suppression de données n'est exécutée.

CREATE DATABASE IF NOT EXISTS faso_taxi
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE faso_taxi;

SET NAMES utf8mb4;
SET time_zone = '+00:00';

CREATE TABLE IF NOT EXISTS utilisateurs (
  id_utilisateur INT NOT NULL AUTO_INCREMENT,
  nom VARCHAR(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  prenom VARCHAR(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  telephone VARCHAR(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  email VARCHAR(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  mot_de_passe VARCHAR(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  role ENUM('client','chauffeur','livreur','administrateur','administrateur_secours') COLLATE utf8mb4_unicode_ci NOT NULL,
  statut ENUM('actif','inactif','bloque') COLLATE utf8mb4_unicode_ci DEFAULT 'actif',
  date_inscription DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_utilisateur),
  UNIQUE KEY telephone (telephone),
  UNIQUE KEY email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vehicules (
  id_vehicule INT NOT NULL AUTO_INCREMENT,
  immatriculation VARCHAR(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  marque VARCHAR(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  modele VARCHAR(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  nombre_places INT NOT NULL,
  statut ENUM('disponible','affecte','maintenance','hors_service') COLLATE utf8mb4_unicode_ci DEFAULT 'disponible',
  PRIMARY KEY (id_vehicule),
  UNIQUE KEY immatriculation (immatriculation)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chauffeurs (
  id_chauffeur INT NOT NULL AUTO_INCREMENT,
  id_utilisateur INT NOT NULL,
  numero_permis VARCHAR(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  date_validite_permis DATE DEFAULT NULL,
  statut_disponibilite ENUM('disponible','occupe','indisponible') COLLATE utf8mb4_unicode_ci DEFAULT 'indisponible',
  PRIMARY KEY (id_chauffeur),
  UNIQUE KEY id_utilisateur (id_utilisateur),
  UNIQUE KEY numero_permis (numero_permis),
  CONSTRAINT chauffeurs_ibfk_1 FOREIGN KEY (id_utilisateur)
    REFERENCES utilisateurs (id_utilisateur) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS commandes (
  id_commande INT NOT NULL AUTO_INCREMENT,
  id_client INT NOT NULL,
  id_chauffeur INT DEFAULT NULL,
  type_service ENUM('taxi','colis') COLLATE utf8mb4_unicode_ci NOT NULL,
  date_creation DATETIME DEFAULT CURRENT_TIMESTAMP,
  date_reservation DATETIME DEFAULT NULL,
  montant_estime DECIMAL(12,0) NOT NULL,
  montant_final DECIMAL(12,0) DEFAULT NULL,
  statut ENUM('en_attente_paiement','en_attente_validation','acceptee','en_cours','terminee','annulee','refusee') COLLATE utf8mb4_unicode_ci DEFAULT 'en_attente_paiement',
  PRIMARY KEY (id_commande),
  KEY id_client (id_client),
  KEY id_chauffeur (id_chauffeur),
  CONSTRAINT commandes_ibfk_1 FOREIGN KEY (id_client)
    REFERENCES utilisateurs (id_utilisateur),
  CONSTRAINT commandes_ibfk_2 FOREIGN KEY (id_chauffeur)
    REFERENCES utilisateurs (id_utilisateur)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS affectations_vehicules (
  id_affectation INT NOT NULL AUTO_INCREMENT,
  id_chauffeur INT NOT NULL,
  id_vehicule INT NOT NULL,
  date_debut DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_fin DATETIME DEFAULT NULL,
  statut ENUM('active','terminee') COLLATE utf8mb4_unicode_ci DEFAULT 'active',
  PRIMARY KEY (id_affectation),
  KEY id_chauffeur (id_chauffeur),
  KEY id_vehicule (id_vehicule),
  CONSTRAINT affectations_vehicules_ibfk_1 FOREIGN KEY (id_chauffeur)
    REFERENCES chauffeurs (id_chauffeur),
  CONSTRAINT affectations_vehicules_ibfk_2 FOREIGN KEY (id_vehicule)
    REFERENCES vehicules (id_vehicule)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS courses_taxi (
  id_course INT NOT NULL AUTO_INCREMENT,
  id_commande INT NOT NULL,
  lieu_depart VARCHAR(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  destination VARCHAR(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  nombre_passagers INT NOT NULL DEFAULT 1,
  PRIMARY KEY (id_course),
  UNIQUE KEY id_commande (id_commande),
  CONSTRAINT courses_taxi_ibfk_1 FOREIGN KEY (id_commande)
    REFERENCES commandes (id_commande)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS colis (
  id_colis INT NOT NULL AUTO_INCREMENT,
  id_commande INT NOT NULL,
  nom_expediteur VARCHAR(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  telephone_expediteur VARCHAR(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  nom_destinataire VARCHAR(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  telephone_destinataire VARCHAR(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  adresse_recuperation VARCHAR(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  adresse_livraison VARCHAR(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  description TEXT COLLATE utf8mb4_unicode_ci NOT NULL,
  PRIMARY KEY (id_colis),
  UNIQUE KEY id_commande (id_commande),
  CONSTRAINT colis_ibfk_1 FOREIGN KEY (id_commande)
    REFERENCES commandes (id_commande)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS incidents (
  id_incident INT NOT NULL AUTO_INCREMENT,
  id_commande INT NOT NULL,
  id_chauffeur INT NOT NULL,
  type_incident ENUM('panne','accident','embouteillage','autre') COLLATE utf8mb4_unicode_ci NOT NULL,
  description TEXT COLLATE utf8mb4_unicode_ci,
  date_signalement DATETIME DEFAULT CURRENT_TIMESTAMP,
  statut ENUM('en_attente','en_traitement','traite') COLLATE utf8mb4_unicode_ci DEFAULT 'en_attente',
  PRIMARY KEY (id_incident),
  KEY id_commande (id_commande),
  KEY id_chauffeur (id_chauffeur),
  CONSTRAINT incidents_ibfk_1 FOREIGN KEY (id_commande)
    REFERENCES commandes (id_commande),
  CONSTRAINT incidents_ibfk_2 FOREIGN KEY (id_chauffeur)
    REFERENCES utilisateurs (id_utilisateur)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notifications (
  id_notification INT NOT NULL AUTO_INCREMENT,
  id_utilisateur INT NOT NULL,
  id_commande INT DEFAULT NULL,
  message TEXT COLLATE utf8mb4_unicode_ci NOT NULL,
  statut ENUM('non_lue','lue') COLLATE utf8mb4_unicode_ci DEFAULT 'non_lue',
  date_creation DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_notification),
  KEY id_utilisateur (id_utilisateur),
  KEY id_commande (id_commande),
  CONSTRAINT notifications_ibfk_1 FOREIGN KEY (id_utilisateur)
    REFERENCES utilisateurs (id_utilisateur),
  CONSTRAINT notifications_ibfk_2 FOREIGN KEY (id_commande)
    REFERENCES commandes (id_commande)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS paiements (
  id_paiement INT NOT NULL AUTO_INCREMENT,
  id_commande INT NOT NULL,
  id_administrateur_validation INT DEFAULT NULL,
  montant DECIMAL(12,0) NOT NULL,
  type_paiement ENUM('acompte','solde','total') COLLATE utf8mb4_unicode_ci NOT NULL,
  mode_paiement VARCHAR(50) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'mobile_money',
  reference_transaction VARCHAR(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  statut_paiement ENUM('en_attente','valide','rejete') COLLATE utf8mb4_unicode_ci DEFAULT 'en_attente',
  date_paiement DATETIME DEFAULT CURRENT_TIMESTAMP,
  date_validation DATETIME DEFAULT NULL,
  PRIMARY KEY (id_paiement),
  KEY id_commande (id_commande),
  KEY id_administrateur_validation (id_administrateur_validation),
  CONSTRAINT paiements_ibfk_1 FOREIGN KEY (id_commande)
    REFERENCES commandes (id_commande),
  CONSTRAINT paiements_ibfk_2 FOREIGN KEY (id_administrateur_validation)
    REFERENCES utilisateurs (id_utilisateur)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tarifs (
  id_tarif INT NOT NULL AUTO_INCREMENT,
  type_service ENUM('taxi','colis') COLLATE utf8mb4_unicode_ci NOT NULL,
  prix_base DECIMAL(12,0) NOT NULL,
  prix_par_km DECIMAL(12,0) DEFAULT '0',
  description VARCHAR(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  date_debut DATE NOT NULL,
  date_fin DATE DEFAULT NULL,
  statut ENUM('actif','inactif') COLLATE utf8mb4_unicode_ci DEFAULT 'actif',
  PRIMARY KEY (id_tarif)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Contrat réel : commandes.id_chauffeur est l'identifiant du compte utilisateur.
-- affectations_vehicules.id_chauffeur est l'identifiant du profil chauffeurs.
-- Le schéma fourni ne contient ni commandes.id_tarif, ni commandes.id_vehicule,
-- ni colis.id_livreur : les modules ne doivent pas les interroger.
