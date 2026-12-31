# Plan d'intégration FASO-TAXI — alignement sur la base réelle

> État de référence : export phpMyAdmin de `faso_taxi` du 31/12/2026.
> Les conventions au singulier présentes dans les anciens fichiers de
> cadrage ne sont plus valides pour cette branche.

## Responsabilités fonctionnelles

- Membre 1 : comptes, authentification, rôles et sessions.
- Membre 2 : commandes et courses taxi.
- Membre 3 : colis et livraisons.
- Membre 4 : véhicules, affectations, tarifs, paiements et administration.

## Convention de schéma obligatoire

Les tables sont au pluriel : `utilisateurs`, `commandes`,
`courses_taxi`, `chauffeurs`, `vehicules`,
`affectations_vehicules`, `colis`, `tarifs`, `paiements`,
`incidents`, `notifications`.

Les noms de colonnes sont ceux de l'export SQL. Exemples importants :
`utilisateurs.telephone`, `commandes.id_client`,
`courses_taxi.lieu_depart`, `colis.adresse_recuperation`,
`colis.telephone_destinataire`.

## Relations à respecter

- `commandes.id_client` et `commandes.id_chauffeur` sont des identifiants
  de comptes de `utilisateurs`.
- `affectations_vehicules.id_chauffeur` est un identifiant de profil
  `chauffeurs`.
- `commandes.id_chauffeur` sert aussi à mémoriser le compte du livreur pour
  une commande colis.
- Le véhicule d'un chauffeur est déterminé par son affectation active.

## Flux de commande et paiement

1. Une réservation taxi ou une demande colis est créée avec le statut
   `en_attente_paiement`.
2. Le client déclare le paiement correspondant.
3. L'administration valide ou rejette chaque déclaration.
4. Lorsqu'un paiement est validé, une commande encore en
   `en_attente_paiement` passe à `en_attente_validation`.
5. Le chauffeur ou livreur accepte la demande.
6. Le service passe par `acceptee`, puis `en_cours`, puis `terminee`.
7. Taxi : acompte puis solde après la course. Colis : paiement total.

## Limites de schéma

L'export ne contient pas `commandes.id_tarif`,
`commandes.id_vehicule`, ni `colis.id_livreur`. Ne pas les ajouter dans le
code. Toute évolution du modèle doit être discutée par l'équipe puis livrée
avec une migration dédiée.

## Sécurité et tests

- Vérifier le rôle côté serveur pour chaque espace.
- Vérifier les jetons CSRF sur les opérations POST.
- Conserver les requêtes préparées.
- Les tests d'intégration sont autorisés uniquement sur la base nommée
  exactement `faso_taxi_test`.
- Ne jamais exécuter les tests qui écrivent ou nettoient des données sur
  `faso_taxi`.
- Une base existante doit être sauvegardée et migrée séparément ; le script
  d'installation n'est pas une migration automatique.
