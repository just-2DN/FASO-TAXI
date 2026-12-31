# FASO-TAXI

Application PHP/MySQL de réservation de taxi privé et d'envoi de colis, avec
des espaces client, chauffeur, livreur et administration.

## Installation locale

1. Démarrer Apache et MySQL avec WAMP.
2. Importer `database.sql` dans une base neuve.
3. Configurer la connexion avec les variables d'environnement documentées dans
   [`database/README.md`](database/README.md).
4. Créer un compte client avec `inscription.php`.
5. Configurer les comptes chauffeur/livreur, profils de permis, véhicules et
   affectations depuis l'administration.
6. Créer des tarifs actifs pour les services taxi et colis.

## Parcours métier

- Une commande commence en `en_attente_paiement`.
- Le client déclare le paiement ; l'administration le valide ou le rejette.
- Une commande dont le paiement est validé passe à `en_attente_validation`.
- Le chauffeur ou livreur peut alors accepter la demande.
- Taxi : acompte de 50 %, puis solde après la fin de la course.
- Colis : paiement total avant validation de la demande.
- Les déclarations de paiement sont contrôlées manuellement. Aucune API
  Mobile Money n'est intégrée dans cette version.

## Structure de données

Le code doit respecter exactement les tables et colonnes de l'export phpMyAdmin
du 31 décembre 2026. Les relations et les limites sont décrites dans
[`database/README.md`](database/README.md).

## Tests

Les tests qui écrivent en base ne doivent utiliser que la base dédiée
`faso_taxi_test`. Ne jamais lancer le parcours d'intégration sur la base
locale réelle `faso_taxi`. Le test exige exactement ce nom de base.
