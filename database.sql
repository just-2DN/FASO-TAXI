-- Schéma FASO-TAXI compatible avec les modules des membres 1, 2, 3 et 4.
-- MySQL 8.x / InnoDB / utf8mb4.
-- Conventions communes conservées : utilisateur, commande (singulier), course_taxi,
-- colis.localite_retrait / Tel_destinataire / Description.
-- Les anciennes colonnes de statut sont conservées pendant la migration :
-- aucune donnée historique n'est supprimée automatiquement. Les lignes
-- ambiguës ou incomplètes doivent être contrôlées avant toute migration manuelle.

CREATE DATABASE IF NOT EXISTS faso_taxi
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE faso_taxi;

CREATE TABLE IF NOT EXISTS utilisateur (
  id_utilisateur INT AUTO_INCREMENT PRIMARY KEY,
  nom VARCHAR(50) NOT NULL,
  prenom VARCHAR(80) NOT NULL,
  tel VARCHAR(20) NOT NULL UNIQUE,
  email VARCHAR(100) NULL UNIQUE,
  mot_de_passe VARCHAR(255) NOT NULL,
  role ENUM('client','chauffeur','livreur','admin') NOT NULL DEFAULT 'client',
  date_inscription DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Profil administratif complémentaire d'un compte chauffeur existant.
-- id_chauffeur est l'identifiant du profil ; id_utilisateur reste l'identifiant
-- de connexion utilisé par les autres modules.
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

-- Table commune au singulier : les pages de réservation et les espaces chauffeur/livreur
-- des autres membres utilisent explicitement "commande".
CREATE TABLE IF NOT EXISTS commande (
  id_commande INT AUTO_INCREMENT PRIMARY KEY,
  id_utilisateur INT NOT NULL,
  id_chauffeur INT NULL,
  id_vehicule INT NULL,
  id_tarif INT NULL,
  type_service ENUM('taxi','colis') NOT NULL,
  date_creation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_reservation DATETIME NULL,
  date_souhaitee DATETIME NULL,
  montant_estime DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  montant_final DECIMAL(12,2) NULL,
  statut VARCHAR(30) NOT NULL DEFAULT 'en_attente',
  CONSTRAINT fk_commande_utilisateur
    FOREIGN KEY (id_utilisateur) REFERENCES utilisateur(id_utilisateur)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  -- Dans le module commun, id_chauffeur contient l'id_utilisateur du chauffeur.
  CONSTRAINT fk_commande_chauffeur
    FOREIGN KEY (id_chauffeur) REFERENCES utilisateur(id_utilisateur)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_commande_vehicule
    FOREIGN KEY (id_vehicule) REFERENCES vehicules(id_vehicule)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT chk_commande_montants
    CHECK (montant_estime >= 0 AND (montant_final IS NULL OR montant_final >= 0)),
  INDEX idx_commande_client_date (id_utilisateur, date_creation),
  INDEX idx_commande_statut_date (statut, date_creation),
  INDEX idx_commande_service (type_service)
) ENGINE=InnoDB;

SET @migration_sql = IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'commande' AND COLUMN_NAME = 'id_tarif') = 0,
  'ALTER TABLE commande ADD COLUMN id_tarif INT NULL AFTER id_vehicule',
  'SELECT 1'
);
PREPARE migration_stmt FROM @migration_sql; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;

-- Compatibilité avec les anciennes installations.
SET @migration_sql = IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'commande' AND COLUMN_NAME = 'type_service') = 0,
  'ALTER TABLE commande ADD COLUMN type_service ENUM(''taxi'',''colis'') NULL AFTER id_vehicule',
  'SELECT 1'
);
PREPARE migration_stmt FROM @migration_sql; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;

SET @migration_sql = IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'commande' AND COLUMN_NAME = 'date_reservation') = 0,
  'ALTER TABLE commande ADD COLUMN date_reservation DATETIME NULL AFTER date_creation',
  'SELECT 1'
);
PREPARE migration_stmt FROM @migration_sql; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;

SET @migration_sql = IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'commande' AND COLUMN_NAME = 'statut') = 0,
  'ALTER TABLE commande ADD COLUMN statut VARCHAR(30) NOT NULL DEFAULT ''en_attente'' AFTER montant_final',
  'SELECT 1'
);
PREPARE migration_stmt FROM @migration_sql; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;

-- Sur les bases déjà créées par les autres membres, id_vehicule existe
-- mais peut ne pas encore être protégé par une clé étrangère.
-- On ajoute la relation uniquement si aucune FK équivalente n'existe déjà.
SET @migration_sql = IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
   WHERE TABLE_SCHEMA = DATABASE()
     AND TABLE_NAME = 'commande'
     AND COLUMN_NAME = 'id_vehicule'
     AND REFERENCED_TABLE_NAME = 'vehicules'
     AND REFERENCED_COLUMN_NAME = 'id_vehicule') = 0,
  'ALTER TABLE commande ADD CONSTRAINT fk_commande_vehicule FOREIGN KEY (id_vehicule) REFERENCES vehicules(id_vehicule) ON UPDATE CASCADE ON DELETE SET NULL',
  'SELECT 1'
);
PREPARE migration_stmt FROM @migration_sql; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;

CREATE TABLE IF NOT EXISTS course_taxi (
  id_commande INT PRIMARY KEY,
  localite_depart VARCHAR(150) NOT NULL,
  destination VARCHAR(150) NOT NULL,
  nombre_passagers INT NOT NULL,
  CONSTRAINT fk_course_taxi_commande
    FOREIGN KEY (id_commande) REFERENCES commande(id_commande)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT chk_course_taxi_passagers CHECK (nombre_passagers > 0)
) ENGINE=InnoDB;

-- Les transitions de colis utilisent commande.statut comme source unique.
CREATE TABLE IF NOT EXISTS colis (
  id_commande INT PRIMARY KEY,
  id_livreur INT NULL,
  localite_retrait VARCHAR(150) NOT NULL,
  destination VARCHAR(150) NOT NULL,
  nom_destinataire VARCHAR(100) NOT NULL,
  Tel_destinataire VARCHAR(20) NOT NULL,
  Description TEXT NOT NULL,
  CONSTRAINT fk_colis_commande
    FOREIGN KEY (id_commande) REFERENCES commande(id_commande)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_colis_livreur
    FOREIGN KEY (id_livreur) REFERENCES utilisateur(id_utilisateur)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

-- Migration prudente des anciennes commandes.
-- On ne renseigne le type que lorsqu'une seule table enfant identifie le service.
-- Les commandes sans enfant ou présentes dans les deux tables restent inchangées
-- pour une vérification manuelle : aucune supposition ni perte de données.
UPDATE commande c
INNER JOIN course_taxi t ON t.id_commande = c.id_commande
LEFT JOIN colis k ON k.id_commande = c.id_commande
SET c.type_service = 'taxi'
WHERE c.type_service IS NULL AND k.id_commande IS NULL;

UPDATE commande c
INNER JOIN colis k ON k.id_commande = c.id_commande
LEFT JOIN course_taxi t ON t.id_commande = c.id_commande
SET c.type_service = 'colis'
WHERE c.type_service IS NULL AND t.id_commande IS NULL;

-- Migration des statuts uniquement pour les commandes dont le service est
-- identifié sans ambiguïté. Les colonnes historiques restent présentes comme
-- sauvegarde jusqu'à validation manuelle de toutes les données existantes.
SET @migration_sql = IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'course_taxi' AND COLUMN_NAME = 'statut_course') > 0,
  'UPDATE commande c INNER JOIN course_taxi t ON t.id_commande = c.id_commande LEFT JOIN colis k ON k.id_commande = c.id_commande SET c.statut = t.statut_course WHERE c.type_service = ''taxi'' AND k.id_commande IS NULL AND t.statut_course IS NOT NULL',
  'SELECT 1'
);
PREPARE migration_stmt FROM @migration_sql; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;

SET @migration_sql = IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'colis' AND COLUMN_NAME = 'statu_colis') > 0,
  'UPDATE commande c INNER JOIN colis k ON k.id_commande = c.id_commande LEFT JOIN course_taxi t ON t.id_commande = c.id_commande SET c.statut = k.statu_colis WHERE c.type_service = ''colis'' AND t.id_commande IS NULL AND k.statu_colis IS NOT NULL',
  'SELECT 1'
);
PREPARE migration_stmt FROM @migration_sql; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;

-- Contrôle à effectuer avant une éventuelle suppression manuelle des anciennes
-- colonnes : toutes les commandes doivent avoir un type et un statut cohérents.
-- Voir database/README.md pour les requêtes de diagnostic.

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

SET @migration_sql = IF(
  (SELECT COUNT(*) FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'commande'
     AND COLUMN_NAME = 'id_tarif' AND REFERENCED_TABLE_NAME = 'tarifs') = 0,
  'ALTER TABLE commande ADD CONSTRAINT fk_commande_tarif FOREIGN KEY (id_tarif) REFERENCES tarifs(id_tarif) ON UPDATE CASCADE ON DELETE SET NULL',
  'SELECT 1'
);
PREPARE migration_stmt FROM @migration_sql; EXECUTE migration_stmt; DEALLOCATE PREPARE migration_stmt;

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
    FOREIGN KEY (id_commande) REFERENCES commande(id_commande)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_paiements_administrateur
    FOREIGN KEY (id_administrateur_validation) REFERENCES utilisateur(id_utilisateur)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT chk_paiements_montant CHECK (montant > 0),
  INDEX idx_paiements_commande_date (id_commande, date_paiement),
  INDEX idx_paiements_statut_date (statut_paiement, date_paiement),
  INDEX idx_paiements_reference (reference_transaction)
) ENGINE=InnoDB;
