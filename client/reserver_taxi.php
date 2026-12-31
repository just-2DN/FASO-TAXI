<?php
session_start();
require_once '../config/database.php';
require_once '../includes/security.php';
require_once '../includes/tariff_repository.php';
if (!isset($_SESSION['id']) || $_SESSION['role'] !== 'client') {
    header('Location: ../connexion.php');
    exit;
}
$depart = $destination = $date = $heure = $distance = $passagers = '';
$tarif = null;
$erreurs = [];
$succes = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    app_verify_csrf();
    $depart      = is_string($_POST['depart'] ?? null) ? trim($_POST['depart']) : '';
    $destination = is_string($_POST['destination'] ?? null) ? trim($_POST['destination']) : '';
    $date        = is_string($_POST['date'] ?? null) ? $_POST['date'] : '';
    $heure       = is_string($_POST['heure'] ?? null) ? $_POST['heure'] : '';
    $distance    = is_string($_POST['distance'] ?? null) ? $_POST['distance'] : '';
    $passagers   = is_string($_POST['passagers'] ?? null) ? $_POST['passagers'] : '';
    if ($depart === '' || mb_strlen($depart, 'UTF-8') > 150) {
        $erreurs[] = 'Indiquez un lieu de départ de 150 caractères maximum.';
    }
    if ($destination === '' || mb_strlen($destination, 'UTF-8') > 150) {
        $erreurs[] = 'Indiquez une destination de 150 caractères maximum.';
    }
    $moment = DateTime::createFromFormat('!Y-m-d H:i', "$date $heure");
    $dateErrors = DateTime::getLastErrors();
    if (
        !$moment
        || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
        || $moment->format('Y-m-d H:i') !== "$date $heure"
        || $moment < new DateTime()
    ) {
        $erreurs[] = 'Choisissez une date et une heure à venir.';
    }
    if (
        !is_string($distance)
        || !preg_match('/^[0-9]+(?:\.[0-9]{1,2})?$/D', $distance)
        || (float) $distance <= 0
        || (float) $distance > 500
    ) {
        $erreurs[] = 'Indiquez une distance entre 0 et 500 km.';
    }
    if (filter_var($passagers, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 8]]) === false) {
        $erreurs[] = 'Indiquez entre 1 et 8 passagers.';
    }
    if (empty($erreurs)) {
        try {
            $applicableTariff = (new TariffRepository($pdo))->findApplicable(
                'taxi',
                $moment->format('Y-m-d')
            );
            $tarif = (int) round(
                (float) $applicableTariff['prix_base']
                + (float) ($applicableTariff['prix_par_km'] ?? 0) * (float) $distance
            );
            if ($tarif < 0 || $tarif > 9999999999) {
                $erreurs[] = 'Le tarif calculé dépasse le montant autorisé.';
                $tarif = null;
            }
        } catch (ApplicableTariffNotFoundException | AmbiguousApplicableTariffException $exception) {
            $erreurs[] = $exception->getMessage();
        }

        if (empty($erreurs) && ($_POST['action'] ?? '') === 'reserver') {
            try {
                $pdo->beginTransaction();
                $requete = $pdo->prepare(
                    "INSERT INTO commande (id_utilisateur, type_service, id_tarif, date_souhaitee, montant_estime) "
                    . "VALUES (?, 'taxi', ?, ?, ?)"
                );
                $momentFormate = $moment->format('Y-m-d H:i:00');
                $requete->execute([
                    $_SESSION['id'],
                    $applicableTariff['id_tarif'],
                    $momentFormate,
                    $tarif,
                ]);
                $idCommande = (int) $pdo->lastInsertId();
                $requete = $pdo->prepare(
                    'INSERT INTO course_taxi (id_commande, localite_depart, destination, nombre_passagers) '
                    . 'VALUES (?, ?, ?, ?)'
                );
                $requete->execute([$idCommande, $depart, $destination, $passagers]);
                $pdo->commit();
                $succes = 'Votre réservation est enregistrée. Tarif estimé : ' . $tarif . ' FCFA.';
                $depart = $destination = $date = $heure = $distance = $passagers = '';
                $tarif = null;
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }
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
            <a href="paiement.php">Paiements</a>
            <a href="../profil.php">Mon profil</a>
            <form method="post" action="../deconnexion.php">
                <input type="hidden" name="csrf_token" value="<?= e(app_csrf_token()) ?>">
                <button type="submit" class="bouton bouton-secondaire">Se déconnecter</button>
            </form>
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
            <input type="hidden" name="csrf_token" value="<?= e(app_csrf_token()) ?>">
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
