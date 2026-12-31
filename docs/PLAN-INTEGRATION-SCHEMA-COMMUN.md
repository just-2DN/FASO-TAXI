# Plan d'intégration commun — FASO-TAXI

> Statut : cadrage à valider par les quatre membres. Cette proposition ne modifie aucune table métier et ne remplace pas une validation collective du schéma SQL.

## 1. Objectif

Réunir les travaux des membres dans une base MySQL unique, cohérente et testable, sans casser les modules déjà développés.

- Membre 1 : comptes, authentification, rôles et sessions.
- Membre 2 : commandes et courses taxi.
- Membre 3 : colis et livraisons.
- Membre 4 : administration, véhicules, affectations, tarifs et paiements.

## 2. État observé sur GitHub

- `main` contient actuellement le README initial.
- `utilisateurs` contient l'authentification et un `database.sql` qui crée la table `utilisateur` (singulier).
- `feat/affectations-membre4` contient les repositories, services, validateurs et tests des modules du membre 4.
- Les modules du membre 4 utilisent notamment `utilisateurs`, `chauffeurs`, `vehicules`, `affectations_vehicules`, `tarifs`, `paiements` et `commandes`.

Le conflit `utilisateur` / `utilisateurs` est réel. Le SQL de la branche `utilisateurs` ne suffit pas à exécuter tous les modules métier.

## 3. Proposition de convention de schéma

La décision finale doit être prise collectivement avant toute modification SQL.

| Domaine | Table cible à confirmer | Propriétaire fonctionnel |
|---|---|---|
| Comptes | `utilisateurs` ou `utilisateur`, un seul nom partout | Membre 1 |
| Chauffeurs | `chauffeurs` | Membres 1 et 4 |
| Véhicules | `vehicules` | Membre 4 |
| Affectations | `affectations_vehicules` | Membre 4 |
| Commandes | `commandes` | Membres 2 et 3 |
| Courses taxi | `courses_taxi` | Membre 2 |
| Colis | `colis` | Membre 3 |
| Tarifs | `tarifs` | Membre 4 |
| Paiements | `paiements` | Membre 4 |
| Incidents | `incidents` | À coordonner |
| Notifications | `notifications` | À coordonner |

Règles à préserver :
- Utiliser InnoDB, des clés primaires explicites et des clés étrangères cohérentes.
- Définir précisément types, valeurs ENUM, nullabilité et règles de suppression.
- Garder une seule table de comptes et un seul identifiant utilisateur de référence.
- Définir et documenter la relation entre chauffeur et compte utilisateur.
- Ne pas ajouter de colonne ou de table pour satisfaire un module sans accord de son propriétaire.
- Indexer les clés étrangères et les champs fréquemment filtrés.
- Documenter le fuseau horaire et adopter un format de date/heure cohérent.

## 4. Contrats d'intégration

### Authentification et administration
- Les modules d'administration utilisent la session créée par le module du membre 1.
- L'identifiant de l'administrateur est lu côté serveur depuis la session, jamais depuis un champ contrôlé par le navigateur.
- Les pages d'administration vérifient le rôle côté serveur avant toute lecture ou mutation.

### Véhicules et affectations
- Statuts véhicule attendus : `disponible`, `affecte`, `maintenance`, `hors_service`.
- Une seule affectation active par véhicule et par chauffeur.
- Une affectation vérifie disponibilité, validité du permis et existence des ressources.
- La fin d'une affectation ne doit pas écraser `maintenance` ou `hors_service`.
- Les opérations critiques restent transactionnelles et verrouillent les ressources dans un ordre constant.

### Tarifs et commandes
- Types de service attendus : `taxi` et `colis`.
- Définir comment une commande sélectionne un tarif selon sa période de validité, son statut, son prix de base et son prix kilométrique.
- Décider comment conserver le prix appliqué à une commande pour qu'une modification ultérieure du tarif ne modifie pas l'historique.
- Partager les règles de calcul du montant estimé et final entre les membres 2, 3 et 4.

### Paiements
- Statuts attendus : `en_attente`, `valide`, `rejete`.
- La validation est atomique : un paiement ne peut être validé que s'il est encore en attente.
- Définir acompte/solde/total, calcul des 50 % taxi, paiement intégral des colis, arrondis, rejets et nouvelles tentatives.
- Définir avec les responsables des commandes les transitions de statut après validation ou rejet.
- Contrôler les références de transaction et les droits côté serveur.

## 5. Décisions obligatoires avant le SQL définitif

1. Nom canonique de la table de comptes : `utilisateur` ou `utilisateurs`.
2. Relation exacte entre comptes et chauffeurs : clé étrangère, unicité et champs du permis.
3. Schéma des commandes, courses taxi et colis, y compris leurs statuts.
4. Colonnes et contraintes exactes des tables véhicules, affectations, tarifs et paiements.
5. Sélection des tarifs et conservation du prix appliqué à une commande.
6. Règles de paiement taxi/colis, arrondis et changements de statut de commande.
7. Politique de suppression ou d'archivage en présence de commandes, paiements ou affectations.
8. Version MySQL cible, encodage et fuseau horaire.

## 6. Séquence de réalisation

1. Chaque membre confirme les tables, colonnes et statuts dont il est propriétaire.
2. Préparer et valider un fichier de référence unique : `database/schema.sql`.
3. Faire charger ce schéma par les configurations locales ; garder les identifiants propres à chaque environnement.
4. Aligner les repositories sur les noms et types exacts.
5. Exécuter les tests unitaires sans base réelle.
6. Exécuter les tests d'intégration sur une base séparée créée depuis le schéma validé.
7. Tester les parcours transversaux : inscription/connexion, commande, affectation, paiement, fin de course/livraison.
8. Intégrer progressivement les branches dans une branche d'intégration, puis dans `main`.

## 7. Critères d'acceptation

- Une installation neuve crée la base avec un seul script SQL documenté.
- Aucun module ne référence une table ou colonne absente.
- Clés étrangères et contraintes vérifiées.
- Rôles contrôlés côté serveur.
- Paiements et affectations protégés contre les doubles traitements concurrents.
- Tests unitaires et d'intégration exécutés sur un environnement documenté.
- Secrets et erreurs techniques non exposés aux visiteurs.

## 8. Hors périmètre

Ce document ne fusionne aucune branche, ne renomme aucune table, ne modifie aucun module métier et ne crée pas encore de schéma SQL définitif. Ces actions attendent la validation collective des contrats de données ci-dessus.
