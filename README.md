# FASO-TAXI

Application PHP/MySQL de réservation de taxi privé et d'envoi de colis, avec des
espaces client, chauffeur, livreur et administration.

## Installation locale

1. Démarrer PHP, MySQL et le serveur web.
2. Importer uniquement [`database.sql`](./database.sql) dans MySQL.
3. Configurer les identifiants dans [`config/database.php`](./config/database.php).
4. Ouvrir `connexion.php` ou créer un compte avec `inscription.php`.
5. Créer le profil permis du chauffeur, un véhicule et une affectation depuis
   l'administration avant d'accepter des courses taxi.
6. Créer des tarifs actifs pour `taxi` et `colis`. La date de service doit être
   comprise dans la période du tarif.

## Règles des flux

- Toute commande stocke `type_service`, `id_tarif`, `montant_estime` et son
  unique état métier dans `commande`.
- Les statuts possibles sont `en_attente`, `acceptee`, `refusee`, `en_cours` et
  `terminee`.
- Les tarifs sont sélectionnés selon le service et la date prévue. Le tarif taxi
  est le prix de base plus le prix au kilomètre; le colis utilise le prix de base.
- Le client peut déclarer un paiement une fois la commande acceptée. Taxi :
  acompte de 50 %, puis solde après la course; colis : paiement total. La
  déclaration n'est pas un paiement électronique : elle attend une vérification
  manuelle par l'administration.
- Les formulaires de modification vérifient un jeton CSRF et valident les
  données côté serveur.

## Vérification d'intégration

Le script vérifie les services d'inscription, de tarifs, d'affectation et de
paiement. Certaines transitions taxi/colis sont simulées par SQL direct : ce
n'est pas encore un test bout-en-bout des formulaires et handlers HTTP.

Créer une base MySQL dédiée dont le nom se termine par `_test`, l'initialiser
avec `database.sql`, définir les variables `FASO_TAXI_TEST_DSN`,
`FASO_TAXI_TEST_USER` et `FASO_TAXI_TEST_PASSWORD`, puis lancer :

```powershell
php tests\integration_journey_test.php
```

Les tests unitaires existants se lancent avec `php tests\<nom_du_test>.php`.
