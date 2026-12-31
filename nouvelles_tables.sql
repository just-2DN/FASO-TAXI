USE faso_taxi;

CREATE TABLE IF NOT EXISTS commande (
  id_commande INT AUTO_INCREMENT PRIMARY KEY,
  id_utilisateur INT NOT NULL,
  id_chauffeur INT NULL,
  id_vehicule INT NULL,
  date_creation DATETIME NOT NULL,
  date_souhaitee DATETIME NULL,
  montant_estime INT NULL,
  montant_final INT NULL,
  FOREIGN KEY (id_utilisateur) REFERENCES utilisateur(id_utilisateur),
  FOREIGN KEY (id_chauffeur) REFERENCES utilisateur(id_utilisateur) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS course_taxi (
  id_commande INT PRIMARY KEY,
  localite_depart VARCHAR(150) NOT NULL,
  destination VARCHAR(150) NOT NULL,
  nombre_passagers INT NOT NULL,
  statut_course ENUM('en_attente','acceptee','refusee','en_cours','terminee') NOT NULL DEFAULT 'en_attente',
  FOREIGN KEY (id_commande) REFERENCES commande(id_commande) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS colis (
  id_commande INT PRIMARY KEY,
  id_livreur INT NULL,
  localite_retrait VARCHAR(150) NOT NULL,
  destination VARCHAR(150) NOT NULL,
  nom_destinataire VARCHAR(100) NOT NULL,
  Tel_destinataire VARCHAR(20) NOT NULL,
  Description TEXT NOT NULL,
  statu_colis ENUM('en_attente','acceptee','refusee','en_cours','terminee') NOT NULL DEFAULT 'en_attente',
  FOREIGN KEY (id_commande) REFERENCES commande(id_commande) ON DELETE CASCADE,
  FOREIGN KEY (id_livreur) REFERENCES utilisateur(id_utilisateur) ON DELETE SET NULL
) ENGINE=InnoDB;
