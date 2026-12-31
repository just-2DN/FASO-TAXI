# Référence du schéma réel — FASO-TAXI

> Cette référence est alignée sur l'export de structure phpMyAdmin de la base
> `faso_taxi` fourni le 31 décembre 2026. En cas de divergence, l'export SQL
> réel prévaut sur les anciens documents de cadrage.

## Tables et clés

- `utilisateurs` : compte, téléphone, e-mail, mot de passe haché, rôle et statut.
- `commandes` : client, compte chauffeur/livreur affecté, type de service,
  dates, montants et statut métier.
- `chauffeurs` : profil de permis rattaché à un compte utilisateur.
- `vehicules` : parc de véhicules.
- `affectations_vehicules` : lien entre un profil chauffeur et un véhicule.
- `courses_taxi` : informations de trajet propres aux commandes taxi.
- `colis` : expéditeur, destinataire, adresses et description.
- `tarifs` : tarifs taxi et colis avec période d'application.
- `paiements` : déclarations et décisions de paiement.
- `incidents` : incidents liés à une commande et à un compte chauffeur.
- `notifications` : notifications destinées aux utilisateurs.

## Colonnes de référence

### utilisateurs
`id_utilisateur`, `nom`, `prenom`, `telephone`, `email`,
`mot_de_passe`, `role`, `statut`, `date_inscription`.

Rôles : `client`, `chauffeur`, `livreur`, `administrateur`,
`administrateur_secours`.

### commandes
`id_commande`, `id_client`, `id_chauffeur`, `type_service`,
`date_creation`, `date_reservation`, `montant_estime`, `montant_final`,
`statut`.

`id_chauffeur` référence le compte dans `utilisateurs`, pas le profil
`chauffeurs`.

### chauffeurs
`id_chauffeur`, `id_utilisateur`, `numero_permis`,
`date_validite_permis`, `statut_disponibilite`.

### affectations_vehicules
`id_affectation`, `id_chauffeur`, `id_vehicule`, `date_debut`,
`date_fin`, `statut`.

Ici, `id_chauffeur` référence `chauffeurs.id_chauffeur`.

### courses_taxi
`id_course`, `id_commande`, `lieu_depart`, `destination`,
`nombre_passagers`.

### colis
`id_colis`, `id_commande`, `nom_expediteur`,
`telephone_expediteur`, `nom_destinataire`, `telephone_destinataire`,
`adresse_recuperation`, `adresse_livraison`, `description`.

### tarifs
`id_tarif`, `type_service`, `prix_base`, `prix_par_km`,
`description`, `date_debut`, `date_fin`, `statut`.

### paiements
`id_paiement`, `id_commande`, `id_administrateur_validation`, `montant`,
`type_paiement`, `mode_paiement`, `reference_transaction`,
`statut_paiement`, `date_paiement`, `date_validation`.

## Points d'attention

Le schéma ne possède pas `commandes.id_tarif`, `commandes.id_vehicule` ni
`colis.id_livreur`. Ne pas supposer leur existence. Le tarif sélectionné est
utilisé pour calculer le montant, le véhicule provient de l'affectation active
et le livreur est mémorisé dans `commandes.id_chauffeur`.

## Source SQL

[`database.sql`](../database.sql) est le script d'installation pour une base
neuve. Il ne remplace pas une migration contrôlée d'une base déjà peuplée.
