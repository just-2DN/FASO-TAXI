<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/colis_fonctions.php';

$clientId = colis_verifier_role('client');
$sql = "SELECT c.id_commande, c.date_creation, c.montant_estime, c.montant_final, c.statut, "
    . "k.adresse_recuperation, k.adresse_livraison, k.nom_destinataire, k.telephone_destinataire, "
    . "livreur.nom AS livreur_nom, livreur.prenom AS livreur_prenom, livreur.telephone AS livreur_telephone "
    . "FROM commandes c INNER JOIN colis k ON k.id_commande = c.id_commande "
    . "LEFT JOIN utilisateurs livreur ON livreur.id_utilisateur = c.id_chauffeur AND livreur.role = 'livreur' "
    . "WHERE c.id_client = :client_id AND c.type_service = 'colis' ORDER BY c.date_creation DESC";
$query = $pdo->prepare($sql);
$query->execute(['client_id' => $clientId]);
$parcels = $query->fetchAll(PDO::FETCH_ASSOC);

$titre_page = 'Mes colis';
$liens = [
    'Taxi' => 'reserver_taxi.php',
    'Envoyer un colis' => 'envoyer_colis.php',
    'Paiements' => 'paiement.php',
    'Mon profil' => '../profil.php',
    'Déconnexion' => COLIS_PAGE_LOGOUT,
];
include __DIR__ . '/../includes/entete.php';
?>
<?php if ($parcels === []): ?>
    <p>Vous n’avez encore envoyé aucun colis. <a href="envoyer_colis.php">Faire une demande</a></p>
<?php else: ?>
    <div class="tableau-defilant">
        <table class="tableau">
            <thead><tr><th>N°</th><th>Date</th><th>Récupération</th><th>Livraison</th><th>Destinataire</th><th>Montant</th><th>Livreur</th><th>Statut</th></tr></thead>
            <tbody>
            <?php foreach ($parcels as $parcel): ?>
                <?php
                $amount = $parcel['montant_final'] ?? $parcel['montant_estime'];
                $amountLabel = $amount === null ? 'À définir' : number_format((float) $amount, 0, ',', ' ') . ' FCFA';
                $courier = $parcel['livreur_nom'] === null
                    ? 'Non affecté'
                    : $parcel['livreur_prenom'] . ' ' . $parcel['livreur_nom'] . ' (' . $parcel['livreur_telephone'] . ')';
                ?>
                <tr>
                    <td><?= (int) $parcel['id_commande'] ?></td>
                    <td><?= colis_e(colis_date($parcel['date_creation'])) ?></td>
                    <td><?= colis_e($parcel['adresse_recuperation']) ?></td>
                    <td><?= colis_e($parcel['adresse_livraison']) ?></td>
                    <td><?= colis_e($parcel['nom_destinataire']) ?><br><?= colis_e($parcel['telephone_destinataire']) ?></td>
                    <td><?= colis_e($amountLabel) ?></td>
                    <td><?= colis_e($courier) ?></td>
                    <td><?= colis_badge($parcel['statut']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php include __DIR__ . '/../includes/pied.php'; ?>
