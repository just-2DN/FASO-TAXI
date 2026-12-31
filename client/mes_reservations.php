<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/security.php';

if (empty($_SESSION['id']) || ($_SESSION['role'] ?? '') !== 'client') {
    header('Location: ../connexion.php');
    exit;
}

$statuses = [
    'en_attente_paiement' => 'En attente de paiement',
    'en_attente_validation' => 'En attente de validation',
    'acceptee' => 'Acceptée',
    'refusee' => 'Refusée',
    'en_cours' => 'En cours',
    'terminee' => 'Terminée',
    'annulee' => 'Annulée',
];
$filter = is_string($_GET['statut'] ?? null) ? $_GET['statut'] : '';
$sql = "SELECT c.id_commande, c.date_creation, c.date_reservation, c.montant_estime, c.montant_final, c.statut, "
    . "t.lieu_depart, t.destination, t.nombre_passagers "
    . "FROM commandes c INNER JOIN courses_taxi t ON t.id_commande = c.id_commande "
    . "WHERE c.id_client = :client_id AND c.type_service = 'taxi'";
$params = ['client_id' => (int) $_SESSION['id']];
if (isset($statuses[$filter])) {
    $sql .= ' AND c.statut = :status';
    $params['status'] = $filter;
}
$sql .= ' ORDER BY c.date_reservation DESC, c.date_creation DESC';
$query = $pdo->prepare($sql);
$query->execute($params);
$reservations = $query->fetchAll(PDO::FETCH_ASSOC);

function client_reservation_e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mes réservations</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body class="page-historique">
<header class="entete">
    <h1>Mes réservations</h1>
    <nav class="menu">
        <a href="envoyer_colis.php">Envoyer un colis</a><a href="mes_colis.php">Mes colis</a>
        <a href="paiement.php">Paiements</a><a href="reserver_taxi.php">Réserver un taxi</a>
        <a href="../profil.php">Mon profil</a>
        <form method="post" action="../deconnexion.php">
            <input type="hidden" name="csrf_token" value="<?= client_reservation_e(app_csrf_token()) ?>">
            <button type="submit" class="bouton bouton-secondaire">Se déconnecter</button>
        </form>
    </nav>
</header>
<main class="conteneur">
    <form class="formulaire" action="mes_reservations.php" method="get">
        <div class="champ"><label for="statut">Statut</label>
            <select id="statut" name="statut"><option value="">Tous</option>
                <?php foreach ($statuses as $value => $label): ?>
                    <option value="<?= client_reservation_e($value) ?>" <?= $filter === $value ? 'selected' : '' ?>><?= client_reservation_e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="bouton bouton-principal">Filtrer</button>
    </form>
    <?php if ($reservations === []): ?>
        <p class="message">Aucune réservation trouvée.</p>
    <?php else: ?>
        <table class="tableau">
            <thead><tr><th>Date</th><th>Départ</th><th>Destination</th><th>Passagers</th><th>Montant</th><th>Statut</th></tr></thead>
            <tbody>
            <?php foreach ($reservations as $reservation): ?>
                <tr>
                    <td><?= client_reservation_e($reservation['date_reservation'] ?? $reservation['date_creation']) ?></td>
                    <td><?= client_reservation_e($reservation['lieu_depart']) ?></td>
                    <td><?= client_reservation_e($reservation['destination']) ?></td>
                    <td><?= client_reservation_e($reservation['nombre_passagers']) ?></td>
                    <td><?= client_reservation_e($reservation['montant_final'] ?? $reservation['montant_estime']) ?> FCFA</td>
                    <td><?= client_reservation_e($statuses[$reservation['statut']] ?? $reservation['statut']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</main>
</body>
</html>
