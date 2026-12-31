<?php
session_start();
require_once '../config/database.php';
require_once '../includes/security.php';
if (!isset($_SESSION['id']) || $_SESSION['role'] !== 'chauffeur') {
    header('Location: ../connexion.php');
    exit;
}
$statuts = [
    'acceptee' => 'Acceptée',
    'en_cours' => 'En cours',
    'terminee' => 'Terminée'
];
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    app_verify_csrf();
    $id = filter_var(
        $_POST['reservation_id'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    $etapes = [
        'demarrer' => ['acceptee', 'en_cours'],
        'terminer' => ['en_cours', 'terminee']
    ];
    if ($id !== false && isset($etapes[$action])) {
        [$ancien, $nouveau] = $etapes[$action];
        // Le permis doit être valide au démarrage, mais son expiration ne doit
        // pas empêcher le chauffeur de terminer une course déjà commencée.
        $controlePermis = $action === 'demarrer'
            ? " AND EXISTS (SELECT 1 FROM chauffeurs ch "
                . "WHERE ch.id_utilisateur = commande.id_chauffeur "
                . "AND ch.date_validite_permis IS NOT NULL "
                . "AND ch.date_validite_permis >= CURRENT_DATE())"
            : '';

        $requete = $pdo->prepare(
            "UPDATE commande SET statut = ?, "
            . "montant_final = IF(? = 'terminee', montant_estime, montant_final) "
            . "WHERE id_commande = ? AND type_service = 'taxi' AND id_chauffeur = ? AND statut = ? "
            . "AND EXISTS (SELECT 1 FROM affectations_vehicules a "
            . "INNER JOIN chauffeurs ch ON ch.id_chauffeur = a.id_chauffeur "
            . "INNER JOIN vehicules v ON v.id_vehicule = a.id_vehicule "
            . "WHERE ch.id_utilisateur = commande.id_chauffeur "
            . "AND a.id_vehicule = commande.id_vehicule AND a.statut = 'active' "
            . "AND a.date_fin IS NULL AND v.statut = 'affecte')"
            . $controlePermis
        );
        $requete->execute([$nouveau, $nouveau, $id, $_SESSION['id'], $ancien]);
        $message = $requete->rowCount() > 0 ? 'Statut mis à jour.' : 'Mise à jour impossible : vérifiez le statut de la course, l’affectation active et la validité du permis au démarrage.';
    }
}
$requete = $pdo->prepare("SELECT c.*, t.*, CONCAT(u.prenom, ' ', u.nom) AS nom_client, u.tel AS telephone FROM commande c INNER JOIN course_taxi t ON t.id_commande = c.id_commande INNER JOIN utilisateur u ON u.id_utilisateur = c.id_utilisateur WHERE c.type_service = 'taxi' AND c.id_chauffeur = ? AND c.statut IN ('acceptee', 'en_cours', 'terminee') ORDER BY c.date_souhaitee DESC");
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
                            <td class="statut statut-<?= e($course['statut']) ?>"><?= e($statuts[$course['statut']]) ?></td>
                            <td>
                                <?php if ($course['statut'] !== 'terminee'): ?>
                                    <form name="form_course" class="formulaire-action" action="course.php" method="post">
                                        <input type="hidden" name="csrf_token" value="<?= e(app_csrf_token()) ?>">
                                        <input type="hidden" name="reservation_id" value="<?= e($course['id_commande']) ?>">
                                        <?php if ($course['statut'] === 'acceptee'): ?>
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
