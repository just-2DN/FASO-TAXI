# Espace d'administration — FASO-TAXI

## Accès

L'espace /admin/ est réservé aux rôles administrateur et administrateur_secours. Il réutilise la session commune :
- $_SESSION['id'] : identifiant utilisateurs.id_utilisateur ;
- $_SESSION['role'] : rôle du compte.

## Pages

- index.php : indicateurs du parc, des affectations, commandes et paiements ;
- utilisateurs.php : changement du rôle fonctionnel et du statut des comptes non administrateurs ;
- chauffeurs.php : informations du permis et disponibilité du profil chauffeur ;
- vehicules.php : parc de véhicules ;
- affectations.php : affectation d'un véhicule à un profil chauffeur ;
- tarifs.php : périodes et prix ;
- paiements.php : validation ou rejet des déclarations.

## Schéma à respecter

Les tables sont au pluriel : utilisateurs, commandes, courses_taxi, chauffeurs, vehicules, affectations_vehicules, colis, tarifs, paiements, incidents, notifications.

Les colonnes sont celles de l'export phpMyAdmin du 31/12/2026. En particulier :
- commandes.id_chauffeur est un identifiant de compte utilisateur ;
- affectations_vehicules.id_chauffeur est un identifiant de profil chauffeurs ;
- commandes ne possède pas id_tarif ni id_vehicule ;
- colis ne possède pas id_livreur ; le compte livreur est mémorisé dans commandes.id_chauffeur.

Ces identifiants et relations ne sont pas interchangeables. Les détails sont dans database/README.md.

## Profil chauffeur et affectations

Un compte doit exister dans utilisateurs avec le rôle chauffeur. Un profil dans chauffeurs conserve le numéro et la date de validité du permis. Une affectation exige un véhicule disponible, un permis valide et un profil dont la disponibilité est disponible. La création passe le chauffeur à occupe ; la fin de sa dernière affectation le libère, sauf s'il a été rendu indisponible par l'administration.

## Sécurité

- Rôle administrateur vérifié côté serveur.
- Jeton CSRF sur les formulaires de modification.
- Identifiant administrateur lu depuis la session.
- Requêtes préparées et échappement HTML.
- Erreurs SQL détaillées journalisées côté serveur, pas exposées à l'écran.

## Base de données et tests

database.sql initialise une base neuve. Il ne migre pas automatiquement une base existante. Le parcours d'intégration utilise exclusivement la base faso_taxi_test et supprime ses données temporaires. Ne jamais l'exécuter sur la base réelle faso_taxi.
