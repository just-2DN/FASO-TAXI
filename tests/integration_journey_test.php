<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$dsn = getenv('FASO_TAXI_TEST_DSN');
$dbUser = getenv('FASO_TAXI_TEST_USER') ?: '';
$dbPassword = getenv('FASO_TAXI_TEST_PASSWORD') ?: '';
if (
    !is_string($dsn)
    || !preg_match('/(?:^|;)dbname=faso_taxi_test(?:;|$)/i', $dsn)
) {
    throw new RuntimeException(
        'Sécurité : FASO_TAXI_TEST_DSN doit cibler exactement la base dédiée faso_taxi_test.'
    );
}

$pdo = new PDO($dsn, $dbUser, $dbPassword, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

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
require_once __DIR__ . '/../includes/registration_service.php';

function assertJourney(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function findUnusedTariffDate(PDO $pdo, string $service): string
{
    $probe = $pdo->prepare(
        "SELECT COUNT(*) FROM tarifs WHERE type_service = :service AND statut = 'actif' "
        . 'AND date_debut <= :date_start AND (date_fin IS NULL OR date_fin >= :date_end)'
    );
    $candidate = new DateTimeImmutable('+10 years');
    for ($day = 0; $day < 3650; $day++) {
        $date = $candidate->modify('+' . $day . ' days')->format('Y-m-d');
        $probe->execute(['service' => $service, 'date_start' => $date, 'date_end' => $date]);
        if ((int) $probe->fetchColumn() === 0) {
            return $date;
        }
    }

    throw new RuntimeException('Aucune date libre pour créer les tarifs temporaires de test.');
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
    $registrationService = new RegistrationService($pdo);
    $invalidRegistrationRejected = false;
    try {
        $registrationService->register([
            'nom' => 'Test',
            'prenom' => 'Invalid',
            'tel' => '123',
            'email' => '',
            'mot_de_passe' => 'short',
        ]);
    } catch (RegistrationValidationException $exception) {
        $invalidRegistrationRejected = count($exception->getErrors()) >= 2;
    }
    assertJourney(
        $invalidRegistrationRejected,
        'L’inscription doit refuser un téléphone et un mot de passe invalides avant insertion.'
    );

    $userIds['client'] = $registrationService->register([
        'nom' => 'Test',
        'prenom' => 'Client',
        'tel' => '77' . random_int(10000000, 99999999),
        'email' => 'client-' . $suffix . '@example.test',
        'mot_de_passe' => $registrationPassword,
    ]);
    $storedPasswordQuery = $pdo->prepare(
        'SELECT mot_de_passe FROM utilisateur WHERE id_utilisateur = ?'
    );
    $storedPasswordQuery->execute([$userIds['client']]);
    assertJourney(
        password_verify($registrationPassword, (string) $storedPasswordQuery->fetchColumn()),
        'Le parcours inscription doit enregistrer un mot de passe haché.'
    );

    $insertUser = $pdo->prepare(
        'INSERT INTO utilisateur (nom, prenom, tel, email, mot_de_passe, role) '
        . 'VALUES (:nom, :prenom, :tel, :email, :password, :role)'
    );
    foreach (['chauffeur', 'livreur', 'admin'] as $role) {
        $passwordHash = password_hash('Journey-test-' . $suffix, PASSWORD_DEFAULT);
        $insertUser->execute([
            'nom' => 'Test',
            'prenom' => ucfirst($role),
            'tel' => '77' . random_int(10000000, 99999999),
            'email' => $role . '-' . $suffix . '@example.test',
            'password' => $passwordHash,
            'role' => $role,
        ]);
        $userIds[$role] = (int) $pdo->lastInsertId();
    }

    $driverInsert = $pdo->prepare(
        "INSERT INTO chauffeurs (id_utilisateur, numero_permis, date_validite_permis) "
        . "VALUES (?, ?, '2099-12-31')"
    );
    $driverInsert->execute([$userIds['chauffeur'], 'TEST-PERMIT-' . $suffix]);
    $driverProfileId = (int) $pdo->lastInsertId();

    $vehicleInsert = $pdo->prepare(
        "INSERT INTO vehicules (immatriculation, marque, modele, nombre_places, statut) "
        . "VALUES (?, 'Test', 'Journey', 4, 'disponible')"
    );
    $vehicleInsert->execute(['TEST-' . strtoupper($suffix)]);
    $vehicleId = (int) $pdo->lastInsertId();

    $tariffDate = findUnusedTariffDate($pdo, 'taxi');
    $tariffService = new TariffService(new TariffRepository($pdo), new TariffValidator());
    $tariffInput = [
        'type_service' => 'taxi',
        'prix_base' => '500',
        'prix_par_km' => '100',
        'description' => 'Tarif de parcours de test',
        'date_debut' => $tariffDate,
        'date_fin' => $tariffDate,
        'statut' => 'actif',
    ];
    $taxiTariffId = $tariffService->create($tariffInput);
    $tariffIds[] = $taxiTariffId;
    $taxiTariff = (new TariffRepository($pdo))->findApplicable('taxi', $tariffDate);
    assertJourney((int) $taxiTariff['id_tarif'] === $taxiTariffId, 'Le tarif taxi applicable doit être sélectionné.');

    $parcelDate = findUnusedTariffDate($pdo, 'colis');
    $parcelTariffId = $tariffService->create([
        'type_service' => 'colis',
        'prix_base' => '600',
        'prix_par_km' => '',
        'description' => 'Tarif colis de parcours de test',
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

    $taxiAmount = (int) round(
        (float) $taxiTariff['prix_base'] + (float) $taxiTariff['prix_par_km'] * 5
    );
    $insertTaxiOrder = $pdo->prepare(
        "INSERT INTO commande (id_utilisateur, type_service, id_tarif, id_vehicule, date_souhaitee, montant_estime) "
        . "VALUES (?, 'taxi', ?, ?, ?, ?)"
    );
    $insertTaxiOrder->execute([
        $userIds['client'],
        $taxiTariffId,
        $vehicleId,
        $tariffDate . ' 12:00:00',
        $taxiAmount,
    ]);
    $taxiOrderId = (int) $pdo->lastInsertId();
    $orderIds[] = $taxiOrderId;
    $pdo->prepare(
        'INSERT INTO course_taxi (id_commande, localite_depart, destination, nombre_passagers) '
        . "VALUES (?, 'Départ test', 'Destination test', 1)"
    )->execute([$taxiOrderId]);

    $acceptTaxi = $pdo->prepare(
        "UPDATE commande SET statut = 'acceptee', id_chauffeur = ?, id_vehicule = ? "
        . "WHERE id_commande = ? AND type_service = 'taxi' AND statut = 'en_attente' "
        . 'AND EXISTS (SELECT 1 FROM affectations_vehicules a '
        . 'INNER JOIN chauffeurs ch ON ch.id_chauffeur = a.id_chauffeur '
        . "WHERE ch.id_utilisateur = ? AND a.id_vehicule = ? AND a.statut = 'active')"
    );
    $acceptTaxi->execute([
        $userIds['chauffeur'],
        $vehicleId,
        $taxiOrderId,
        $userIds['chauffeur'],
        $vehicleId,
    ]);
    assertJourney($acceptTaxi->rowCount() === 1, 'Une course taxi affectée doit pouvoir être acceptée.');

    $customerPayments = new CustomerPaymentService($pdo);
    $paymentRepository = new PaymentRepository($pdo);
    $paymentService = new PaymentService($paymentRepository, new PaymentValidator());
    $taxiDepositId = $customerPayments->submit(
        $userIds['client'],
        $taxiOrderId,
        'mobile_money',
        'TEST-TAXI-' . $suffix
    );
    $paymentService->validatePayment($taxiDepositId, $userIds['admin']);

    $pdo->prepare(
        "UPDATE commande SET statut = 'en_cours' WHERE id_commande = ? AND statut = 'acceptee'"
    )->execute([$taxiOrderId]);
    $pdo->prepare(
        "UPDATE commande SET statut = 'terminee', montant_final = montant_estime "
        . "WHERE id_commande = ? AND statut = 'en_cours'"
    )->execute([$taxiOrderId]);
    $taxiBalanceId = $customerPayments->submit(
        $userIds['client'],
        $taxiOrderId,
        'mobile_money',
        'TEST-TAXI-BALANCE-' . $suffix
    );
    $paymentService->validatePayment($taxiBalanceId, $userIds['admin']);
    $taxiPaidQuery = $pdo->prepare(
        "SELECT SUM(montant) FROM paiements WHERE id_commande = ? AND statut_paiement = 'valide'"
    );
    $taxiPaidQuery->execute([$taxiOrderId]);
    assertJourney(
        (int) $taxiPaidQuery->fetchColumn() === $taxiAmount,
        'L’acompte et le solde taxi doivent couvrir exactement le montant final.'
    );

    $assignmentService->finish($assignmentId);

    $parcelTariff = (new TariffRepository($pdo))->findApplicable('colis', $parcelDate);
    $insertParcelOrder = $pdo->prepare(
        "INSERT INTO commande (id_utilisateur, type_service, id_tarif, date_souhaitee, montant_estime) "
        . "VALUES (?, 'colis', ?, ?, ?)"
    );
    $insertParcelOrder->execute([
        $userIds['client'],
        $parcelTariffId,
        $parcelDate . ' 12:00:00',
        (int) round((float) $parcelTariff['prix_base']),
    ]);
    $parcelOrderId = (int) $pdo->lastInsertId();
    $orderIds[] = $parcelOrderId;
    $pdo->prepare(
        'INSERT INTO colis (id_commande, localite_retrait, destination, nom_destinataire, Tel_destinataire, Description) '
        . "VALUES (?, 'Retrait test', 'Livraison test', 'Destinataire test', '70000000', 'Colis de test')"
    )->execute([$parcelOrderId]);
    $pdo->prepare(
        "UPDATE commande c INNER JOIN colis k ON k.id_commande = c.id_commande "
        . "SET c.statut = 'acceptee', k.id_livreur = ? "
        . "WHERE c.id_commande = ? AND c.type_service = 'colis' AND c.statut = 'en_attente'"
    )->execute([$userIds['livreur'], $parcelOrderId]);
    $pdo->prepare(
        "UPDATE commande c INNER JOIN colis k ON k.id_commande = c.id_commande "
        . "SET c.statut = 'en_cours' WHERE c.id_commande = ? "
        . "AND k.id_livreur = ? AND c.statut = 'acceptee'"
    )->execute([$parcelOrderId, $userIds['livreur']]);
    $pdo->prepare(
        "UPDATE commande c INNER JOIN colis k ON k.id_commande = c.id_commande "
        . "SET c.statut = 'terminee', c.montant_final = c.montant_estime "
        . "WHERE c.id_commande = ? AND k.id_livreur = ? AND c.statut = 'en_cours'"
    )->execute([$parcelOrderId, $userIds['livreur']]);
    $parcelPaymentId = $customerPayments->submit(
        $userIds['client'],
        $parcelOrderId,
        'mobile_money',
        'TEST-COLIS-' . $suffix
    );
    $paymentService->validatePayment($parcelPaymentId, $userIds['admin']);

    $parcelCheck = $pdo->prepare(
        'SELECT c.type_service, c.statut, c.id_tarif, p.statut_paiement '
        . 'FROM commande c INNER JOIN paiements p ON p.id_commande = c.id_commande '
        . 'WHERE c.id_commande = ?'
    );
    $parcelCheck->execute([$parcelOrderId]);
    $parcelResult = $parcelCheck->fetch();
    assertJourney(
        $parcelResult['type_service'] === 'colis'
            && $parcelResult['statut'] === 'terminee'
            && (int) $parcelResult['id_tarif'] === $parcelTariffId
            && $parcelResult['statut_paiement'] === 'valide',
        'Le parcours colis doit conserver type, tarif, livraison terminée et paiement validé.'
    );

} finally {
    foreach ($orderIds as $orderId) {
        $pdo->prepare('DELETE FROM paiements WHERE id_commande = ?')->execute([$orderId]);
        $pdo->prepare('DELETE FROM course_taxi WHERE id_commande = ?')->execute([$orderId]);
        $pdo->prepare('DELETE FROM colis WHERE id_commande = ?')->execute([$orderId]);
        $pdo->prepare('DELETE FROM commande WHERE id_commande = ?')->execute([$orderId]);
    }
    if ($assignmentId !== null) {
        $pdo->prepare('DELETE FROM affectations_vehicules WHERE id_affectation = ?')->execute([$assignmentId]);
    }
    if ($vehicleId !== null) {
        $pdo->prepare('DELETE FROM vehicules WHERE id_vehicule = ?')->execute([$vehicleId]);
    }
    if ($driverProfileId !== null) {
        $pdo->prepare('DELETE FROM chauffeurs WHERE id_chauffeur = ?')->execute([$driverProfileId]);
    }
    foreach ($userIds as $userId) {
        $pdo->prepare('DELETE FROM utilisateur WHERE id_utilisateur = ?')->execute([$userId]);
    }
    foreach ($tariffIds as $tariffId) {
        $pdo->prepare('DELETE FROM tarifs WHERE id_tarif = ?')->execute([$tariffId]);
    }
}

echo 'Test d’intégration des services réussi : inscription, tarifs, affectation et paiements ; les transitions de commande sont simulées par SQL direct (les handlers HTTP ne sont pas exécutés).' . PHP_EOL;
