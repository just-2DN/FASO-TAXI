# Base de données FASO-TAXI

## Conventions communes

Le schéma conserve les conventions utilisées par les modules :

- `utilisateur` (singulier), avec `id_utilisateur`, `nom`, `prenom`, `tel`, `email`, `mot_de_passe` et `role` ;
- `commande` (singulier), avec l'identifiant `id_commande` ;
- `course_taxi` ;
- `colis.localite_retrait`, `colis.Tel_destinataire` et `colis.Description` ;
- sessions `$_SESSION['id']` et `$_SESSION['role']`.

`commande.type_service` (`taxi` ou `colis`) identifie le type de commande et
`commande.statut` est la référence commune pour suivre son état. Les tables
`course_taxi` et `colis` stockent uniquement les informations propres à chaque
service.

Les anciennes colonnes `course_taxi.statut_course` et `colis.statu_colis`, si
elles existent dans une ancienne base, sont conservées par le script actuel.
Leur migration vers `commande.statut` n'est effectuée que lorsqu'une seule table
enfant permet d'identifier sans ambiguïté le service. Elles ne sont donc pas
supprimées automatiquement.

Le membre 4 n'impose pas de renommage des tables ou colonnes utilisées par les
autres modules.

## Source SQL à utiliser

`database.sql` est le script de référence pour l'installation et les migrations
prévues par le projet. Aucun autre fichier SQL ne doit être importé.

Aucun fichier SQL n'est exécuté automatiquement par l'application PHP.

## Tables complémentaires du membre 4

- `chauffeurs` : profil administratif lié à un compte existant de `utilisateur`
  ayant le rôle `chauffeur`, notamment pour enregistrer les informations du permis ;
- `vehicules` et `affectations_vehicules` ;
- `tarifs` ;
- `paiements`.

Attention aux deux identifiants chauffeur :

- `commande.id_chauffeur` référence `utilisateur.id_utilisateur`, c'est-à-dire
  le compte utilisateur ;
- `affectations_vehicules.id_chauffeur` référence
  `chauffeurs.id_chauffeur`, c'est-à-dire le profil administratif du chauffeur.

Ces identifiants ne sont pas interchangeables.

## Installation

1. Démarrer Apache et MySQL dans Wamp.
2. Ouvrir phpMyAdmin.
3. Importer `database.sql`.
4. Vérifier les tables communes et les tables complémentaires.
5. Adapter le DSN et les identifiants dans `config/database.php` pour
   l'environnement local.

Le script ne supprime aucune table ni ligne. Pour les anciennes installations,
il peut ajouter certaines colonnes complémentaires et reprendre les informations
de service et de statut lorsque les données permettent une migration non ambiguë.
Les anciennes colonnes de statut spécialisées sont conservées : leur suppression
nécessite une vérification et une opération manuelle après sauvegarde.

**Limite importante :** `CREATE TABLE IF NOT EXISTS` ne modifie pas la structure
d'une table déjà existante. Le script principal ne met donc pas automatiquement
à niveau toutes les colonnes d'une ancienne version. Les lignes existantes sont
conservées ; si une commande référence un véhicule ou un tarif inexistant, MySQL
peut signaler une incohérence lors de l'ajout d'une contrainte. Il faut examiner
la structure réelle et les données de la base avant d'appliquer une migration
sur une base déjà utilisée.

Les tables existantes `course_taxi` et `colis` ne sont pas renommées ni
recréées par cette documentation. Ne supprimez aucune ancienne colonne avant
d'avoir contrôlé les données et vérifié la migration.

## Règles d'intégration

- Les comptes chauffeurs sont créés par le module commun. L'administration du
  membre 4 complète leur profil de permis dans `admin/chauffeurs.php`.
- Une affectation exige un profil chauffeur, un permis valide et un véhicule
  disponible.
- Le statut du compte chauffeur n'est pas modifié automatiquement par le module
  d'affectation.
- Les tarifs sont administrés par le membre 4. Pour un même service, deux tarifs
  actifs ne peuvent pas couvrir des périodes qui se chevauchent ; les bornes de
  période sont inclusives. Un tarif dont la date de fin est passée ne peut pas
  être réactivé.
- Les réservations sélectionnent le tarif actif correspondant au service et à la
  date souhaitée. `commande.id_tarif` conserve le tarif appliqué et
  `montant_estime` conserve le prix calculé.
- L'état du service est exclusivement suivi dans `commande.statut`. La décision
  de paiement reste dans `paiements.statut_paiement` et ne remplace pas l'état
  de la course ou de la livraison.

## Parcours d'intégration automatisé

Le script `tests/integration_journey_test.php` vérifie plusieurs éléments du
parcours métier sur une base dédiée : validation et inscription, création et
sélection de tarifs, affectation d'un véhicule à un chauffeur, création de
commandes taxi et colis, utilisation des services de paiement et validation
administrative des paiements.

**Ce script n'est pas un test complet de bout en bout via HTTP.** Certaines
transitions de commande (acceptation, démarrage et terminaison de course ou de
livraison) sont simulées par des requêtes SQL directes. Les handlers HTTP et
l'ensemble des interfaces ne sont donc pas exécutés par ce parcours.

Le test exige une base dédiée dont le nom se termine par `_test`. Il crée des
données temporaires et tente de les nettoyer à la fin de l'exécution.

Définir `FASO_TAXI_TEST_DSN`, `FASO_TAXI_TEST_USER` et
`FASO_TAXI_TEST_PASSWORD`, puis exécuter :

```powershell
php tests\\integration_journey_test.php
```

Le script refuse un DSN qui ne pointe pas vers une base `_test`. Utilisez
uniquement une base de test dédiée et vérifiez qu'elle ne contient aucune donnée
à conserver avant l'exécution.

## Migration prudente des anciennes commandes

Le script principal ne supprime pas automatiquement les colonnes historiques
`course_taxi.statut_course` et `colis.statu_colis`. Il ne migre que les lignes
pour lesquelles une seule table enfant permet d'identifier le service. Les
commandes sans table enfant ou présentes dans les deux tables doivent être
contrôlées avant toute correction manuelle.

Pour repérer les commandes dont le type est absent ou dont les deux tables
enfants sont renseignées, exécuter :

```sql
SELECT c.id_commande, c.type_service, t.id_commande AS taxi,
       k.id_commande AS colis, c.statut
FROM commande c
LEFT JOIN course_taxi t ON t.id_commande = c.id_commande
LEFT JOIN colis k ON k.id_commande = c.id_commande
WHERE c.type_service IS NULL
   OR (t.id_commande IS NOT NULL AND k.id_commande IS NOT NULL);
```

Avant toute suppression ultérieure des colonnes historiques :

1. effectuer une sauvegarde vérifiée de la base ;
2. examiner toutes les lignes retournées par la requête ;
3. résoudre les cas absents ou ambigus ;
4. comparer les statuts historiques avec `commande.statut` ;
5. ne supprimer les anciennes colonnes qu'après validation explicite.

