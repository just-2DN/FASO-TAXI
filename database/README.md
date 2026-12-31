# Base de données FASO-TAXI

## Conventions communes

Le schéma conserve les conventions déjà utilisées dans les modules des autres membres :
- `utilisateur` (singulier), avec `id_utilisateur`, `nom`, `prenom`, `tel`, `email`, `mot_de_passe`, `role` ;
- `commande` (singulier), avec l'identifiant `id_commande` ;
- `course_taxi` ;
- `colis.localite_retrait`, `colis.Tel_destinataire`, `colis.Description`, `colis.statu_colis` ;
- sessions `$_SESSION['id']` et `$_SESSION['role']`.

Le membre 4 n'impose pas de renommage des tables ou colonnes utilisées par les autres modules.

## Source SQL à utiliser

`database.sql` est le schéma de référence pour une nouvelle installation ou pour préparer la base commune intégrée.

`nouvelles_tables.sql` est un ancien script de création partielle conservé à la racine pour garder une trace du travail antérieur. **Ne pas l'importer après `database.sql` et ne pas l'utiliser comme second script d'installation.** Il recrée des définitions plus anciennes de `commande`, `course_taxi` et `colis`, sans mettre à niveau les tables déjà présentes. L'exécuter dans un ordre différent ne garantit donc pas une base cohérente.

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
3. Importer `database.sql` comme script de référence.
4. Vérifier les tables communes et les tables complémentaires.
5. Adapter les variables `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASSWORD` dans la configuration locale si nécessaire.

Le script est additif : il ne contient aucun `DROP` ni `DELETE`. Pour une table `commande` déjà existante, il ajoute les colonnes complémentaires manquantes (`type_service`, `date_reservation`, `statut`) via une vérification de `INFORMATION_SCHEMA`. Il ajoute également la clé étrangère de `commande.id_vehicule` vers `vehicules.id_vehicule` si cette relation n'existe pas encore.

**Limite importante :** `CREATE TABLE IF NOT EXISTS` ne modifie pas la structure d'une table déjà existante. Le script principal ne migre pas automatiquement toutes les colonnes d'une ancienne version. Les lignes existantes sont conservées ; si une commande référence un véhicule inexistant, MySQL signalera l'incohérence au moment de l'ajout de la contrainte, sans supprimer ni corriger automatiquement les données. Il faut examiner la structure réelle de la base avant d'appliquer une migration sur une base déjà utilisée.

Les tables existantes `course_taxi` et `colis` ne sont pas recréées ni renommées. Leur structure doit rester celle utilisée par les pages des membres responsables de ces modules.

## Règles d'intégration

- Les comptes chauffeurs sont créés par le module commun. L'administration du membre 4 complète leur profil de permis dans `admin/chauffeurs.php`.
- Une affectation exige un profil chauffeur, un permis valide et un véhicule disponible.
- Le statut du compte chauffeur n'est pas modifié automatiquement par le module d'affectation.
- Les tarifs sont administrés par le membre 4. Pour un même service, deux tarifs actifs ne peuvent pas couvrir des périodes qui se chevauchent ; les bornes de période sont inclusives. Un tarif dont la date de fin est passée ne peut pas être réactivé.
- La consommation des tarifs dans les formulaires de réservation doit être intégrée avec le membre responsable de ces formulaires, sans remplacer sa logique ni ses champs.
- La validation/rejet d'un paiement ne modifie pas arbitrairement le statut global de commande ; les transitions doivent être coordonnées avec les membres responsables des réservations et des paiements côté client.

## Tests

Les tests automatisés et fonctionnels sont volontairement reportés. Ils seront exécutés en local lorsque tous les modules auront été intégrés.
