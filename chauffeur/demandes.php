<?php
session_start();
require_once '../config/database.php';
if (!isset($_SESSION['id']) || $_SESSION['role'] !== 'chauffeur') {
    header('Location: ../connexion.php');
    exit;
}
if (empty($_SESSION['token'])) {
    $_SESSION['token'] = bin2hex(random_bytes(32));
}
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['token'], $_POST['token'] ?? '')) {
        die('Requête invalide.');
    }
    $id = (int) ($_POST['reservation_id'] ?? 0);
    $action = $_POST['action'] ?? '';
    if ($id > 0 && ($action === 'accepter' || $action === 'refuser')) {
        $statut = $action === 'accepter' ? 'acceptee' : 'refusee';
        $requete = $pdo->prepare("UPDATE commande c INNER JOIN course_taxi t ON t.id_commande = c.id_commande SET t.statut_course = ?, c.id_chauffeur = ? WHERE c.id_commande = ? AND t.statut_course = 'en_attente'");
        $requete->execute([$statut, $_SESSION['id'], $id]);
        if ($requete->rowCount() === 0) {
            $message = 'Cette demande a déjà été traitée.';
        } else {
            $message = $action === 'accepter' ? 'Demande acceptée.' : 'Demande refusée.';
        }
    }
}
$demandes = $pdo->query("SELECT c.*, t.*, CONCAT(u.prenom, ' ', u.nom) AS nom_client, u.tel AS telephone FROM commande c INNER JOIN course_taxi t ON t.id_commande = c.id_commande INNER JOIN utilisateur u ON u.id_utilisateur = c.id_utilisateur WHERE t.statut_course = 'en_attente' ORDER BY c.date_souhaitee ASC")->fetchAll(PDO::FETCH_ASSOC);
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
            <a href="../deconnexion.php">Se déconnecter</a>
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
                                    <input type="hidden" name="token" value="<?= e($_SESSION['token']) ?>">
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
