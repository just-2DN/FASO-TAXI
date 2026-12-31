<?php
session_start();
require_once '../config/database.php';
require_once '../includes/security.php';
if (!isset($_SESSION['id']) || $_SESSION['role'] !== 'chauffeur') {
    header('Location: ../connexion.php');
    exit;
}
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    app_verify_csrf();
    $id = filter_var(
        $_POST['reservation_id'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    if ($id !== false && ($action === 'accepter' || $action === 'refuser')) {
        $requete = null;
        if ($action === 'accepter') {
            $pdo->beginTransaction();
            try {
                $affectation = $pdo->prepare(
                    "SELECT a.id_vehicule FROM affectations_vehicules a "
                    . "INNER JOIN chauffeurs ch ON ch.id_chauffeur = a.id_chauffeur "
                    . "INNER JOIN vehicules v ON v.id_vehicule = a.id_vehicule "
                    . "WHERE ch.id_utilisateur = ? AND a.statut = 'active' "
                    . "AND v.statut = 'affecte' FOR UPDATE"
                );
                $affectation->execute([$_SESSION['id']]);
                $idVehicule = $affectation->fetchColumn();
                if ($idVehicule === false) {
                    $pdo->rollBack();
                    $message = 'Vous devez avoir un véhicule actif pour accepter une course.';
                } else {
                    $requete = $pdo->prepare(
                        "UPDATE commande SET statut = 'acceptee', id_chauffeur = ?, id_vehicule = ? "
                        . "WHERE id_commande = ? AND type_service = 'taxi' AND statut = 'en_attente'"
                    );
                    $requete->execute([$_SESSION['id'], $idVehicule, $id]);
                    $pdo->commit();
                }
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }
        } else {
            $requete = $pdo->prepare(
                "UPDATE commande SET statut = 'refusee' "
                . "WHERE id_commande = ? AND type_service = 'taxi' AND statut = 'en_attente'"
            );
            $requete->execute([$id]);
        }
        if ($requete !== null) {
            if ($requete->rowCount() === 0) {
                $message = 'Cette demande a déjà été traitée.';
            } else {
                $message = $action === 'accepter' ? 'Demande acceptée.' : 'Demande refusée.';
            }
        }
    }
}
$demandes = $pdo->query("SELECT c.*, t.*, CONCAT(u.prenom, ' ', u.nom) AS nom_client, u.tel AS telephone FROM commande c INNER JOIN course_taxi t ON t.id_commande = c.id_commande INNER JOIN utilisateur u ON u.id_utilisateur = c.id_utilisateur WHERE c.type_service = 'taxi' AND c.statut = 'en_attente' ORDER BY c.date_souhaitee ASC")->fetchAll(PDO::FETCH_ASSOC);
function e($texte) {
    return htmlspecialchars((string) $texte, ENT_QUOTES, 'UTF-8');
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
                <input type="hidden" name="csrf_token" value="<?= e(app_csrf_token()) ?>">
                <button type="submit" class="bouton bouton-secondaire">Se déconnecter</button>
            </form>
        </nav>
    </header>
    <main class="conteneur">
        <?php if ($message): ?>
            <p class="message"><?= e($message) ?></p>
        <?php endif; ?>
        <?php if (empty($demandes)): ?>
            <p class="message">Aucune demande en attente.</p>
        <?php else: ?>
            <table class="tableau">
                <thead>
                    <tr>
                        <th>Date et heure</th>
                        <th>Client</th>
                        <th>Téléphone</th>
                        <th>Départ</th>
                        <th>Destination</th>
                        <th>Tarif estimé</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($demandes as $demande): ?>
                        <tr>
                            <td><?= e(date('d/m/Y H:i', strtotime($demande['date_souhaitee']))) ?></td>
                            <td><?= e($demande['nom_client']) ?></td>
                            <td><?= e($demande['telephone']) ?></td>
                            <td><?= e($demande['localite_depart']) ?></td>
                            <td><?= e($demande['destination']) ?></td>
                            <td><?= e($demande['montant_estime']) ?> FCFA</td>
                            <td>
                                <form name="form_demande" class="formulaire-action" action="demandes.php" method="post">
                                    <input type="hidden" name="csrf_token" value="<?= e(app_csrf_token()) ?>">
                                    <input type="hidden" name="reservation_id" value="<?= e($demande['id_commande']) ?>">
                                    <button type="submit" class="bouton bouton-principal" name="action" value="accepter">Accepter</button>
                                    <button type="submit" class="bouton bouton-secondaire" name="action" value="refuser">Refuser</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </main>
</body>
</html>
