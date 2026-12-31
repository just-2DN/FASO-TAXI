<?php
session_start();
require_once '../config/database.php';
if (!isset($_SESSION['id']) || $_SESSION['role'] !== 'client') {
    header('Location: ../connexion.php');
    exit;
}
$statuts = [
    'en_attente' => 'En attente',
    'acceptee' => 'Acceptée',
    'refusee' => 'Refusée',
    'en_cours' => 'En cours',
    'terminee' => 'Terminée'
];
$filtre = $_GET['statut'] ?? '';
$sql = "SELECT * FROM commande c INNER JOIN course_taxi t ON t.id_commande = c.id_commande WHERE c.id_utilisateur = ?";
$valeurs = [$_SESSION['id']];
if (isset($statuts[$filtre])) {
    $sql .= " AND t.statut_course = ?";
    $valeurs[] = $filtre;
}
$sql .= " ORDER BY c.date_souhaitee DESC";
$requete = $pdo->prepare($sql);
$requete->execute($valeurs);
$reservations = $requete->fetchAll(PDO::FETCH_ASSOC);
function e($texte) {
    return htmlspecialchars((string) $texte, ENT_QUOTES, 'UTF-8');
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
            <a href="envoyer_colis.php">Envoyer un colis</a>
            <a href="mes_colis.php">Mes colis</a>
            <a href="reserver_taxi.php">Réserver un taxi</a>
            <a href="../profil.php">Mon profil</a>
            <a href="../deconnexion.php">Se déconnecter</a>
        </nav>
    </header>
    <main class="conteneur">
        <form name="form_filtre" id="form-filtre" class="formulaire" action="mes_reservations.php" method="get">
            <div class="champ">
                <label for="statut">Statut</label>
                <select id="statut" name="statut">
                    <option value="">Tous</option>
                    <?php foreach ($statuts as $valeur => $libelle): ?>
                        <option value="<?= e($valeur) ?>" <?= $filtre === $valeur ? 'selected' : '' ?>><?= e($libelle) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="bouton bouton-principal">Filtrer</button>
        </form>
        <?php if (empty($reservations)): ?>
            <p class="message">Aucune réservation trouvée.</p>
        <?php else: ?>
            <table class="tableau">
                <thead>
                    <tr>
                        <th>Date et heure</th>
                        <th>Départ</th>
                        <th>Destination</th>
                        <th>Tarif estimé</th>
                        <th>Statut</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($reservations as $reservation): ?>
                        <tr>
                            <td><?= e(date('d/m/Y H:i', strtotime($reservation['date_souhaitee']))) ?></td>
                            <td><?= e($reservation['localite_depart']) ?></td>
                            <td><?= e($reservation['destination']) ?></td>
                            <td><?= e($reservation['montant_estime']) ?> FCFA</td>
                            <td class="statut statut-<?= e($reservation['statut_course']) ?>"><?= e($statuts[$reservation['statut_course']] ?? $reservation['statut_course']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </main>
</body>
</html>
