# Plan d'intégration commun — FASO-TAXI

> Statut : les contrats métier ci-dessous sont intégrés dans `database.sql`; cette page conserve les décisions de cadrage prises pendant l'intégration.

## 1. Objectif

Réunir les travaux des membres dans une base MySQL unique, cohérente et testable, sans casser les modules déjà développés.

- Membre 1 : comptes, authentification, rôles et sessions.
- Membre 2 : commandes et courses taxi.
- Membre 3 : colis et livraisons.
- Membre 4 : administration, véhicules, affectations, tarifs et paiements.

## 2. État observé lors du cadrage initial

- `main` contient actuellement le README initial.
- `utilisateurs` contient l'authentification et un `database.sql` qui crée la table `utilisateur` (singulier).
- `feat/affectations-membre4` contient les repositories, services, validateurs et tests des modules du membre 4.
- Les modules du membre 4 utilisent notamment `utilisateurs`, `chauffeurs`, `vehicules`, `affectations_vehicules`, `tarifs`, `paiements` et `commandes`.

Le conflit `utilisateur` / `utilisateurs` est réel. Le SQL de la branche `utilisateurs` ne suffit pas à exécuter tous les modules métier.

## 3. Convention de schéma retenue

| Domaine | Table cible | Propriétaire fonctionnel |
|---|---|---|
| Comptes | `utilisateur` | Membre 1 |
| Chauffeurs | `chauffeurs` | Membres 1 et 4 |
| Véhicules | `vehicules` | Membre 4 |
| Affectations | `affectations_vehicules` | Membre 4 |
| Commandes | `commande` | Membres 2 et 3 |
| Courses taxi | `course_taxi` | Membre 2 |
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
- La commande sélectionne un tarif actif selon sa date de service; `id_tarif` et `montant_estime` conservent le tarif et le prix appliqués.
- Taxi : prix de base + prix au kilomètre. Colis : prix de base.
- `commande.statut` est la source unique des transitions du service.

### Paiements
- Statuts attendus : `en_attente`, `valide`, `rejete`.
- La validation est atomique : un paiement ne peut être validé que s'il est encore en attente.
- Taxi : acompte de 50 % (arrondi au franc supérieur), puis solde après la course. Colis : paiement total.
- Les paiements déclarés restent en attente; validation/rejet est manuel, et un rejet autorise une nouvelle déclaration.
- Un paiement ne modifie pas l'état du service dans `commande`.
- Contrôler les références de transaction et les droits côté serveur.

## 5. Décisions implémentées

1. Tables canoniques au singulier pour les comptes et commandes; profil chauffeur lié au compte utilisateur.
2. `commande.type_service` et `commande.statut` classifient et suivent les deux services.
3. Le tarif appliqué est conservé dans `commande.id_tarif` et `commande.montant_estime`.
4. Les transitions taxi exigent un chauffeur avec affectation véhicule active.
5. Les règles de paiement taxi et colis sont appliquées par le service de paiement client.
6. `database.sql` est le seul script d'installation et migre les anciens statuts dupliqués.

## 6. Vérification et déploiement

1. Importer `database.sql` dans une base de test fraîche.
2. Exécuter les tests unitaires avec la configuration PHP/MySQL du projet.
3. Exécuter `tests/integration_journey_test.php` sur une base dont le nom finit par `_test`.
4. Examiner et sauvegarder une base locale existante avant d'appliquer les migrations de statuts.
5. N'appliquer ensuite que `database.sql` comme script d'installation/migration.

## 7. Critères d'acceptation

- Une installation neuve crée la base avec un seul script SQL documenté.
- Aucun module ne référence une table ou colonne absente.
- Clés étrangères et contraintes vérifiées.
- Rôles contrôlés côté serveur.
- Paiements et affectations protégés contre les doubles traitements concurrents.
- Tests unitaires et d'intégration exécutés sur un environnement documenté.
- Secrets et erreurs techniques non exposés aux visiteurs.

## 8. Vérification détaillée

Le parcours d'intégration automatisé et ses prérequis sont documentés dans
[`database/README.md`](../database/README.md).
