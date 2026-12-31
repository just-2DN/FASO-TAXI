<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/colis_fonctions.php';
require_once __DIR__ . '/../includes/security.php';

$courierId = colis_verifier_role('livreur');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    app_verify_csrf();
    $orderId = filter_var($_POST['id_commande'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $action = colis_post('action');
    $transitions = [
        'recuperer' => ['acceptee', 'en_cours'],
        'livrer' => ['en_cours', 'terminee'],
    ];

    if ($orderId === false || !isset($transitions[$action])) {
        colis_message('Action ou commande invalide.', 'erreur');
    } else {
        [$oldStatus, $newStatus] = $transitions[$action];
        $statement = $pdo->prepare(
            'UPDATE commandes SET statut = :new_status, '
            . 'montant_final = CASE WHEN :finished = 1 THEN montant_estime ELSE montant_final END '
            . 'WHERE id_commande = :order_id AND type_service = :service '
            . 'AND id_chauffeur = :courier_id AND statut = :old_status'
        );
        $statement->execute([
            'new_status' => $newStatus,
            'finished' => $newStatus === 'terminee' ? 1 : 0,
            'order_id' => $orderId,
            'service' => 'colis',
            'courier_id' => $courierId,
            'old_status' => $oldStatus,
        ]);
        colis_message($statement->rowCount() === 1
            ? ($action === 'recuperer' ? 'Récupération confirmée.' : 'Livraison confirmée.')
            : 'Action impossible pour cette commande.', $statement->rowCount() === 1 ? 'succes' : 'erreur');
    }
    header('Location: livraison.php');
    exit;
}

$baseSelect = "SELECT c.id_commande, c.date_reservation, c.montant_estime, c.montant_final, c.statut, "
    . "k.adresse_recuperation, k.adresse_livraison, k.nom_expediteur, k.telephone_expediteur, "
    . "k.nom_destinataire, k.telephone_destinataire, k.description, "
    . "u.nom AS client_nom, u.prenom AS client_prenom, u.telephone AS client_telephone "
    . "FROM commandes c INNER JOIN colis k ON k.id_commande = c.id_commande "
    . "INNER JOIN utilisateurs u ON u.id_utilisateur = c.id_client "
    . "WHERE c.type_service = 'colis' AND c.id_chauffeur = :courier_id ";
$activeQuery = $pdo->prepare($baseSelect . "AND c.statut IN ('acceptee', 'en_cours') ORDER BY c.date_reservation DESC");
$activeQuery->execute(['courier_id' => $courierId]);
$activeDeliveries = $activeQuery->fetchAll(PDO::FETCH_ASSOC);
$historyQuery = $pdo->prepare($baseSelect . "AND c.statut = 'terminee' ORDER BY c.date_reservation DESC");
$historyQuery->execute(['courier_id' => $courierId]);
$history = $historyQuery->fetchAll(PDO::FETCH_ASSOC);

$titre_page = 'Mes livraisons';
$liens = ['Demandes' => 'demandes.php', 'Mon profil' => '../profil.php', 'Déconnexion' => COLIS_PAGE_LOGOUT];
include __DIR__ . '/../includes/entete.php';
?>
<?php colis_afficher_message(); ?>
<h2>Livraisons en cours</h2>
<?php if ($activeDeliveries === []): ?>
    <p>Aucune livraison en cours.</p>
<?php else: ?>
    <div class="grille">
        <?php foreach ($activeDeliveries as $delivery): ?>
            <div class="carte">
                <h3>Livraison n°<?= (int) $delivery['id_commande'] ?> <?= colis_badge($delivery['statut']) ?></h3>
                <p><strong>Client :</strong> <?= colis_e($delivery['client_prenom'] . ' ' . $delivery['client_nom']) ?> (<?= colis_e($delivery['client_telephone']) ?>)</p>
                <p><strong>Expéditeur :</strong> <?= colis_e($delivery['nom_expediteur']) ?> (<?= colis_e($delivery['telephone_expediteur']) ?>)</p>
                <p><strong>Récupération :</strong> <?= colis_e($delivery['adresse_recuperation']) ?></p>
                <p><strong>Livraison :</strong> <?= colis_e($delivery['adresse_livraison']) ?></p>
                <p><strong>Destinataire :</strong> <?= colis_e($delivery['nom_destinataire']) ?> (<?= colis_e($delivery['telephone_destinataire']) ?>)</p>
                <p><strong>Colis :</strong> <?= nl2br(colis_e($delivery['description'])) ?></p>
                <form method="post" action="livraison.php" class="actions">
                    <input type="hidden" name="csrf_token" value="<?= colis_e(app_csrf_token()) ?>">
                    <input type="hidden" name="id_commande" value="<?= (int) $delivery['id_commande'] ?>">
                    <?php if ($delivery['statut'] === 'acceptee'): ?>
                        <button type="submit" name="action" value="recuperer" class="btn btn-principal">Confirmer la récupération</button>
                    <?php else: ?>
                        <button type="submit" name="action" value="livrer" class="btn btn-principal">Confirmer la remise</button>
                    <?php endif; ?>
                </form>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<h2>Historique des livraisons</h2>
<?php if ($history === []): ?>
    <p>Aucune livraison terminée.</p>
<?php else: ?>
    <div class="tableau-defilant"><table class="tableau">
        <thead><tr><th>N°</th><th>Client</th><th>Récupération</th><th>Livraison</th><th>Destinataire</th><th>Statut</th></tr></thead>
        <tbody>
        <?php foreach ($history as $item): ?>
            <tr>
                <td><?= (int) $item['id_commande'] ?></td>
                <td><?= colis_e($item['client_prenom'] . ' ' . $item['client_nom']) ?></td>
                <td><?= colis_e($item['adresse_recuperation']) ?></td>
                <td><?= colis_e($item['adresse_livraison']) ?></td>
                <td><?= colis_e($item['nom_destinataire']) ?></td>
                <td><?= colis_badge($item['statut']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
<?php endif; ?>
<?php include __DIR__ . '/../includes/pied.php'; ?>
