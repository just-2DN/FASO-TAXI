# Espace d'administration — Membre 4

## Accès

L'espace est accessible depuis `/admin/`. Il exige une session déjà ouverte par le module d'authentification commun :

- `$_SESSION['user_id']` : identifiant de l'utilisateur connecté ;
- `$_SESSION['role']` : doit être exactement `admin`.

Ce dossier ne crée pas une seconde authentification. Il refuse l'accès si la session attendue n'existe pas.

## Pages

- `index.php` : indicateurs globaux (parc, disponibilité, affectations, commandes, paiements en attente, recettes validées).
- `vehicules.php` : création, modification et consultation du parc.
- `affectations.php` : affecter un véhicule à un chauffeur et terminer une affectation.
- `tarifs.php` : créer, modifier, activer et désactiver les tarifs.
- `paiements.php` : consulter les paiements et valider/rejeter les paiements en attente.

## Sécurité appliquée

- Contrôle du rôle administrateur au chargement du socle commun.
- Jeton CSRF sur les formulaires qui modifient les données.
- Requêtes métier déléguées aux services du membre 4.
- Identifiant administrateur issu de la session, jamais d'un champ du formulaire.
- Échappement HTML des valeurs affichées.

## Pré-requis d'intégration

Le module suppose que l'authentification partagée alimente `user_id` et `role`, et que la base suit le schéma `database.sql`. Il utilise les tables `utilisateur`, `chauffeurs`, `vehicules`, `affectations_vehicules`, `commandes`, `tarifs` et `paiements`.

## À tester localement avant livraison

1. Connexion avec un compte administrateur et refus avec un compte client/chauffeur.
2. Création et modification d'un véhicule ; blocage des statuts incompatibles avec une affectation active.
3. Affectation : véhicule/chauffeur disponible, permis valide, refus des doubles affectations.
4. Fin d'affectation et remise en disponibilité du véhicule sans écraser maintenance/hors service.
5. Création, modification, activation et désactivation des tarifs.
6. Validation/rejet d'un paiement en attente ; refus d'une seconde décision.
7. Vérification de l'affichage mobile et des messages d'erreur.

Les tests ne sont pas exécutés dans cette livraison, conformément à la consigne de les lancer plus tard sur l'environnement local.
