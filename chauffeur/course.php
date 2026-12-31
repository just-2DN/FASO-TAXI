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
$labels = ['acceptee' => 'Acceptée', 'en_cours' => 'En cours', 'terminee' => 'Terminée'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    app_verify_csrf();
    $orderId = filter_var($_POST['reservation_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    $transitions = ['demarrer' => ['acceptee', 'en_cours'], 'terminer' => ['en_cours', 'terminee']];

    if ($orderId === false || !isset($transitions[$action])) {
        $message = 'Action ou course invalide.';
    } else {
        [$oldStatus, $newStatus] = $transitions[$action];
        $permitCondition = $action === 'demarrer'
            ? "AND EXISTS (SELECT 1 FROM chauffeurs ch "
                . "WHERE ch.id_utilisateur = commandes.id_chauffeur "
                . "AND ch.date_validite_permis IS NOT NULL "
                . "AND ch.date_validite_permis >= CURRENT_DATE()) "
            : '';

        $update = $pdo->prepare(
            "UPDATE commandes SET statut = :new_status, "
            . "montant_final = CASE WHEN :finished = 'terminee' THEN montant_estime ELSE montant_final END "
            . "WHERE id_commande = :order_id AND type_service = 'taxi' "
            . "AND id_chauffeur = :driver_id AND statut = :old_status "
            . "AND EXISTS (SELECT 1 FROM affectations_vehicules a "
            . "INNER JOIN chauffeurs ch ON ch.id_chauffeur = a.id_chauffeur "
            . "INNER JOIN vehicules v ON v.id_vehicule = a.id_vehicule "
            . "WHERE ch.id_utilisateur = commandes.id_chauffeur "
            . "AND a.statut = 'active' AND a.date_fin IS NULL AND v.statut = 'affecte') "
            . $permitCondition
        );
        $update->execute([
            'new_status' => $newStatus,
            'finished' => $newStatus,
            'order_id' => $orderId,
            'driver_id' => (int) $_SESSION['id'],
            'old_status' => $oldStatus,
        ]);
        $message = $update->rowCount() === 1
            ? 'Statut de la course mis à jour.'
            : 'Mise à jour impossible : vérifiez la course, votre affectation et la validité du permis.';
    }
}

$query = $pdo->prepare(
    "SELECT c.id_commande, c.date_reservation, c.montant_estime, c.montant_final, c.statut, "
    . "t.lieu_depart, t.destination, t.nombre_passagers, "
    . "CONCAT(u.prenom, ' ', u.nom) AS nom_client, u.telephone "
    . "FROM commandes c "
    . "INNER JOIN courses_taxi t ON t.id_commande = c.id_commande "
    . "INNER JOIN utilisateurs u ON u.id_utilisateur = c.id_client "
    . "WHERE c.type_service = 'taxi' AND c.id_chauffeur = :driver_id "
    . "AND c.statut IN ('acceptee', 'en_cours', 'terminee') "
    . "ORDER BY c.date_reservation DESC"
);
$query->execute(['driver_id' => (int) $_SESSION['id']]);
$courses = $query->fetchAll(PDO::FETCH_ASSOC);

function chauffeur_course_e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mes courses</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body class="page-courses">
<header class="entete">
    <h1>Mes courses</h1>
    <nav class="menu">
        <a href="demandes.php">Demandes validées</a>
        <a href="../profil.php">Mon profil</a>
        <form method="post" action="../deconnexion.php">
            <input type="hidden" name="csrf_token" value="<?= chauffeur_course_e(app_csrf_token()) ?>">
            <button type="submit" class="bouton bouton-secondaire">Se déconnecter</button>
        </form>
    </nav>
</header>
<main class="conteneur">
    <?php if ($message !== ''): ?><p class="message"><?= chauffeur_course_e($message) ?></p><?php endif; ?>
    <?php if ($courses === []): ?>
        <p class="message">Aucune course pour le moment.</p>
    <?php else: ?>
        <table class="tableau">
            <thead><tr><th>Date</th><th>Client</th><th>Téléphone</th><th>Départ</th><th>Destination</th><th>Passagers</th><th>Montant</th><th>Statut</th><th>Action</th></tr></thead>
            <tbody>
            <?php foreach ($courses as $course): ?>
                <tr>
                    <td><?= chauffeur_course_e($course['date_reservation']) ?></td>
                    <td><?= chauffeur_course_e($course['nom_client']) ?></td>
                    <td><?= chauffeur_course_e($course['telephone']) ?></td>
                    <td><?= chauffeur_course_e($course['lieu_depart']) ?></td>
                    <td><?= chauffeur_course_e($course['destination']) ?></td>
                    <td><?= chauffeur_course_e($course['nombre_passagers']) ?></td>
                    <td><?= chauffeur_course_e($course['montant_final'] ?? $course['montant_estime']) ?> FCFA</td>
                    <td><?= chauffeur_course_e($labels[$course['statut']] ?? $course['statut']) ?></td>
                    <td>
                    <?php if ($course['statut'] === 'acceptee' || $course['statut'] === 'en_cours'): ?>
                        <form method="post">
                            <input type="hidden" name="csrf_token" value="<?= chauffeur_course_e(app_csrf_token()) ?>">
                            <input type="hidden" name="reservation_id" value="<?= chauffeur_course_e($course['id_commande']) ?>">
                            <button class="bouton bouton-principal" name="action" value="<?= $course['statut'] === 'acceptee' ? 'demarrer' : 'terminer' ?>">
                                <?= $course['statut'] === 'acceptee' ? 'Démarrer' : 'Terminer' ?>
                            </button>
                        </form>
                    <?php else: ?>Terminée<?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</main>
</body>
</html>
