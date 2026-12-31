<?php
require_once '../config/database.php'; 
require_once '../includes/colis_fonctions.php';
require_once '../includes/security.php';
require_once '../includes/tariff_repository.php';

// Seul un client peut accéder à cette page
$id_client = colis_verifier_role('client');

$localite_retrait = '';
$destination = '';
$nom_destinataire = '';
$tel_destinataire = '';
$description = '';
$date_saisie = '';
$erreurs = array();

$req = $pdo->prepare("SELECT nom, prenom, tel AS telephone FROM utilisateur WHERE id_utilisateur = ?");
$req->execute(array($id_client));
$expediteur = $req->fetch(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    app_verify_csrf();

    $localite_retrait = colis_post('localite_retrait');
    $destination = colis_post('destination');
    $nom_destinataire = colis_post('nom_destinataire');
    $tel_destinataire = colis_post('Tel_destinataire');
    $description = colis_post('Description');
    $date_saisie = colis_post('Date_souhaitee');

    if ($localite_retrait == '' || strlen($localite_retrait) > 150) {
        $erreurs[] = "L'adresse de récupération est obligatoire (150 caractères maximum).";
    }
    if ($destination == '' || strlen($destination) > 150) {
        $erreurs[] = "L'adresse de livraison est obligatoire (150 caractères maximum).";
    }
    if ($nom_destinataire == '' || strlen($nom_destinataire) > 100) {
        $erreurs[] = "Le nom du destinataire est obligatoire (100 caractères maximum).";
    }
    if (!preg_match('/^[0-9+ ]{8,20}$/', $tel_destinataire)) {
        $erreurs[] = "Le numéro de téléphone du destinataire est invalide.";
    }
    if ($description == '' || strlen($description) > 1000) {
        $erreurs[] = "La description du colis est obligatoire (1000 caractères maximum).";
    }

    $date_souhaitee = null;
    $dateTarif = date('Y-m-d');
    if ($date_saisie != '') {
        $dateObj = DateTime::createFromFormat('!Y-m-d\TH:i', $date_saisie);
        $dateErrors = DateTime::getLastErrors();
        if (
            $dateObj === false
            || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
            || $dateObj->format('Y-m-d\TH:i') !== $date_saisie
        ) {
            $erreurs[] = "La date souhaitée est invalide.";
        } elseif ($dateObj < new DateTime()) {
            $erreurs[] = "La date souhaitée ne peut pas être dans le passé.";
        } else {
            $date_souhaitee = $dateObj->format('Y-m-d H:i:s');
            $dateTarif = $dateObj->format('Y-m-d');
        }
    }

    if (count($erreurs) == 0) {
        try {
            $tarif = (new TariffRepository($pdo))->findApplicable('colis', $dateTarif);
            $montantEstime = (int) round((float) $tarif['prix_base']);
            if ($montantEstime < 0 || $montantEstime > 9999999999) {
                $erreurs[] = "Le tarif actif du service colis est invalide.";
            }
        } catch (ApplicableTariffNotFoundException | AmbiguousApplicableTariffException $exception) {
            $erreurs[] = $exception->getMessage();
        }
    }

    if (count($erreurs) == 0) {
        try {
            $pdo->beginTransaction();

            $req = $pdo->prepare(
                "INSERT INTO commande (id_utilisateur, type_service, id_tarif, date_souhaitee, montant_estime) "
                . "VALUES (?, 'colis', ?, ?, ?)"
            );
            $req->execute(array($id_client, $tarif['id_tarif'], $date_souhaitee, $montantEstime));
            $id_commande = $pdo->lastInsertId();

            $req = $pdo->prepare(
                'INSERT INTO colis (id_commande, localite_retrait, destination, nom_destinataire, Tel_destinataire, Description) '
                . 'VALUES (?, ?, ?, ?, ?, ?)'
            );
            $req->execute(array($id_commande, $localite_retrait, $destination, $nom_destinataire, $tel_destinataire, $description));

            $pdo->commit();

            colis_message("Votre demande d'envoi de colis a bien été enregistrée.");
            header('Location: mes_colis.php');
            exit();

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $erreurs[] = "Erreur lors de l'enregistrement. Veuillez réessayer.";
        }
    }
}

$titre_page = 'Envoyer un colis';
$liens = array('Taxi' => 'reserver_taxi.php', 'Mes colis' => 'mes_colis.php', 'Paiements' => 'paiement.php', 'Mon profil' => '../profil.php', 'Déconnexion' => COLIS_PAGE_LOGOUT);
include '../includes/entete.php';
?>

<?php if (count($erreurs) > 0) { ?>
    <div class="alerte alerte-erreur">
        <ul>
            <?php foreach ($erreurs as $erreur) { ?>
                <li><?php echo colis_e($erreur); ?></li>
            <?php } ?>
        </ul>
    </div>
<?php } ?>

<form method="post" action="envoyer_colis.php" class="formulaire carte">
    <input type="hidden" name="csrf_token" value="<?php echo colis_e(app_csrf_token()); ?>">

    <fieldset>
        <legend>Expéditeur</legend>
        <p><?php echo colis_e($expediteur['prenom'] . ' ' . $expediteur['nom']); ?> - <?php echo colis_e($expediteur['telephone']); ?></p>
    </fieldset>

    <fieldset>
        <legend>Récupération et livraison</legend>

        <label for="localite_retrait">Adresse de récupération</label>
        <input type="text" id="localite_retrait" name="localite_retrait" maxlength="150" value="<?php echo colis_e($localite_retrait); ?>">

        <label for="destination">Adresse de livraison</label>
        <input type="text" id="destination" name="destination" maxlength="150" value="<?php echo colis_e($destination); ?>">

        <label for="Date_souhaitee">Date et heure souhaitées (facultatif)</label>
        <input type="datetime-local" id="Date_souhaitee" name="Date_souhaitee" value="<?php echo colis_e($date_saisie); ?>">
    </fieldset>

    <fieldset>
        <legend>Destinataire</legend>

        <label for="nom_destinataire">Nom du destinataire</label>
        <input type="text" id="nom_destinataire" name="nom_destinataire" maxlength="100" value="<?php echo colis_e($nom_destinataire); ?>">

        <label for="Tel_destinataire">Téléphone du destinataire</label>
        <input type="tel" id="Tel_destinataire" name="Tel_destinataire" maxlength="20" value="<?php echo colis_e($tel_destinataire); ?>">
    </fieldset>

    <fieldset>
        <legend>Colis</legend>

        <label for="Description">Description du colis</label>
        <textarea id="Description" name="Description" rows="4" maxlength="1000"><?php echo colis_e($description); ?></textarea>
    </fieldset>

    <button type="submit" class="btn btn-principal">Envoyer la demande</button>
</form>

<?php include '../includes/pied.php'; ?>
