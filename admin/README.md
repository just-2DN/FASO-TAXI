# Espace d'administration — Membre 4

## Accès

L'espace est accessible depuis `/admin/`. Il réutilise directement la session du module commun :
- `$_SESSION['id']` : identifiant de l'utilisateur connecté ;
- `$_SESSION['role']` : doit être exactement `admin`.

Le membre 4 ne crée pas de deuxième système d'authentification.

## Pages

- `index.php` : indicateurs du parc, des affectations, commandes et paiements.
- `chauffeurs.php` : rattacher les informations de permis aux comptes chauffeur créés par le module commun.
- `vehicules.php` : création, modification et consultation du parc.
- `affectations.php` : affectation d'un véhicule à un chauffeur et fin d'affectation.
- `tarifs.php` : gestion des tarifs.
- `paiements.php` : consultation et validation/rejet des paiements.

## Conventions communes respectées

Le module utilise les noms déjà employés par les autres membres :
- table utilisateur : `utilisateur`, identifiant de session : `$_SESSION['id']` ;
- table de réservation : `commande` (singulier), jamais `commandes` ;
- course taxi : `course_taxi` ;
- colis : `localite_retrait`, `Tel_destinataire`, `Description`.

`commande.type_service` distingue taxi et colis; `commande.statut` est l'unique
état du service. `commande.id_tarif` et `montant_estime` conservent le tarif
utilisé à la création.

Dans `commande.id_chauffeur`, les modules chauffeur utilisent l'identifiant du compte (`utilisateur.id_utilisateur`). Pour les affectations administratives, la table `chauffeurs` conserve un profil complémentaire contenant le permis. Son `id_chauffeur` identifie le profil d'affectation et n'est pas l'identifiant de session.

## Profil chauffeur et affectations

Un compte doit d'abord exister dans `utilisateur` avec le rôle `chauffeur`. Un profil complémentaire dans `chauffeurs` est ensuite nécessaire pour enregistrer le numéro et la date de validité du permis. Le membre 4 utilise ces données pour empêcher l'affectation d'un chauffeur sans permis valide.

## Sécurité

- Vérification du rôle administrateur.
- Jeton CSRF sur les formulaires de modification.
- Identifiant administrateur lu depuis la session, jamais depuis le formulaire.
- Échappement HTML des valeurs affichées.
- Erreurs SQL détaillées journalisées côté serveur, pas exposées à l'écran.

## Base de données

Importer `database.sql`. Le schéma conserve les tables et noms communs, et ajoute les tables du membre 4 : `chauffeurs`, `vehicules`, `affectations_vehicules`, `tarifs`, `paiements`.

Le script SQL ajoute certaines colonnes manquantes et migre les anciens statuts
taxi et colis vers `commande.statut` lorsque le service est identifié sans
ambiguïté. Les anciennes colonnes `course_taxi.statut_course` et
`colis.statu_colis` sont conservées : elles ne sont pas supprimées
automatiquement. Toute suppression ultérieure exige une sauvegarde et une
vérification manuelle des données, conformément à `database/README.md`.

## Vérifications

Le parcours complet est couvert par `tests/integration_journey_test.php` sur une
base dédiée terminée par `_test`. Les prérequis sont documentés dans
`database/README.md`.
