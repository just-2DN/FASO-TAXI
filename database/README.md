# Base de données FASO-TAXI

## Source de vérité

Le schéma de référence est le dump phpMyAdmin de la base réelle `faso_taxi`
fourni le 31 décembre 2026. Le fichier `database.sql` a été réaligné sur ce
schéma. Les noms et types ci-dessous sont contractuels.

Tables : `utilisateurs`, `commandes`, `chauffeurs`, `vehicules`,
`affectations_vehicules`, `courses_taxi`, `colis`, `tarifs`,
`paiements`, `incidents`, `notifications`.

## Relations importantes

- `commandes.id_client` → `utilisateurs.id_utilisateur`.
- `commandes.id_chauffeur` → `utilisateurs.id_utilisateur`. Cette colonne
  contient l'identifiant du compte chauffeur ou livreur.
- `chauffeurs.id_utilisateur` → `utilisateurs.id_utilisateur`.
- `affectations_vehicules.id_chauffeur` → `chauffeurs.id_chauffeur`.
- `affectations_vehicules.id_vehicule` → `vehicules.id_vehicule`.
- `courses_taxi.id_commande` → `commandes.id_commande`.
- `colis.id_commande` → `commandes.id_commande`.
- `paiements.id_commande` → `commandes.id_commande`.
- `paiements.id_administrateur_validation` → `utilisateurs.id_utilisateur`.

Attention : `commandes.id_chauffeur` et
`affectations_vehicules.id_chauffeur` ne représentent pas le même identifiant.
Le premier est un compte utilisateur ; le second est un profil de la table
`chauffeurs`.

## Limites structurelles confirmées

Le schéma réel ne contient pas :
- `commandes.id_tarif` : le tarif est utilisé pour calculer
  `commandes.montant_estime`, mais son identifiant n'est pas conservé ;
- `commandes.id_vehicule` : le véhicule actif est déterminé par
  `affectations_vehicules`, sans rattachement direct à une commande ;
- `colis.id_livreur` : le livreur affecté est enregistré dans
  `commandes.id_chauffeur`.

Ne pas écrire de requête vers ces colonnes absentes. Toute évolution qui les
ajouterait nécessiterait une décision d'équipe et une migration dédiée.

## Installation

1. Créer une base vide `faso_taxi` ou une base de test séparée.
2. Importer `database.sql` une seule fois.
3. Configurer les variables `FASO_TAXI_DB_HOST`,
   `FASO_TAXI_DB_PORT`, `FASO_TAXI_DB_NAME`, `FASO_TAXI_DB_USER` et
   `FASO_TAXI_DB_PASSWORD`.
4. En local WAMP, à défaut de variables, la connexion utilise
   `127.0.0.1:3306`, base `faso_taxi`, utilisateur `root` et mot de passe vide.

**Important :** `CREATE TABLE IF NOT EXISTS` ne transforme pas une table
existante. Le fichier `database.sql` sert à initialiser une base neuve ; il
ne doit pas être utilisé comme migration automatique d'une base déjà utilisée.
Pour une base existante, sauvegarder puis comparer la structure avant toute
migration manuelle. Aucun test automatisé ne doit être lancé sur la base réelle.

## Statuts de commande

Valeurs possibles :
- `en_attente_paiement`
- `en_attente_validation`
- `acceptee`
- `en_cours`
- `terminee`
- `annulee`
- `refusee`

Le paiement déclaré commence en attente. Lorsqu'un administrateur le valide,
une commande encore en `en_attente_paiement` passe à
`en_attente_validation`. Le chauffeur ou le livreur peut ensuite accepter la
commande. Les transitions de service restent dans `commandes.statut`.

## Paiements

- Valeurs de `paiements.statut_paiement` : `en_attente`, `valide`, `rejete`.
- Valeurs de `paiements.type_paiement` : `acompte`, `solde`, `total`.
- Référence de transaction : 100 caractères maximum.
- Taxi : acompte de 50 % (arrondi au franc supérieur), solde après la course.
- Colis : paiement total avant validation de la demande.
- Il s'agit d'une déclaration contrôlée manuellement, pas d'une intégration
  directe à une API Mobile Money.

## Tests

La base d'intégration doit s'appeler exactement `faso_taxi_test`. Définir
`FASO_TAXI_TEST_DSN`, `FASO_TAXI_TEST_USER` et
`FASO_TAXI_TEST_PASSWORD`. Le test refuse tout autre nom de base.

Le parcours d'intégration crée puis supprime des données temporaires : ne
l'exécuter que sur une base dédiée, fraîche et jetable, jamais sur `faso_taxi`.
Le script a été réaligné sur le schéma présent. Il n'a toutefois pas été exécuté : la base dédiée doit d'abord être créée et configurée.
