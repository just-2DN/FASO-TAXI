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
$statuts = [
    'acceptee' => 'Acceptée',
    'en_cours' => 'En cours',
    'terminee' => 'Terminée'
];
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['token'], $_POST['token'] ?? '')) {
        die('Requête invalide.');
    }
    $id = (int) ($_POST['reservation_id'] ?? 0);
    $action = $_POST['action'] ?? '';
    $etapes = [
        'demarrer' => ['acceptee', 'en_cours'],
        'terminer' => ['en_cours', 'terminee']
    ];
    if ($id > 0 && isset($etapes[$action])) {
        [$ancien, $nouveau] = $etapes[$action];
        $requete = $pdo->prepare("UPDATE commande c INNER JOIN course_taxi t ON t.id_commande = c.id_commande SET t.statut_course = ?, c.montant_final = IF(? = 'terminee', c.montant_estime, c.montant_final) WHERE c.id_commande = ? AND c.id_chauffeur = ? AND t.statut_course = ?");
        $requete->execute([$nouveau, $nouveau, $id, $_SESSION['id'], $ancien]);
        $message = $requete->rowCount() > 0 ? 'Statut mis à jour.' : 'Mise à jour impossible.';
    }
}
$requete = $pdo->prepare("SELECT c.*, t.*, CONCAT(u.prenom, ' ', u.nom) AS nom_client, u.tel AS telephone FROM commande c INNER JOIN course_taxi t ON t.id_commande = c.id_commande INNER JOIN utilisateur u ON u.id_utilisateur = c.id_utilisateur WHERE c.id_chauffeur = ? AND t.statut_course IN ('acceptee', 'en_cours', 'terminee') ORDER BY c.date_souhaitee DESC");
$requete->execute([$_SESSION['id']]);
$courses = $requete->fetchAll(PDO::FETCH_ASSOC);
function e($texte) {
    return htmlspecialchars((string) $texte, ENT_QUOTES, 'UTF-8');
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
            <a href="demandes.php">Demandes en attente</a>
            <a href="../profil.php">Mon profil</a>
            <a href="../deconnexion.php">Se déconnecter</a>
        </nav>
    </header>
    <main class="conteneur">
        <?php if ($message): ?>
            <p class="message"><?= e($message) ?></p>
        <?php endif; ?>
        <?php if (empty($courses)): ?>
            <p class="message">Aucune course pour le moment.</p>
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
                        <th>Statut</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($courses as $course): ?>
                        <tr>
                            <td><?= e(date('d/m/Y H:i', strtotime($course['date_souhaitee']))) ?></td>
                            <td><?= e($course['nom_client']) ?></td>
                            <td><?= e($course['telephone']) ?></td>
                            <td><?= e($course['localite_depart']) ?></td>
                            <td><?= e($course['destination']) ?></td>
                            <td><?= e($course['montant_estime']) ?> FCFA</td>
                            <td class="statut statut-<?= e($course['statut_course']) ?>"><?= e($statuts[$course['statut_course']]) ?></td>
                            <td>
                                <?php if ($course['statut_course'] !== 'terminee'): ?>
                                    <form name="form_course" class="formulaire-action" action="course.php" method="post">
                                        <input type="hidden" name="token" value="<?= e($_SESSION['token']) ?>">
                                        <input type="hidden" name="reservation_id" value="<?= e($course['id_commande']) ?>">
                                        <?php if ($course['statut_course'] === 'acceptee'): ?>
                                            <button type="submit" class="bouton bouton-principal" name="action" value="demarrer">Démarrer</button>
                                        <?php else: ?>
                                            <button type="submit" class="bouton bouton-principal" name="action" value="terminer">Terminer</button>
                                        <?php endif; ?>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </main>
</body>
</html>
