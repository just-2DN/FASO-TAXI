<?php
session_start();
require_once '../config/database.php';
require_once '../includes/security.php';
require_once '../includes/customer_payment_service.php';

if (!isset($_SESSION['id']) || ($_SESSION['role'] ?? '') !== 'client') {
    header('Location: ../connexion.php');
    exit;
}

$message = '';
$isError = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    app_verify_csrf();
    $orderId = filter_var(
        $_POST['id_commande'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    $mode = $_POST['mode_paiement'] ?? null;
    $reference = $_POST['reference_transaction'] ?? '';
    if ($orderId === false || !is_string($mode) || !is_string($reference)) {
        $message = 'Les données du paiement sont invalides.';
        $isError = true;
    } else {
        try {
            $paymentId = (new CustomerPaymentService($pdo))->submit(
                (int) $_SESSION['id'],
                $orderId,
                $mode,
                $reference
            );
            $message = 'Déclaration enregistrée sous la référence interne #' . $paymentId
                . '. Le paiement sera effectif après validation administrative.';
        } catch (CustomerPaymentException $exception) {
            $message = $exception->getMessage();
            $isError = true;
        }
    }
}

$orders = (new CustomerPaymentService($pdo))->findPayableOrders((int) $_SESSION['id']);
function client_payment_e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Paiements</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>
    <header class="entete">
        <h1>Paiements</h1>
        <nav class="menu">
            <a href="reserver_taxi.php">Réserver un taxi</a>
            <a href="envoyer_colis.php">Envoyer un colis</a>
            <a href="mes_reservations.php">Mes réservations</a>
            <a href="mes_colis.php">Mes colis</a>
            <a href="../profil.php">Mon profil</a>
            <form method="post" action="../deconnexion.php">
                <input type="hidden" name="csrf_token" value="<?= client_payment_e(app_csrf_token()) ?>">
                <button type="submit" class="bouton bouton-secondaire">Se déconnecter</button>
            </form>
        </nav>
    </header>
    <main class="conteneur">
        <?php if ($message !== ''): ?>
            <p class="message <?= $isError ? 'message-erreur' : 'message-succes' ?>"><?= client_payment_e($message) ?></p>
        <?php endif; ?>
        <p>Les paiements déclarés restent en attente jusqu’à leur vérification par l’administration.</p>
        <?php if ($orders === []): ?>
            <p class="message">Aucune commande ne nécessite actuellement de paiement.</p>
        <?php else: ?>
            <div class="grille">
                <?php foreach ($orders as $order): ?>
                    <section class="carte">
                        <h2>Commande n°<?= client_payment_e($order['id_commande']) ?> — <?= client_payment_e($order['type_service']) ?></h2>
                        <p>Statut : <?= client_payment_e($order['statut']) ?></p>
                        <?php if ((int) $order['paiements_en_attente'] > 0): ?>
                            <p>Un paiement attend déjà une décision administrative.</p>
                        <?php elseif ((int) $order['montant_a_payer'] > 0): ?>
                            <p>À déclarer : <?= client_payment_e(number_format((float) $order['montant_a_payer'], 0, ',', ' ')) ?> FCFA
                                (<?= client_payment_e($order['type_paiement_suivant']) ?>).</p>
                            <form method="post" action="paiement.php" class="formulaire">
                                <input type="hidden" name="csrf_token" value="<?= client_payment_e(app_csrf_token()) ?>">
                                <input type="hidden" name="id_commande" value="<?= client_payment_e($order['id_commande']) ?>">
                                <label>Mode de paiement
                                    <select name="mode_paiement" required>
                                        <option value="mobile_money">Mobile money</option>
                                        <option value="especes">Espèces</option>
                                        <option value="virement">Virement</option>
                                    </select>
                                </label>
                                <label>Référence ou justificatif (facultatif)
                                    <input name="reference_transaction" maxlength="100">
                                </label>
                                <button type="submit" class="bouton bouton-principal">Déclarer le paiement</button>
                            </form>
                        <?php else: ?>
                            <p><?= (float) ($order['montant_final'] ?? $order['montant_estime']) <= 0
                                ? 'Aucun paiement requis.'
                                : 'Commande intégralement payée.' ?></p>
                        <?php endif; ?>
                    </section>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>
</body>
</html>
