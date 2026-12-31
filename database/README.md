# Base de données FASO-TAXI

## Conventions communes

Le schéma conserve les conventions déjà utilisées dans les modules des autres membres :
- utilisateur (singulier), avec id_utilisateur, nom, prenom, tel, email, mot_de_passe, role ;
- commande (singulier), avec l'identifiant id_commande ;
- course_taxi ;
- colis.localite_retrait, colis.Tel_destinataire, colis.Description, colis.statu_colis ;
- session $_SESSION['id'] et $_SESSION['role'].

Le membre 4 n'impose pas de renommage des tables ou colonnes utilisées par les autres modules.

## Tables complémentaires du membre 4

- chauffeurs : profil administratif lié à un compte existant de utilisateur ayant le rôle chauffeur, pour enregistrer le permis ;
- vehicules et affectations_vehicules ;
- tarifs ;
- paiements.

La colonne commande.id_chauffeur conserve la convention commune : elle référence utilisateur.id_utilisateur. Dans affectations_vehicules.id_chauffeur, elle référence chauffeurs.id_chauffeur, qui est l'identifiant du profil de permis. Les deux identifiants ne doivent pas être confondus.

## Installation

1. Démarrer Apache et MySQL dans Wamp.
2. Ouvrir phpMyAdmin.
3. Importer database.sql.
4. Vérifier les tables communes et les tables complémentaires.
5. Adapter les variables DB_HOST, DB_NAME, DB_USER, DB_PASSWORD si nécessaire.

Le script est additif : il ne contient aucun DROP ni DELETE. Pour une table commande déjà existante, il ajoute les colonnes complémentaires manquantes (type_service, date_reservation, statut) via une vérification de INFORMATION_SCHEMA. Il ajoute également la clé étrangère de commande.id_vehicule vers vehicules.id_vehicule si cette relation n'existe pas encore. Les lignes existantes sont conservées ; si une commande référence un véhicule inexistant, MySQL signalera l'incohérence au moment de l'ajout de la contrainte, sans supprimer ni corriger automatiquement les données.

Les tables existantes course_taxi et colis ne sont pas recréées ni renommées. Leur structure doit rester celle utilisée par les pages des membres responsables de ces modules.

## Règles d'intégration

- Les comptes chauffeurs sont créés par le module commun. L'administration du membre 4 complète leur profil de permis dans admin/chauffeurs.php.
- Une affectation exige un profil chauffeur, un permis valide et un véhicule disponible.
- Le statut du compte chauffeur n'est pas modifié automatiquement par le module d'affectation.
- Les tarifs ne sont pas encore liés à une commande par id_tarif : la méthode d'historisation du prix doit être décidée par l'équipe.
- La validation/rejet d'un paiement ne modifie pas arbitrairement le statut global de commande ; les transitions doivent être coordonnées avec les membres responsables des réservations.

## Tests

Les tests automatisés et fonctionnels sont volontairement reportés. Ils seront exécutés en local lorsque tous les modules auront été intégrés.
