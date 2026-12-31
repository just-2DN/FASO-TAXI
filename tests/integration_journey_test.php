<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$dsn = getenv('FASO_TAXI_TEST_DSN');
$dbUser = getenv('FASO_TAXI_TEST_USER') ?: '';
$dbPassword = getenv('FASO_TAXI_TEST_PASSWORD') ?: '';

if (!is_string($dsn) || !preg_match('/(?:^|;)dbname=faso_taxi_test(?:;|$)/i', $dsn)) {
    throw new RuntimeException(
        'Sécurité : FASO_TAXI_TEST_DSN doit cibler exactement la base dédiée faso_taxi_test.'
    );
}

$pdo = new PDO($dsn, $dbUser, $dbPassword, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
]);

if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== 'faso_taxi_test') {
    throw new RuntimeException('La connexion ne pointe pas vers faso_taxi_test.');
}

$requiredColumns = [
    'utilisateurs' => ['id_utilisateur', 'nom', 'prenom', 'telephone', 'email', 'mot_de_passe', 'role', 'statut'],
    'commandes' => ['id_commande', 'id_client', 'id_chauffeur', 'type_service', 'date_creation', 'date_reservation', 'montant_estime', 'montant_final', 'statut'],
    'chauffeurs' => ['id_chauffeur', 'id_utilisateur', 'numero_permis', 'date_validite_permis', 'statut_disponibilite'],
    'vehicules' => ['id_vehicule', 'immatriculation', 'marque', 'modele', 'nombre_places', 'statut'],
    'affectations_vehicules' => ['id_affectation', 'id_chauffeur', 'id_vehicule', 'date_debut', 'date_fin', 'statut'],
    'courses_taxi' => ['id_course', 'id_commande', 'lieu_depart', 'destination', 'nombre_passagers'],
    'colis' => ['id_colis', 'id_commande', 'nom_expediteur', 'telephone_expediteur', 'nom_destinataire', 'telephone_destinataire', 'adresse_recuperation', 'adresse_livraison', 'description'],
    'tarifs' => ['id_tarif', 'type_service', 'prix_base', 'prix_par_km', 'description', 'date_debut', 'date_fin', 'statut'],
    'paiements' => ['id_paiement', 'id_commande', 'id_administrateur_validation', 'montant', 'type_paiement', 'mode_paiement', 'reference_transaction', 'statut_paiement', 'date_paiement', 'date_validation'],
];

$columnCheck = $pdo->prepare(
    'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS '
    . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name AND COLUMN_NAME = :column_name'
);
foreach ($requiredColumns as $tableName => $columns) {
    foreach ($columns as $columnName) {
        $columnCheck->execute(['table_name' => $tableName, 'column_name' => $columnName]);
        if ((int) $columnCheck->fetchColumn() !== 1) {
            throw new RuntimeException(
                'Schéma de test incompatible : colonne absente ' . $tableName . '.' . $columnName
            );
        }
    }
}

require_once __DIR__ . '/../includes/registration_service.php';
require_once __DIR__ . '/../includes/tariff_repository.php';
require_once __DIR__ . '/../includes/tariff_validator.php';
require_once __DIR__ . '/../includes/tariff_service.php';
require_once __DIR__ . '/../includes/assignment_repository.php';
require_once __DIR__ . '/../includes/assignment_validator.php';
require_once __DIR__ . '/../includes/assignment_service.php';
require_once __DIR__ . '/../includes/payment_repository.php';
require_once __DIR__ . '/../includes/payment_validator.php';
require_once __DIR__ . '/../includes/payment_service.php';
require_once __DIR__ . '/../includes/customer_payment_service.php';

function assertJourney(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function findUnusedTariffDate(PDO $pdo, string $service): string
{
    $query = $pdo->prepare(
        "SELECT COUNT(*) FROM tarifs WHERE type_service = :service AND statut = 'actif' "
        . 'AND date_debut <= :start_date AND (date_fin IS NULL OR date_fin >= :end_date)'
    );
    $candidate = new DateTimeImmutable('+10 years');

    for ($day = 0; $day < 3650; $day++) {
        $date = $candidate->modify('+' . $day . ' days')->format('Y-m-d');
        $query->execute([
            'service' => $service,
            'start_date' => $date,
            'end_date' => $date,
        ]);
        if ((int) $query->fetchColumn() === 0) {
            return $date;
        }
    }

    throw new RuntimeException('Aucune date libre pour créer les tarifs de test.');
}

function insertTestUser(PDO $pdo, string $role, string $suffix): int
{
    $statement = $pdo->prepare(
        'INSERT INTO utilisateurs (nom, prenom, telephone, email, mot_de_passe, role, statut) '
        . 'VALUES (:nom, :prenom, :telephone, :email, :password, :role, :status)'
    );
    $statement->execute([
        'nom' => 'Journey',
        'prenom' => ucfirst($role),
        'telephone' => '77' . random_int(10000000, 99999999),
        'email' => $role . '-' . $suffix . '@example.test',
        'password' => password_hash('Journey-test-' . $suffix, PASSWORD_DEFAULT),
        'role' => $role,
        'status' => 'actif',
    ]);

    return (int) $pdo->lastInsertId();
}

$userIds = [];
$orderIds = [];
$tariffIds = [];
$vehicleId = null;
$driverProfileId = null;
$assignmentId = null;

try {
    $suffix = bin2hex(random_bytes(6));
    $registrationPassword = 'Journey-test-' . $suffix;
    $registration = new RegistrationService($pdo);

    $invalidRejected = false;
    try {
        $registration->register([
            'nom' => 'Test',
            'prenom' => 'Invalid',
            'tel' => '123',
            'email' => '',
            'mot_de_passe' => 'short',
        ]);
    } catch (RegistrationValidationException $exception) {
        $invalidRejected = count($exception->getErrors()) >= 2;
    }
    assertJourney($invalidRejected, 'Le service doit refuser les données d’inscription invalides.');

    $userIds['client'] = $registration->register([
        'nom' => 'Journey',
        'prenom' => 'Client',
        'tel' => '77' . random_int(10000000, 99999999),
        'email' => 'client-' . $suffix . '@example.test',
        'mot_de_passe' => $registrationPassword,
    ]);

    $storedPassword = $pdo->prepare(
        'SELECT mot_de_passe FROM utilisateurs WHERE id_utilisateur = :id'
    );
    $storedPassword->execute(['id' => $userIds['client']]);
    assertJourney(
        password_verify($registrationPassword, (string) $storedPassword->fetchColumn()),
        'Le mot de passe doit être enregistré sous forme hachée.'
    );

    $userIds['chauffeur'] = insertTestUser($pdo, 'chauffeur', $suffix);
    $userIds['livreur'] = insertTestUser($pdo, 'livreur', $suffix);
    $userIds['administrateur'] = insertTestUser($pdo, 'administrateur', $suffix);

    $driverInsert = $pdo->prepare(
        "INSERT INTO chauffeurs (id_utilisateur, numero_permis, date_validite_permis, statut_disponibilite) "
        . "VALUES (:user_id, :permit, '2099-12-31', 'disponible')"
    );
    $driverInsert->execute([
        'user_id' => $userIds['chauffeur'],
        'permit' => 'TEST-PERMIT-' . $suffix,
    ]);
    $driverProfileId = (int) $pdo->lastInsertId();

    $vehicleInsert = $pdo->prepare(
        "INSERT INTO vehicules (immatriculation, marque, modele, nombre_places, statut) "
        . "VALUES (:plate, 'Test', 'Journey', 4, 'disponible')"
    );
    $vehicleInsert->execute(['plate' => 'TEST-' . strtoupper($suffix)]);
    $vehicleId = (int) $pdo->lastInsertId();

    $tariffService = new TariffService(new TariffRepository($pdo), new TariffValidator());
    $taxiDate = findUnusedTariffDate($pdo, 'taxi');
    $taxiTariffId = $tariffService->create([
        'type_service' => 'taxi',
        'prix_base' => '500',
        'prix_par_km' => '100',
        'description' => 'Tarif taxi de test',
        'date_debut' => $taxiDate,
        'date_fin' => $taxiDate,
        'statut' => 'actif',
    ]);
    $tariffIds[] = $taxiTariffId;
    $taxiTariff = (new TariffRepository($pdo))->findApplicable('taxi', $taxiDate);
    assertJourney((int) $taxiTariff['id_tarif'] === $taxiTariffId, 'Le tarif taxi applicable doit être retrouvé.');

    $parcelDate = findUnusedTariffDate($pdo, 'colis');
    $parcelTariffId = $tariffService->create([
        'type_service' => 'colis',
        'prix_base' => '600',
        'prix_par_km' => '0',
        'description' => 'Tarif colis de test',
        'date_debut' => $parcelDate,
        'date_fin' => $parcelDate,
        'statut' => 'actif',
    ]);
    $tariffIds[] = $parcelTariffId;

    $assignmentService = new AssignmentService(
        new AssignmentRepository($pdo),
        new AssignmentValidator()
    );
    $assignmentId = $assignmentService->assign($vehicleId, $driverProfileId);

    $driverState = $pdo->prepare('SELECT statut_disponibilite FROM chauffeurs WHERE id_chauffeur = :id');
    $driverState->execute(['id' => $driverProfileId]);
    assertJourney($driverState->fetchColumn() === 'occupe', 'Une affectation active doit marquer le chauffeur occupé.');

    $taxiAmount = (int) round(
        (float) $taxiTariff['prix_base'] + (float) $taxiTariff['prix_par_km'] * 5
    );
    $taxiOrderInsert = $pdo->prepare(
        "INSERT INTO commandes (id_client, type_service, date_reservation, montant_estime) "
        . "VALUES (:client_id, 'taxi', :reservation_date, :amount)"
    );
    $taxiOrderInsert->execute([
        'client_id' => $userIds['client'],
        'reservation_date' => $taxiDate . ' 12:00:00',
        'amount' => $taxiAmount,
    ]);
    $taxiOrderId = (int) $pdo->lastInsertId();
    $orderIds[] = $taxiOrderId;

    $pdo->prepare(
        'INSERT INTO courses_taxi (id_commande, lieu_depart, destination, nombre_passagers) '
        . 'VALUES (:order_id, :departure, :destination, 1)'
    )->execute([
        'order_id' => $taxiOrderId,
        'departure' => 'Départ test',
        'destination' => 'Destination test',
    ]);

    $customerPayments = new CustomerPaymentService($pdo);
    $paymentRepository = new PaymentRepository($pdo);
    $paymentService = new PaymentService($paymentRepository, new PaymentValidator());

    $depositId = $customerPayments->submit(
        $userIds['client'],
        $taxiOrderId,
        'mobile_money',
        'TEST-TAXI-' . $suffix
    );
    $paymentService->validatePayment($depositId, $userIds['administrateur']);

    $taxiStatus = $pdo->prepare('SELECT statut FROM commandes WHERE id_commande = :id');
    $taxiStatus->execute(['id' => $taxiOrderId]);
    assertJourney(
        $taxiStatus->fetchColumn() === 'en_attente_validation',
        'La validation de l’acompte doit libérer la demande pour les chauffeurs.'
    );

    $acceptTaxi = $pdo->prepare(
        "UPDATE commandes c SET c.statut = 'acceptee', c.id_chauffeur = :driver_id "
        . "WHERE c.id_commande = :order_id AND c.type_service = 'taxi' "
        . "AND c.statut = 'en_attente_validation' AND EXISTS ("
        . "SELECT 1 FROM affectations_vehicules a "
        . "INNER JOIN chauffeurs ch ON ch.id_chauffeur = a.id_chauffeur "
        . "WHERE ch.id_utilisateur = :driver_account AND a.id_vehicule = :vehicle_id "
        . "AND a.statut = 'active' AND a.date_fin IS NULL)"
    );
    $acceptTaxi->execute([
        'driver_id' => $userIds['chauffeur'],
        'order_id' => $taxiOrderId,
        'driver_account' => $userIds['chauffeur'],
        'vehicle_id' => $vehicleId,
    ]);
    assertJourney($acceptTaxi->rowCount() === 1, 'Le chauffeur affecté doit pouvoir accepter la course.');

    $assignmentFinishBlocked = false;
    try {
        $assignmentService->finish($assignmentId);
    } catch (RuntimeException $exception) {
        $assignmentFinishBlocked = true;
    }
    assertJourney(
        $assignmentFinishBlocked,
        'Une affectation ne doit pas être terminée pendant une course acceptée ou en cours.'
    );

    $pdo->prepare(
        "UPDATE commandes SET statut = 'en_cours' WHERE id_commande = :id AND statut = 'acceptee'"
    )->execute(['id' => $taxiOrderId]);
    $pdo->prepare(
        "UPDATE commandes SET statut = 'terminee', montant_final = montant_estime "
        . "WHERE id_commande = :id AND statut = 'en_cours'"
    )->execute(['id' => $taxiOrderId]);

    $balanceId = $customerPayments->submit(
        $userIds['client'],
        $taxiOrderId,
        'mobile_money',
        'TEST-TAXI-BALANCE-' . $suffix
    );
    $paymentService->validatePayment($balanceId, $userIds['administrateur']);

    $paidQuery = $pdo->prepare(
        "SELECT SUM(montant) FROM paiements WHERE id_commande = :id AND statut_paiement = 'valide'"
    );
    $paidQuery->execute(['id' => $taxiOrderId]);
    assertJourney((int) $paidQuery->fetchColumn() === $taxiAmount, 'Acompte et solde doivent couvrir le montant taxi.');

    $assignmentService->finish($assignmentId);
    $driverState->execute(['id' => $driverProfileId]);
    assertJourney($driverState->fetchColumn() === 'disponible', 'La fin de l’affectation doit libérer le chauffeur.');

    $parcelAmount = (int) round((float) (new TariffRepository($pdo))->findApplicable('colis', $parcelDate)['prix_base']);
    $parcelOrderInsert = $pdo->prepare(
        "INSERT INTO commandes (id_client, type_service, date_reservation, montant_estime) "
        . "VALUES (:client_id, 'colis', :reservation_date, :amount)"
    );
    $parcelOrderInsert->execute([
        'client_id' => $userIds['client'],
        'reservation_date' => $parcelDate . ' 12:00:00',
        'amount' => $parcelAmount,
    ]);
    $parcelOrderId = (int) $pdo->lastInsertId();
    $orderIds[] = $parcelOrderId;

    $pdo->prepare(
        'INSERT INTO colis (id_commande, nom_expediteur, telephone_expediteur, nom_destinataire, '
        . 'telephone_destinataire, adresse_recuperation, adresse_livraison, description) '
        . 'VALUES (:order_id, :sender, :sender_phone, :recipient, :recipient_phone, :pickup, :delivery, :description)'
    )->execute([
        'order_id' => $parcelOrderId,
        'sender' => 'Journey Client',
        'sender_phone' => '77000000',
        'recipient' => 'Destinataire test',
        'recipient_phone' => '76000000',
        'pickup' => 'Retrait test',
        'delivery' => 'Livraison test',
        'description' => 'Colis de test',
    ]);

    $parcelPaymentId = $customerPayments->submit(
        $userIds['client'],
        $parcelOrderId,
        'mobile_money',
        'TEST-COLIS-' . $suffix
    );
    $paymentService->validatePayment($parcelPaymentId, $userIds['administrateur']);

    $acceptParcel = $pdo->prepare(
        "UPDATE commandes SET statut = 'acceptee', id_chauffeur = :courier_id "
        . "WHERE id_commande = :order_id AND type_service = 'colis' "
        . "AND statut = 'en_attente_validation' AND id_chauffeur IS NULL"
    );
    $acceptParcel->execute([
        'courier_id' => $userIds['livreur'],
        'order_id' => $parcelOrderId,
    ]);
    assertJourney($acceptParcel->rowCount() === 1, 'Le livreur doit pouvoir accepter le colis payé.');

    $pdo->prepare(
        "UPDATE commandes SET statut = 'en_cours' WHERE id_commande = :id "
        . "AND id_chauffeur = :courier_id AND statut = 'acceptee'"
    )->execute(['id' => $parcelOrderId, 'courier_id' => $userIds['livreur']]);
    $pdo->prepare(
        "UPDATE commandes SET statut = 'terminee', montant_final = montant_estime "
        . "WHERE id_commande = :id AND id_chauffeur = :courier_id AND statut = 'en_cours'"
    )->execute(['id' => $parcelOrderId, 'courier_id' => $userIds['livreur']]);

    $parcelCheck = $pdo->prepare(
        'SELECT c.type_service, c.statut, c.id_chauffeur, p.statut_paiement '
        . 'FROM commandes c INNER JOIN paiements p ON p.id_commande = c.id_commande '
        . 'WHERE c.id_commande = :id'
    );
    $parcelCheck->execute(['id' => $parcelOrderId]);
    $parcelResult = $parcelCheck->fetch();
    assertJourney(
        $parcelResult['type_service'] === 'colis'
            && $parcelResult['statut'] === 'terminee'
            && (int) $parcelResult['id_chauffeur'] === $userIds['livreur']
            && $parcelResult['statut_paiement'] === 'valide',
        'Le parcours colis doit conserver son livreur, son état terminé et son paiement validé.'
    );

    echo 'Parcours d’intégration réussi : inscription, tarifs, affectation, acompte, course taxi, solde et livraison colis.' . PHP_EOL;
} finally {
    foreach ($orderIds as $orderId) {
        $pdo->prepare('DELETE FROM paiements WHERE id_commande = :id')->execute(['id' => $orderId]);
        $pdo->prepare('DELETE FROM courses_taxi WHERE id_commande = :id')->execute(['id' => $orderId]);
        $pdo->prepare('DELETE FROM colis WHERE id_commande = :id')->execute(['id' => $orderId]);
        $pdo->prepare('DELETE FROM commandes WHERE id_commande = :id')->execute(['id' => $orderId]);
    }

    if ($assignmentId !== null) {
        $pdo->prepare('DELETE FROM affectations_vehicules WHERE id_affectation = :id')->execute(['id' => $assignmentId]);
    }
    if ($vehicleId !== null) {
        $pdo->prepare('DELETE FROM vehicules WHERE id_vehicule = :id')->execute(['id' => $vehicleId]);
    }
    if ($driverProfileId !== null) {
        $pdo->prepare('DELETE FROM chauffeurs WHERE id_chauffeur = :id')->execute(['id' => $driverProfileId]);
    }
    foreach ($userIds as $userId) {
        $pdo->prepare('DELETE FROM utilisateurs WHERE id_utilisateur = :id')->execute(['id' => $userId]);
    }
    foreach ($tariffIds as $tariffId) {
        $pdo->prepare('DELETE FROM tarifs WHERE id_tarif = :id')->execute(['id' => $tariffId]);
    }
}
