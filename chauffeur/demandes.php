<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/security.php';

if (empty($_SESSION['id']) || ($_SESSION['role'] ?? '') !== 'chauffeur') {
    header('Location: ../connexion.php');
    exit;
}

$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    app_verify_csrf();
    $orderId = filter_var($_POST['reservation_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($orderId === false || ($_POST['action'] ?? '') !== 'accepter') {
        $message = 'Demande invalide.';
    } else {
        $pdo->beginTransaction();
        try {
            $assignment = $pdo->prepare(
                "SELECT a.id_affectation FROM affectations_vehicules a "
                . "INNER JOIN chauffeurs ch ON ch.id_chauffeur = a.id_chauffeur "
                . "INNER JOIN vehicules v ON v.id_vehicule = a.id_vehicule "
                . "INNER JOIN utilisateurs u ON u.id_utilisateur = ch.id_utilisateur "
                . "WHERE ch.id_utilisateur = :driver_id AND u.statut = 'actif' AND a.statut = 'active' "
                . "AND a.date_fin IS NULL AND v.statut = 'affecte' "
                . "AND ch.date_validite_permis IS NOT NULL "
                . "AND ch.date_validite_permis >= CURRENT_DATE() FOR UPDATE"
            );
            $assignment->execute(['driver_id' => (int) $_SESSION['id']]);
            if ($assignment->fetchColumn() === false) {
                throw new RuntimeException('Vous devez avoir un véhicule actif et un permis valide pour accepter une course.');
            }

            $accept = $pdo->prepare(
                "UPDATE commandes SET statut = 'acceptee', id_chauffeur = :driver_id "
                . "WHERE id_commande = :order_id AND type_service = 'taxi' "
                . "AND statut = 'en_attente_validation' AND id_chauffeur IS NULL"
            );
            $accept->execute([
                'driver_id' => (int) $_SESSION['id'],
                'order_id' => $orderId,
            ]);
            if ($accept->rowCount() !== 1) {
                throw new RuntimeException('Cette demande a déjà été traitée ou attend encore la validation du paiement.');
            }
            $pdo->commit();
            $message = 'Demande acceptée.';
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $message = $exception instanceof PDOException
                ? 'Impossible de traiter la demande pour le moment.'
                : $exception->getMessage();
            if ($exception instanceof PDOException) {
                error_log('[FASO-TAXI chauffeur] ' . $exception->getMessage());
            }
        }
    }
}

$query = $pdo->prepare(
    "SELECT c.id_commande, c.date_reservation, c.montant_estime, "
    . "t.lieu_depart, t.destination, t.nombre_passagers, "
    . "CONCAT(u.prenom, ' ', u.nom) AS nom_client, u.telephone "
    . "FROM commandes c "
    . "INNER JOIN courses_taxi t ON t.id_commande = c.id_commande "
    . "INNER JOIN utilisateurs u ON u.id_utilisateur = c.id_client "
    . "WHERE c.type_service = 'taxi' AND c.statut = 'en_attente_validation' "
    . "AND c.id_chauffeur IS NULL ORDER BY c.date_reservation ASC"
);
$query->execute();
$demandes = $query->fetchAll(PDO::FETCH_ASSOC);

function chauffeur_demande_e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Demandes de courses</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body class="page-demandes">
<header class="entete">
    <h1>Demandes de courses</h1>
    <nav class="menu">
        <a href="course.php">Mes courses</a>
        <a href="../profil.php">Mon profil</a>
        <form method="post" action="../deconnexion.php">
            <input type="hidden" name="csrf_token" value="<?= chauffeur_demande_e(app_csrf_token()) ?>">
            <button type="submit" class="bouton bouton-secondaire">Se déconnecter</button>
        </form>
    </nav>
</header>
<main class="conteneur">
    <?php if ($message !== ''): ?><p class="message"><?= chauffeur_demande_e($message) ?></p><?php endif; ?>
    <?php if ($demandes === []): ?>
        <p class="message">Aucune demande validée en attente.</p>
    <?php else: ?>
        <table class="tableau">
            <thead><tr><th>Date</th><th>Client</th><th>Téléphone</th><th>Départ</th><th>Destination</th><th>Passagers</th><th>Montant estimé</th><th>Action</th></tr></thead>
            <tbody>
            <?php foreach ($demandes as $demande): ?>
                <tr>
                    <td><?= chauffeur_demande_e($demande['date_reservation']) ?></td>
                    <td><?= chauffeur_demande_e($demande['nom_client']) ?></td>
                    <td><?= chauffeur_demande_e($demande['telephone']) ?></td>
                    <td><?= chauffeur_demande_e($demande['lieu_depart']) ?></td>
                    <td><?= chauffeur_demande_e($demande['destination']) ?></td>
                    <td><?= chauffeur_demande_e($demande['nombre_passagers']) ?></td>
                    <td><?= chauffeur_demande_e($demande['montant_estime']) ?> FCFA</td>
                    <td><form method="post">
                        <input type="hidden" name="csrf_token" value="<?= chauffeur_demande_e(app_csrf_token()) ?>">
                        <input type="hidden" name="reservation_id" value="<?= chauffeur_demande_e($demande['id_commande']) ?>">
                        <button class="bouton bouton-principal" name="action" value="accepter">Accepter</button>
                    </form></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</main>
</body>
</html>
