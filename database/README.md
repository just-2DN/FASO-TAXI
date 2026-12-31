# Base de données FASO-TAXI

## Conventions communes

Le schéma conserve les conventions utilisées par les modules :
- `utilisateur` (singulier), avec `id_utilisateur`, `nom`, `prenom`, `tel`, `email`, `mot_de_passe`, `role` ;
- `commande` (singulier), avec l'identifiant `id_commande` ;
- `course_taxi` ;
- `colis.localite_retrait`, `colis.Tel_destinataire`, `colis.Description` ;
- sessions `$_SESSION['id']` et `$_SESSION['role']`.

`commande.type_service` (`taxi` ou `colis`) et `commande.statut` sont les références
uniques pour classifier et suivre une commande. Les tables `course_taxi` et `colis`
ne stockent que les attributs particuliers au service. Les anciennes colonnes de
statut sont recopiées dans `commande.statut`, puis supprimées par la migration.

Le membre 4 n'impose pas de renommage des tables ou colonnes utilisées par les autres modules.

## Source SQL à utiliser

`database.sql` est l'unique script d'installation et de migration du projet. Aucun
autre fichier SQL ne doit être importé.

Aucun fichier SQL n'est exécuté automatiquement par l'application PHP.

## Tables complémentaires du membre 4

- `chauffeurs` : profil administratif lié à un compte existant de `utilisateur` ayant le rôle `chauffeur`, pour enregistrer le permis ;
- `vehicules` et `affectations_vehicules` ;
- `tarifs` ;
- `paiements`.

La colonne `commande.id_chauffeur` conserve la convention commune : elle référence `utilisateur.id_utilisateur`. Dans `affectations_vehicules.id_chauffeur`, elle référence `chauffeurs.id_chauffeur`, qui est l'identifiant du profil de permis. Les deux identifiants ne doivent pas être confondus.

## Installation

1. Démarrer Apache et MySQL dans Wamp.
2. Ouvrir phpMyAdmin.
3. Importer `database.sql`.
4. Vérifier les tables communes et les tables complémentaires.
5. Adapter le DSN et les identifiants dans `config/database.php` pour l'environnement local.

Le script ne supprime aucune table ni ligne. Pour les anciennes installations,
il ajoute les colonnes complémentaires manquantes, remplit le type et l'état des
commandes à partir des détails taxi/colis, puis supprime les anciennes colonnes
de statut redondantes. Il ajoute également les clés étrangères manquantes vers
les véhicules et tarifs.

**Limite importante :** `CREATE TABLE IF NOT EXISTS` ne modifie pas la structure d'une table déjà existante. Le script principal ne migre pas automatiquement toutes les colonnes d'une ancienne version. Les lignes existantes sont conservées ; si une commande référence un véhicule inexistant, MySQL signalera l'incohérence au moment de l'ajout de la contrainte, sans supprimer ni corriger automatiquement les données. Il faut examiner la structure réelle de la base avant d'appliquer une migration sur une base déjà utilisée.

Les tables existantes `course_taxi` et `colis` ne sont pas recréées ni renommées.
Les colonnes d'état spécialisées obsolètes sont migrées vers `commande.statut`
avant leur suppression.

## Règles d'intégration

- Les comptes chauffeurs sont créés par le module commun. L'administration du membre 4 complète leur profil de permis dans `admin/chauffeurs.php`.
- Une affectation exige un profil chauffeur, un permis valide et un véhicule disponible.
- Le statut du compte chauffeur n'est pas modifié automatiquement par le module d'affectation.
- Les tarifs sont administrés par le membre 4. Pour un même service, deux tarifs actifs ne peuvent pas couvrir des périodes qui se chevauchent ; les bornes de période sont inclusives. Un tarif dont la date de fin est passée ne peut pas être réactivé.
- Les réservations sélectionnent le tarif actif correspondant au service et à la date souhaitée. `commande.id_tarif` conserve le tarif appliqué et `montant_estime` conserve le prix calculé.
- L'état du service est exclusivement dans `commande.statut`; la décision de paiement reste dans `paiements.statut_paiement` et ne remplace pas l'état de la course ou de la livraison.

## Parcours complet

Le parcours d'intégration automatise la création d'un compte de test, la
sélection du tarif, les commandes taxi et colis, l'affectation véhicule/chauffeur,
les transitions de course et de livraison, puis la déclaration et validation
administrative des paiements. Il nécessite une base dédiée avec un nom terminé
par `_test` et la structure créée par `database.sql`.

Définir `FASO_TAXI_TEST_DSN`, `FASO_TAXI_TEST_USER` et
`FASO_TAXI_TEST_PASSWORD`, puis exécuter :

```powershell
php tests\integration_journey_test.php
```

Le test refuse un DSN qui ne pointe pas vers une base `_test` et nettoie les
enregistrements qu'il crée.

## Tests

Le parcours d'intégration décrit ci-dessus couvre les flux taxi et colis. Il
utilise exclusivement une base de test dédiée.


## Migration prudente des anciennes commandes

Le script principal ne supprime plus automatiquement les colonnes historiques
`course_taxi.statut_course` et `colis.statu_colis`. Il ne migre que les lignes
pour lesquelles une seule table enfant permet d'identifier le service. Les
commandes sans table enfant ou présentes dans les deux tables doivent être
contrôlées avant toute correction manuelle.

Avant toute suppression ultérieure des anciennes colonnes, sauvegarder la base
et vérifier les lignes non identifiées ou ambiguës avec :

```sql
SELECT c.id_commande, c.type_service, t.id_commande AS taxi, k.id_commande AS colis,
       c.statut
FROM commande c
LEFT JOIN course_taxi t ON t.id_commande = c.id_commande
LEFT JOIN colis k ON k.id_commande = c.id_commande
WHERE c.type_service IS NULL
   OR (t.id_commande IS NOT NULL AND k.id_commande IS NOT NULL);
```

Ne supprimer les colonnes historiques qu'après sauvegarde vérifiée, résolution
de toutes les lignes retournées et comparaison des statuts migrés.
