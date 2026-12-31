<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/colis_fonctions.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/tariff_repository.php';

$idClient = colis_verifier_role('client');
$adresseRecuperation = '';
$adresseLivraison = '';
$nomDestinataire = '';
$telephoneDestinataire = '';
$description = '';
$dateSaisie = '';
$errors = [];

$senderQuery = $pdo->prepare(
    'SELECT nom, prenom, telephone FROM utilisateurs WHERE id_utilisateur = :id'
);
$senderQuery->execute(['id' => $idClient]);
$sender = $senderQuery->fetch(PDO::FETCH_ASSOC);
if ($sender === false) {
    http_response_code(404);
    exit('Compte client introuvable.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    app_verify_csrf();
    $adresseRecuperation = colis_post('localite_retrait');
    $adresseLivraison = colis_post('destination');
    $nomDestinataire = colis_post('nom_destinataire');
    $telephoneDestinataire = colis_post('Tel_destinataire');
    $description = colis_post('Description');
    $dateSaisie = colis_post('Date_souhaitee');

    if ($adresseRecuperation === '' || mb_strlen($adresseRecuperation, 'UTF-8') > 255) {
        $errors[] = 'L’adresse de récupération est obligatoire (255 caractères maximum).';
    }
    if ($adresseLivraison === '' || mb_strlen($adresseLivraison, 'UTF-8') > 255) {
        $errors[] = 'L’adresse de livraison est obligatoire (255 caractères maximum).';
    }
    if ($nomDestinataire === '' || mb_strlen($nomDestinataire, 'UTF-8') > 150) {
        $errors[] = 'Le nom du destinataire est obligatoire (150 caractères maximum).';
    }
    if (!preg_match('/^[0-9+ ]{8,20}$/D', $telephoneDestinataire)) {
        $errors[] = 'Le numéro du destinataire est invalide.';
    }
    if ($description === '') {
        $errors[] = 'La description du colis est obligatoire.';
    }

    $dateReservation = null;
    $tariffDate = date('Y-m-d');
    if ($dateSaisie !== '') {
        $date = DateTime::createFromFormat('!Y-m-d\TH:i', $dateSaisie);
        $dateErrors = DateTime::getLastErrors();
        if (
            $date === false
            || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
            || $date->format('Y-m-d\TH:i') !== $dateSaisie
            || $date < new DateTime()
        ) {
            $errors[] = 'La date souhaitée est invalide ou passée.';
        } else {
            $dateReservation = $date->format('Y-m-d H:i:s');
            $tariffDate = $date->format('Y-m-d');
        }
    }

    $amount = null;
    if ($errors === []) {
        try {
            $tariff = (new TariffRepository($pdo))->findApplicable('colis', $tariffDate);
            $amount = (int) round((float) $tariff['prix_base']);
            if ($amount < 1 || $amount > 99999999999999) {
                $errors[] = 'Le tarif colis configuré est invalide.';
            }
        } catch (Throwable $exception) {
            $errors[] = $exception->getMessage();
        }
    }

    if ($errors === []) {
        try {
            $pdo->beginTransaction();
            $orderInsert = $pdo->prepare(
                "INSERT INTO commandes (id_client, type_service, date_reservation, montant_estime) "
                . "VALUES (:client_id, 'colis', :reservation_date, :amount)"
            );
            $orderInsert->execute([
                'client_id' => $idClient,
                'reservation_date' => $dateReservation,
                'amount' => $amount,
            ]);
            $orderId = (int) $pdo->lastInsertId();

            $parcelInsert = $pdo->prepare(
                'INSERT INTO colis (id_commande, nom_expediteur, telephone_expediteur, '
                . 'nom_destinataire, telephone_destinataire, adresse_recuperation, adresse_livraison, description) '
                . 'VALUES (:order_id, :sender_name, :sender_phone, :recipient_name, :recipient_phone, '
                . ':pickup_address, :delivery_address, :description)'
            );
            $parcelInsert->execute([
                'order_id' => $orderId,
                'sender_name' => $sender['prenom'] . ' ' . $sender['nom'],
                'sender_phone' => $sender['telephone'],
                'recipient_name' => $nomDestinataire,
                'recipient_phone' => $telephoneDestinataire,
                'pickup_address' => $adresseRecuperation,
                'delivery_address' => $adresseLivraison,
                'description' => $description,
            ]);
            $pdo->commit();

            colis_message('Votre demande de livraison a bien été enregistrée.');
            header('Location: mes_colis.php');
            exit;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[FASO-TAXI parcel booking] ' . $exception->getMessage());
            $errors[] = 'Erreur lors de l’enregistrement. Veuillez réessayer.';
        }
    }
}

$titre_page = 'Envoyer un colis';
$liens = [
    'Taxi' => 'reserver_taxi.php',
    'Mes colis' => 'mes_colis.php',
    'Paiements' => 'paiement.php',
    'Mon profil' => '../profil.php',
    'Déconnexion' => COLIS_PAGE_LOGOUT,
];
include __DIR__ . '/../includes/entete.php';
?>

<?php if ($errors !== []): ?>
    <div class="alerte alerte-erreur"><ul>
        <?php foreach ($errors as $error): ?><li><?= colis_e($error) ?></li><?php endforeach; ?>
    </ul></div>
<?php endif; ?>

<form method="post" action="envoyer_colis.php" class="formulaire carte">
    <input type="hidden" name="csrf_token" value="<?= colis_e(app_csrf_token()) ?>">
    <fieldset>
        <legend>Expéditeur</legend>
        <p><?= colis_e($sender['prenom'] . ' ' . $sender['nom']) ?> — <?= colis_e($sender['telephone']) ?></p>
    </fieldset>
    <fieldset>
        <legend>Récupération et livraison</legend>
        <label for="localite_retrait">Adresse de récupération</label>
        <input type="text" id="localite_retrait" name="localite_retrait" maxlength="255" required value="<?= colis_e($adresseRecuperation) ?>">
        <label for="destination">Adresse de livraison</label>
        <input type="text" id="destination" name="destination" maxlength="255" required value="<?= colis_e($adresseLivraison) ?>">
        <label for="Date_souhaitee">Date et heure souhaitées (facultatif)</label>
        <input type="datetime-local" id="Date_souhaitee" name="Date_souhaitee" value="<?= colis_e($dateSaisie) ?>">
    </fieldset>
    <fieldset>
        <legend>Destinataire</legend>
        <label for="nom_destinataire">Nom du destinataire</label>
        <input type="text" id="nom_destinataire" name="nom_destinataire" maxlength="150" required value="<?= colis_e($nomDestinataire) ?>">
        <label for="Tel_destinataire">Téléphone du destinataire</label>
        <input type="tel" id="Tel_destinataire" name="Tel_destinataire" maxlength="20" required value="<?= colis_e($telephoneDestinataire) ?>">
    </fieldset>
    <fieldset>
        <legend>Colis</legend>
        <label for="Description">Description du colis</label>
        <textarea id="Description" name="Description" rows="4" required><?= colis_e($description) ?></textarea>
    </fieldset>
    <button type="submit" class="btn btn-principal">Envoyer la demande</button>
</form>
<?php include __DIR__ . '/../includes/pied.php'; ?>
