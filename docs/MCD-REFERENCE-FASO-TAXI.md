# Référence MCD — FASO-TAXI

> Statut : transcription et cadrage du MCD manuscrit fourni, complétés par les deux fichiers de contraintes des pages PHP. Ce document sert de référence de travail pour l'intégration. Il ne remplace pas la validation des cardinalités par les membres responsables.

## 1. Sources prises en compte

- MCD manuscrit transmis en image.
- Implémentation actuelle : PDO `$pdo`, session `$_SESSION['id']` et `$_SESSION['role']`, tables `utilisateur`, `chauffeurs`, `commande` et `course_taxi`, moteur InnoDB.
- Noms de colonnes utilisés par les pages : `id_utilisateur`, `nom`, `prenom`, `tel`, `id_commande`, `id_chauffeur`, `type_service`, `id_tarif`, `date_creation`, `date_souhaitee`, `montant_estime`, `montant_final`, `localite_depart`, `destination`, `nombre_passagers`, `statut`.

## 2. Entités et attributs relevés

### UTILISATEUR

- `id_utilisateur` — identifiant, clé primaire.
- `nom`
- `prenom`
- `telephone`
- `mot_de_passe`
- `role`
- `date_inscription`

### CHAUFFEUR

- `id_utilisateur` — identifiant du compte associé.
- `numero_permis` — numéro de permis (libellé manuscrit : numéro de permis).
- `statut`

Le fichier de contraintes précise que chaque chauffeur enregistré doit également être présent dans la table `chauffeur`.

### COMMANDE

- `id_commande` — clé primaire auto-incrémentée.
- `id_utilisateur` — identifiant du client.
- `id_chauffeur` — peut être vide / NULL.
- `id_vehicule` — demandé par les contraintes techniques.
- `date_creation`
- `date_souhaitee`
- `montant_estime`
- `montant_final` — peut être vide / NULL.

### COURSE_TAXI

- `id_commande` — identifiant de la commande associée.
- `localite_depart`
- `destination`
- `nombre_passagers`
Le statut est conservé dans `commande.statut`, avec les valeurs `en_attente`,
`acceptee`, `refusee`, `en_cours` et `terminee`.

### COLIS

Attributs visibles sur le MCD :

- `id_commande`
- `localite_depart`
- `destination`
- `nom_destinataire`
- `telephone_destinataire`
- `description`

### PAIEMENT

Attributs visibles sur le MCD :

- `id_paiement`
- `id_commande`
- `montant`
- `mode`
- `statut_paiement`
- `date_paiement`
- `reference_transaction`

### VEHICULE

Attributs visibles sur le MCD :

- `id_vehicule`
- `immatriculation`
- `marque`
- `modele`
- `nombre_places`
- `statut`

## 3. Relations représentées ou suggérées

| Relation | Lecture du dessin | Point à confirmer |
|---|---|---|
| UTILISATEUR — CHAUFFEUR | Un profil / profil chauffeur | Confirmer si un compte peut avoir au maximum un profil chauffeur. La contrainte `chauffeur.id_utilisateur` suggère une relation 1–0..1. |
| UTILISATEUR — COMMANDE | L'utilisateur passe une commande | Confirmer la cardinalité ; le champ `commande.id_utilisateur` identifie le client. |
| COMMANDE — COURSE_TAXI | Une commande donne une course taxi | Confirmer si chaque commande taxi possède exactement une ligne `course_taxi`. |
| COMMANDE — COLIS | Une commande donne un colis | Confirmer si chaque commande colis possède exactement une ligne `colis`. |
| COMMANDE — PAIEMENT | Un paiement correspond à une commande | Confirmer si une commande peut avoir plusieurs paiements (acompte puis solde). |
| COMMANDE — VEHICULE | La commande est affectée à un véhicule | Le dessin montre une affectation directe, tandis que le module membre 4 utilise aussi `affectations_vehicules`. Choisir une seule source de vérité et définir le lien avec `commande.id_vehicule`. |

## 4. Corrections et points de cohérence à traiter

1. **Nom de la table de compte :** les contraintes fournies demandent `utilisateur` au singulier. Le fichier SQL actuellement présent sur la branche `utilisateurs` crée bien `utilisateur`. Garder ce nom partout tant que l'équipe ne décide pas explicitement de le changer.
2. **Téléphone :** la colonne canonique est `utilisateur.tel`; les alias SQL `telephone` ne sont utilisés que pour l'affichage.
3. **Chauffeur :** `chauffeur.id_utilisateur` doit référencer `utilisateur.id_utilisateur`. Il faut décider si cette colonne est à la fois PK et FK, ce qui matérialise un profil chauffeur rattaché à un compte.
4. **Commande :** conserver `id_commande` en AUTO_INCREMENT. `id_utilisateur` identifie le client. `id_chauffeur` et `montant_final` doivent accepter NULL. La contrainte demande aussi `id_vehicule`, mais sa nullabilité et son mode d'affectation restent à préciser.
5. **Course taxi et colis :** utiliser `id_commande` comme lien vers `commande`. Le caractère 1–1 de ces extensions est à confirmer avant d'ajouter une contrainte UNIQUE.
6. **Statuts :** `commande.statut` est la source unique des transitions taxi et colis. Les anciennes colonnes spécialisées sont migrées puis supprimées par `database.sql`.
7. **Moteur :** toutes les tables métier doivent être en InnoDB et les relations matérialisées par des clés étrangères cohérentes.
8. **Authentification :** la connexion PDO expose `$pdo`; les pages utilisent `$_SESSION['id']` (valeur de `id_utilisateur`) et `$_SESSION['role']`.

## 5. Décisions déjà matérialisées dans le schéma commun

- `commande.type_service` distingue exclusivement `taxi` et `colis`.
- `commande.id_vehicule` est renseigné depuis l'affectation active lors de l'acceptation d'une course taxi.
- `commande.id_tarif` conserve le tarif sélectionné; le montant calculé reste figé dans la commande.
- Les commandes acceptent plusieurs paiements : acompte puis solde taxi; paiement total colis.
- L'état du service est conservé dans `commande.statut`; les paiements gardent leur propre statut.

## 6. Contrôle d'intégration

Avant fusion dans `main`, vérifier au minimum :

- Les noms des tables et colonnes correspondent exactement aux requêtes PHP.
- `config/database.php` initialise une connexion PDO dans `$pdo`.
- La session utilise `user_id` et `role` de façon cohérente.
- Chaque chauffeur possède un compte utilisateur associé.
- Les clés étrangères ne permettent pas de créer des références orphelines.
- Toutes les tables utilisent InnoDB.
- Les tests des modules taxi, colis, paiement et affectation passent sur une base de test créée depuis le schéma commun.

## 7. Schéma de référence

[`database.sql`](../database.sql) est le seul script d'installation et de
migration. Il crée le schéma commun et migre les anciennes colonnes d'état
spécialisées vers `commande.statut`.
