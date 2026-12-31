<?php
session_start();
require_once '../config/database.php';
if (!isset($_SESSION['id']) || $_SESSION['role'] !== 'client') {
    header('Location: ../connexion.php');
    exit;
}
if (empty($_SESSION['token'])) {
    $_SESSION['token'] = bin2hex(random_bytes(32));
}
const PRISE_EN_CHARGE = 500;
const PRIX_PAR_KM = 250;
$depart = $destination = $date = $heure = $distance = $passagers = '';
$tarif = null;
$erreurs = [];
$succes = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['token'], $_POST['token'] ?? '')) {
        die('Requête invalide.');
    }
    $depart      = trim($_POST['depart'] ?? '');
    $destination = trim($_POST['destination'] ?? '');
    $date        = $_POST['date'] ?? '';
    $heure       = $_POST['heure'] ?? '';
    $distance    = $_POST['distance'] ?? '';
    $passagers   = $_POST['passagers'] ?? '';
    if ($depart === '') {
        $erreurs[] = 'Indiquez le lieu de départ.';
    }
    if ($destination === '') {
        $erreurs[] = 'Indiquez la destination.';
    }
    $moment = DateTime::createFromFormat('Y-m-d H:i', "$date $heure");
    if (!$moment || $moment < new DateTime()) {
        $erreurs[] = 'Choisissez une date et une heure à venir.';
    }
    if (!is_numeric($distance) || $distance <= 0 || $distance > 500) {
        $erreurs[] = 'Indiquez une distance entre 0 et 500 km.';
    }
    if (filter_var($passagers, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 8]]) === false) {
        $erreurs[] = 'Indiquez entre 1 et 8 passagers.';
    }
    if (empty($erreurs)) {
        $tarif = (int) round(PRISE_EN_CHARGE + $distance * PRIX_PAR_KM);
        if (($_POST['action'] ?? '') === 'reserver') {
            $pdo->beginTransaction();
            $requete = $pdo->prepare("INSERT INTO commande (id_utilisateur, date_creation, date_souhaitee, montant_estime) VALUES (?, NOW(), ?, ?)");
            $requete->execute([$_SESSION['id'], $moment->format('Y-m-d H:i:00'), $tarif]);
            $requete = $pdo->prepare("INSERT INTO course_taxi (id_commande, localite_depart, destination, nombre_passagers, statut_course) VALUES (?, ?, ?, ?, 'en_attente')");
            $requete->execute([$pdo->lastInsertId(), $depart, $destination, $passagers]);
            $pdo->commit();
            $succes = 'Votre réservation est enregistrée. Tarif estimé : ' . $tarif . ' FCFA.';
            $depart = $destination = $date = $heure = $distance = $passagers = '';
            $tarif = null;
        }
    }
}
function e($texte) {
    return htmlspecialchars((string) $texte, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Réserver un taxi</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body class="page-reservation">
    <header class="entete">
        <h1>Réserver un taxi</h1>
        <nav class="menu">
            <a href="envoyer_colis.php">Envoyer un colis</a>
            <a href="mes_colis.php">Mes colis</a>
            <a href="mes_reservations.php">Mes réservations</a>
            <a href="../profil.php">Mon profil</a>
            <a href="../deconnexion.php">Se déconnecter</a>
        </nav>
    </header>
    <main class="conteneur">
        <?php if ($succes): ?>
            <p class="message message-succes"><?= e($succes) ?></p>
        <?php endif; ?>
        <?php if ($erreurs): ?>
            <ul class="message message-erreur">
                <?php foreach ($erreurs as $erreur): ?>
                    <li><?= e($erreur) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <form name="form_reservation" id="form-reservation" class="formulaire" action="reserver_taxi.php" method="post">
            <input type="hidden" name="token" value="<?= e($_SESSION['token']) ?>">
            <fieldset class="groupe">
                <legend>Trajet</legend>
                <div class="champ">
                    <label for="depart">Lieu de départ</label>
                    <input type="text" id="depart" name="depart" maxlength="150" value="<?= e($depart) ?>" required>
                </div>
                <div class="champ">
                    <label for="destination">Destination</label>
                    <input type="text" id="destination" name="destination" maxlength="150" value="<?= e($destination) ?>" required>
                </div>
                <div class="champ">
                    <label for="distance">Distance approximative (km)</label>
                    <input type="number" id="distance" name="distance" min="0.1" max="500" step="0.1" value="<?= e($distance) ?>" required>
                </div>
                <div class="champ">
                    <label for="passagers">Nombre de passagers</label>
                    <input type="number" id="passagers" name="passagers" min="1" max="8" value="<?= e($passagers) ?>" required>
                </div>
            </fieldset>
            <fieldset class="groupe">
                <legend>Date et heure</legend>
                <div class="champ">
                    <label for="date">Date</label>
                    <input type="date" id="date" name="date" min="<?= date('Y-m-d') ?>" value="<?= e($date) ?>" required>
                </div>
                <div class="champ">
                    <label for="heure">Heure</label>
                    <input type="time" id="heure" name="heure" value="<?= e($heure) ?>" required>
                </div>
            </fieldset>
            <?php if ($tarif !== null): ?>
                <p class="tarif">Tarif estimé : <strong><?= e($tarif) ?> FCFA</strong></p>
            <?php endif; ?>
            <div class="actions">
                <button type="submit" class="bouton bouton-secondaire" name="action" value="estimer">Estimer le tarif</button>
                <button type="submit" class="bouton bouton-principal" name="action" value="reserver">Réserver</button>
            </div>
        </form>
    </main>
</body>
</html>
