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

    if ($orderId === false || !in_array($action, ['accepter', 'refuser'], true)) {
        colis_message('Demande ou action invalide.', 'erreur');
    } else {
        $newStatus = $action === 'accepter' ? 'acceptee' : 'refusee';
        $statement = $pdo->prepare(
            'UPDATE commandes SET statut = :new_status, '
            . 'id_chauffeur = CASE WHEN :accepted = 1 THEN :courier_id ELSE id_chauffeur END '
            . 'WHERE id_commande = :order_id AND type_service = :service '
            . 'AND statut = :pending_status AND id_chauffeur IS NULL '
            . "AND EXISTS (SELECT 1 FROM utilisateurs u WHERE u.id_utilisateur = :courier_account "
            . "AND u.role = 'livreur' AND u.statut = 'actif')"
        );
        $statement->execute([
            'new_status' => $newStatus,
            'accepted' => $action === 'accepter' ? 1 : 0,
            'courier_id' => $courierId,
            'courier_account' => $courierId,
            'order_id' => $orderId,
            'service' => 'colis',
            'pending_status' => 'en_attente_validation',
        ]);
        if ($statement->rowCount() === 1) {
            colis_message($action === 'accepter'
                ? 'Demande acceptée. Retrouvez-la dans « Mes livraisons ».'
                : 'Demande refusée.');
        } else {
            colis_message('Cette demande n’est plus disponible ou attend encore la validation du paiement.', 'erreur');
        }
    }
    header('Location: demandes.php');
    exit;
}

$query = $pdo->prepare(
    "SELECT c.id_commande, c.date_reservation, c.montant_estime, "
    . "k.adresse_recuperation, k.adresse_livraison, k.nom_expediteur, "
    . "k.telephone_expediteur, k.nom_destinataire, k.telephone_destinataire, k.description, "
    . "u.nom AS client_nom, u.prenom AS client_prenom, u.telephone AS client_telephone "
    . "FROM commandes c INNER JOIN colis k ON k.id_commande = c.id_commande "
    . "INNER JOIN utilisateurs u ON u.id_utilisateur = c.id_client "
    . "WHERE c.type_service = 'colis' AND c.statut = 'en_attente_validation' "
    . "AND c.id_chauffeur IS NULL ORDER BY c.date_reservation ASC, c.date_creation ASC"
);
$query->execute();
$demands = $query->fetchAll(PDO::FETCH_ASSOC);

$titre_page = 'Demandes de livraison';
$liens = ['Mes livraisons' => 'livraison.php', 'Mon profil' => '../profil.php', 'Déconnexion' => COLIS_PAGE_LOGOUT];
include __DIR__ . '/../includes/entete.php';
?>
<?php colis_afficher_message(); ?>
<?php if ($demands === []): ?>
    <p>Aucune demande validée en attente pour le moment.</p>
<?php else: ?>
    <div class="grille">
        <?php foreach ($demands as $demand): ?>
            <div class="carte">
                <h2>Demande n°<?= (int) $demand['id_commande'] ?></h2>
                <p><strong>Client :</strong> <?= colis_e($demand['client_prenom'] . ' ' . $demand['client_nom']) ?> (<?= colis_e($demand['client_telephone']) ?>)</p>
                <p><strong>Expéditeur :</strong> <?= colis_e($demand['nom_expediteur']) ?> (<?= colis_e($demand['telephone_expediteur']) ?>)</p>
                <p><strong>Récupération :</strong> <?= colis_e($demand['adresse_recuperation']) ?></p>
                <p><strong>Livraison :</strong> <?= colis_e($demand['adresse_livraison']) ?></p>
                <p><strong>Destinataire :</strong> <?= colis_e($demand['nom_destinataire']) ?> (<?= colis_e($demand['telephone_destinataire']) ?>)</p>
                <p><strong>Colis :</strong> <?= nl2br(colis_e($demand['description'])) ?></p>
                <p><strong>Date souhaitée :</strong> <?= colis_e(colis_date($demand['date_reservation'])) ?></p>
                <p><strong>Montant estimé :</strong> <?= colis_e(number_format((float) $demand['montant_estime'], 0, ',', ' ')) ?> FCFA</p>
                <form method="post" action="demandes.php" class="actions">
                    <input type="hidden" name="csrf_token" value="<?= colis_e(app_csrf_token()) ?>">
                    <input type="hidden" name="id_commande" value="<?= (int) $demand['id_commande'] ?>">
                    <button type="submit" name="action" value="accepter" class="btn btn-principal">Accepter</button>
                    <button type="submit" name="action" value="refuser" class="btn btn-danger">Refuser</button>
                </form>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php include __DIR__ . '/../includes/pied.php'; ?>
