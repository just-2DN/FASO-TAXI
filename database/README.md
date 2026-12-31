# Base de données FASO-TAXI

## Schéma commun

Le fichier `../database.sql` constitue le schéma de référence pour l'authentification, les réservations, les colis et l'administration du membre 4.

Il conserve la table `utilisateur` et ses colonnes attendues par le module de connexion :
`id_utilisateur`, `nom`, `prenom`, `tel`, `email`, `mot_de_passe`, `role` et `date_inscription`.

Le schéma suit les noms réellement utilisés par le code actuellement présent sur les branches d'authentification et du membre 4 : `utilisateur` (et sa colonne `tel`), `chauffeurs`, `course_taxi`, ainsi que la session `$_SESSION['id']` / `$_SESSION['role']`.

Attention : le document `docs/MCD-REFERENCE-FASO-TAXI.md` contient encore des conventions différentes (`telephone`, `chauffeur` au singulier et `$_SESSION['user_id']`). Il doit être révisé/validé par l'équipe avant la fusion finale. Le schéma SQL ci-dessous suit le code actif, pas ces anciennes conventions du MCD.

Le schéma ajoute les tables métier utilisées par l'administration :
- `chauffeurs`
- `vehicules`
- `affectations_vehicules`
- `commandes`
- `course_taxi`
- `colis`
- `tarifs`
- `paiements`

## Installation locale (Wamp / phpMyAdmin)

1. Démarrer Apache et MySQL dans Wamp.
2. Ouvrir phpMyAdmin.
3. Importer le fichier `database.sql` à la racine du dépôt.
4. Vérifier que la base `faso_taxi` contient les tables listées ci-dessus.
5. Configurer `config/database.php` avec les variables `DB_HOST`, `DB_NAME`, `DB_USER` et `DB_PASSWORD` si les paramètres locaux diffèrent des valeurs Wamp par défaut.

Le script utilise `CREATE DATABASE IF NOT EXISTS` et `CREATE TABLE IF NOT EXISTS`. Il ne supprime pas les tables ni les données existantes. Sur une base qui contient déjà `utilisateur`, cette table est conservée ; les tables manquantes sont créées.

## Points d'intégration à valider en équipe

- `commandes` ne contient volontairement pas encore `id_tarif`. Avant d'ajouter cette relation, l'équipe doit décider si une commande conserve le tarif courant, une copie du prix appliqué, ou les deux.
- Le statut global d'une commande après validation/rejet d'un paiement doit être défini avec les membres 2 et 3. Le module admin ne modifie donc pas arbitrairement `commandes.statut`.
- Les règles fonctionnelles attendues restent : acompte taxi, solde taxi à l'arrivée et paiement total des colis. Leur contrôle doit être centralisé dans le flux de réservation/paiement partagé, pas uniquement dans l'écran administrateur.

## Important

`CREATE TABLE IF NOT EXISTS` ne modifie pas la structure d'une table qui existe déjà. Si une base locale contient une ancienne version d'une table métier, comparer sa structure avant toute migration. Ne pas supprimer la base pour résoudre un écart de schéma.
