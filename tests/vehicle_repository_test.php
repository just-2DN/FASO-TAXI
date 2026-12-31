<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/vehicle_repository.php';
require_once __DIR__ . '/../includes/vehicle_validator.php';
require_once __DIR__ . '/../includes/vehicle_service.php';

function assertTest(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$repository = new VehicleRepository($pdo);
$validator = new VehicleValidator();
$service = new VehicleService($repository, $validator);

$validInput = [
    'immatriculation' => '  ab-123 cd  ',
    'marque' => 'Faso Motors',
    'modele' => 'Taxi Confort',
    'nombre_places' => '4',
    'statut' => 'disponible',
];
$validResult = $validator->validate($validInput);
assertTest($validResult['errors'] === [], 'Les données valides doivent être acceptées.');
assertTest(
    $validResult['values']['immatriculation'] === 'AB-123 CD',
    'L’immatriculation doit être nettoyée et mise en majuscules sans toucher aux séparateurs.'
);
assertTest(
    $validResult['values']['nombre_places'] === 4,
    'Le nombre de places doit être converti en entier.'
);
assertTest(
    $validator->validate(array_merge($validInput, ['nombre_places' => '0004']))['values']['nombre_places'] === 4,
    'Un entier positif avec des zéros initiaux doit rester valide.'
);

$missingRequired = $validator->validate([
    'immatriculation' => ' ',
    'marque' => 'Marque',
    'modele' => 'Modèle',
    'nombre_places' => '4',
    'statut' => 'disponible',
]);
assertTest(
    array_key_exists('immatriculation', $missingRequired['errors']),
    'Un champ obligatoire vide doit être rejeté.'
);

$tooLongImmatriculation = $validator->validate(array_merge(
    $validInput,
    ['immatriculation' => str_repeat('A', 31)]
));
$tooLongBrand = $validator->validate(array_merge(
    $validInput,
    ['marque' => str_repeat('M', 101)]
));
$tooLongModel = $validator->validate(array_merge(
    $validInput,
    ['modele' => str_repeat('X', 101)]
));
assertTest(
    isset($tooLongImmatriculation['errors']['immatriculation'])
        && isset($tooLongBrand['errors']['marque'])
        && isset($tooLongModel['errors']['modele']),
    'Les longueurs maximales des champs texte doivent être appliquées.'
);

foreach (['0', '-1', '2.5', '2147483648', []] as $invalidPlaces) {
    assertTest(
        isset($validator->validate(array_merge(
            $validInput,
            ['nombre_places' => $invalidPlaces]
        ))['errors']['nombre_places']),
        'Un nombre de places non entier ou non positif doit être rejeté.'
    );
}

assertTest(
    isset($validator->validate(array_merge($validInput, ['statut' => 'inconnu']))['errors']['statut']),
    'Un statut absent de l’ENUM doit être rejeté.'
);

$statusCompatibilityCases = [
    ['disponible', true, false],
    ['disponible', false, true],
];
foreach ($statusCompatibilityCases as [$status, $hasActiveAssignment, $expected]) {
    assertTest(
        VehicleRepository::isStatusCompatibleWithActiveAssignment(
            $status,
            $hasActiveAssignment
        ) === $expected,
        'La règle de compatibilité du statut avec une affectation active est incorrecte.'
    );
}

$duplicateException = new PDOException('duplicate key');
$duplicateException->errorInfo = ['23000', 1062, 'Duplicate entry'];
assertTest(
    VehicleRepository::isDuplicateKeyException($duplicateException),
    'Une collision de clé unique MySQL doit être reconnue.'
);
$otherDatabaseException = new PDOException('other SQL error');
$otherDatabaseException->errorInfo = ['42000', 1064, 'Syntax error'];
assertTest(
    !VehicleRepository::isDuplicateKeyException($otherDatabaseException),
    'Une erreur SQL différente ne doit pas être présentée comme un doublon.'
);

$invalidCreateRejected = false;
try {
    $service->create([]);
} catch (VehicleValidationException $exception) {
    $invalidCreateRejected = $exception->getErrors() !== [];
}
assertTest(
    $invalidCreateRejected,
    'Une création invalide doit échouer avant toute écriture.'
);

$invalidUpdateRejected = false;
try {
    $service->update(1, []);
} catch (VehicleValidationException $exception) {
    $invalidUpdateRejected = $exception->getErrors() !== [];
}
assertTest(
    $invalidUpdateRejected,
    'Une modification invalide doit échouer avant toute écriture.'
);

$historicalRepository = new class($pdo) extends VehicleRepository {
    public function findById(int $vehicleId): ?array
    {
        return ['id_vehicule' => $vehicleId];
    }

    public function hasAssignmentHistory(int $vehicleId): bool
    {
        return true;
    }
};
$historicalService = new VehicleService($historicalRepository, $validator);
$historyBlocksDeletion = false;
try {
    $historicalService->assertNoAssignmentHistory(1);
} catch (VehicleAssignmentHistoryException $exception) {
    $historyBlocksDeletion = true;
}
assertTest(
    $historyBlocksDeletion,
    'Le service doit bloquer la suppression lorsqu’un historique est présent.'
);

$allVehicles = $repository->findAll();
assertTest(is_array($allVehicles), 'La consultation doit retourner une liste.');

foreach ($allVehicles as $vehicle) {
    assertTest(
        array_key_exists('id_vehicule', $vehicle)
            && array_key_exists('affectation_active', $vehicle),
        'Chaque résultat doit contenir le véhicule et son indicateur d’affectation.'
    );

    assertTest(
        in_array($vehicle['affectation_active'], [0, 1, '0', '1', false, true], true),
        'L’indicateur d’affectation doit être booléen.'
    );
}

if ($allVehicles !== []) {
    $firstVehicle = $allVehicles[0];
    assertTest(
        $repository->isImmatriculationTaken($firstVehicle['immatriculation']),
        'Une immatriculation déjà stockée doit être détectée.'
    );
    assertTest(
        !$repository->isImmatriculationTaken(
            $firstVehicle['immatriculation'],
            (int) $firstVehicle['id_vehicule']
        ),
        'La modification doit exclure le véhicule courant du contrôle d’unicité.'
    );

    $historyQuery = $pdo->prepare(
        'SELECT EXISTS ('
        . 'SELECT 1 FROM affectations_vehicules WHERE id_vehicule = :id_vehicule'
        . ')'
    );
    $historyQuery->execute(['id_vehicule' => $firstVehicle['id_vehicule']]);
    assertTest(
        $repository->hasAssignmentHistory((int) $firstVehicle['id_vehicule'])
            === (bool) $historyQuery->fetchColumn(),
        'La vérification de l’historique doit correspondre aux affectations enregistrées.'
    );

    if ($repository->hasAssignmentHistory((int) $firstVehicle['id_vehicule'])) {
        $historyBlocksDeletion = false;
        try {
            $service->assertNoAssignmentHistory((int) $firstVehicle['id_vehicule']);
        } catch (VehicleAssignmentHistoryException $exception) {
            $historyBlocksDeletion = true;
        }
        assertTest(
            $historyBlocksDeletion,
            'Un véhicule avec un historique d’affectation doit être bloqué pour suppression.'
        );
    }

    $matchingVehicles = $repository->findAll($firstVehicle['immatriculation']);
    $matchingIds = array_column($matchingVehicles, 'id_vehicule');

    assertTest(
        in_array($firstVehicle['id_vehicule'], $matchingIds, false),
        'La recherche par immatriculation doit retrouver le véhicule.'
    );

    $assignmentCheck = $pdo->prepare(
        'SELECT EXISTS ('
        . 'SELECT 1 FROM affectations_vehicules '
        . 'WHERE id_vehicule = :id_vehicule AND statut = :statut'
        . ')'
    );
    $assignmentCheck->execute([
        'id_vehicule' => $firstVehicle['id_vehicule'],
        'statut' => 'active',
    ]);

    assertTest(
        (int) $firstVehicle['affectation_active'] === (int) $assignmentCheck->fetchColumn(),
        'L’indicateur doit correspondre aux affectations actives en base.'
    );
}

$availableVehicles = $repository->findAll('', 'disponible');
foreach ($availableVehicles as $vehicle) {
    assertTest(
        $vehicle['statut'] === 'disponible',
        'Le filtre de statut doit retourner uniquement les véhicules disponibles.'
    );
}

$unlikelySearch = '__vehicle_repository_test_' . bin2hex(random_bytes(12));
assertTest(
    $repository->findAll($unlikelySearch) === [],
    'Une recherche sans correspondance doit retourner une liste vide.'
);

$invalidStatusRejected = false;
try {
    $repository->findAll('', 'statut_invalide');
} catch (InvalidArgumentException $exception) {
    $invalidStatusRejected = true;
}

assertTest($invalidStatusRejected, 'Un statut inconnu doit être rejeté.');

echo 'Tests VehicleRepository réussis.' . PHP_EOL;
