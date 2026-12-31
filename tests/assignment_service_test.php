<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/assignment_repository.php';
require_once __DIR__ . '/../includes/assignment_validator.php';
require_once __DIR__ . '/../includes/assignment_service.php';

function assertAssignmentTest(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

final class FakeAssignmentRepository implements AssignmentRepositoryInterface
{
    public array $vehicles;
    public array $drivers;
    public array $assignments;
    public bool $failAfterInsert = false;
    private int $nextAssignmentId = 100;
    private string $today = '2026-12-23';
    private AssignmentValidator $validator;

    public function __construct(
        array $vehicles,
        array $drivers,
        array $assignments = [],
        ?AssignmentValidator $validator = null
    ) {
        $this->vehicles = $vehicles;
        $this->drivers = $drivers;
        $this->assignments = $assignments;
        $this->validator = $validator ?? new AssignmentValidator();
    }

    public function findAll(array $filters): array
    {
        $rows = array_values(array_filter(
            $this->assignments,
            function (array $assignment) use ($filters): bool {
                if (
                    ($filters['statut'] ?? null) !== null
                    && $assignment['statut'] !== $filters['statut']
                ) {
                    return false;
                }

                $vehicle = $this->vehicles[$assignment['id_vehicule']];
                $driver = $this->drivers[$assignment['id_chauffeur']];
                if (
                    ($filters['immatriculation'] ?? null) !== null
                    && stripos($vehicle['immatriculation'], $filters['immatriculation']) === false
                ) {
                    return false;
                }
                if (($filters['chauffeur'] ?? null) !== null) {
                    $search = $filters['chauffeur'];
                    if (
                        stripos($driver['nom'], $search) === false
                        && stripos($driver['prenom'], $search) === false
                        && stripos($driver['numero_permis'], $search) === false
                    ) {
                        return false;
                    }
                }

                return true;
            }
        ));

        return array_map(fn (array $assignment): array => $this->withRelations($assignment), $rows);
    }

    public function findById(int $assignmentId): ?array
    {
        return isset($this->assignments[$assignmentId])
            ? $this->withRelations($this->assignments[$assignmentId])
            : null;
    }

    public function createActive(int $vehicleId, int $driverId): int
    {
        if (!isset($this->vehicles[$vehicleId])) {
            throw new VehicleForAssignmentNotFoundException('Véhicule absent.');
        }
        if (!isset($this->drivers[$driverId])) {
            throw new DriverForAssignmentNotFoundException('Chauffeur absent.');
        }

        $vehicleHasActive = $this->hasActiveVehicle($vehicleId);
        $driverHasActive = $this->hasActiveDriver($driverId);
        $errors = $this->validator->validateEligibility(
            $this->vehicles[$vehicleId],
            $this->drivers[$driverId],
            $vehicleHasActive,
            $driverHasActive,
            $this->today
        );
        $this->throwOnEligibilityErrors($errors);

        $previousAssignments = $this->assignments;
        $previousVehicleStatus = $this->vehicles[$vehicleId]['statut'];

        try {
            $assignmentId = $this->nextAssignmentId++;
            $this->assignments[$assignmentId] = [
                'id_affectation' => $assignmentId,
                'id_vehicule' => $vehicleId,
                'id_chauffeur' => $driverId,
                'date_debut' => $this->today . ' 12:00:00',
                'date_fin' => null,
                'statut' => 'active',
            ];

            if ($this->failAfterInsert) {
                throw new RuntimeException('Échec simulé après insertion.');
            }

            $this->vehicles[$vehicleId]['statut'] = 'affecte';

            return $assignmentId;
        } catch (Throwable $exception) {
            $this->assignments = $previousAssignments;
            $this->vehicles[$vehicleId]['statut'] = $previousVehicleStatus;
            throw $exception;
        }
    }

    public function finishActive(int $assignmentId): void
    {
        if (!isset($this->assignments[$assignmentId])) {
            throw new AssignmentNotFoundException('Affectation absente.');
        }

        if ($this->assignments[$assignmentId]['statut'] !== 'active') {
            throw new AssignmentAlreadyFinishedException('Affectation déjà terminée.');
        }

        $vehicleId = $this->assignments[$assignmentId]['id_vehicule'];
        $this->assignments[$assignmentId]['statut'] = 'terminee';
        $this->assignments[$assignmentId]['date_fin'] = $this->today . ' 13:00:00';

        if (!$this->hasActiveVehicle($vehicleId) && $this->vehicles[$vehicleId]['statut'] === 'affecte') {
            $this->vehicles[$vehicleId]['statut'] = 'disponible';
        }
    }

    private function hasActiveVehicle(int $vehicleId): bool
    {
        foreach ($this->assignments as $assignment) {
            if (
                $assignment['id_vehicule'] === $vehicleId
                && $assignment['statut'] === 'active'
            ) {
                return true;
            }
        }

        return false;
    }

    private function hasActiveDriver(int $driverId): bool
    {
        foreach ($this->assignments as $assignment) {
            if (
                $assignment['id_chauffeur'] === $driverId
                && $assignment['statut'] === 'active'
            ) {
                return true;
            }
        }

        return false;
    }

    private function throwOnEligibilityErrors(array $errors): void
    {
        if (isset($errors['vehicle_active'])) {
            throw new VehicleAlreadyAssignedException($errors['vehicle_active']);
        }
        if (isset($errors['driver_active'])) {
            throw new DriverAlreadyAssignedException($errors['driver_active']);
        }
        if (isset($errors['vehicle_status'])) {
            throw new VehicleUnavailableForAssignmentException($errors['vehicle_status']);
        }
        if (isset($errors['driver_status'])) {
            throw new DriverUnavailableForAssignmentException($errors['driver_status']);
        }
        if (isset($errors['permit_missing'])) {
            throw new DriverPermitMissingException($errors['permit_missing']);
        }
        if (isset($errors['permit_date_invalid'])) {
            throw new DriverPermitInvalidException($errors['permit_date_invalid']);
        }
        if (isset($errors['permit_expired'])) {
            throw new DriverPermitExpiredException($errors['permit_expired']);
        }
    }

    private function withRelations(array $assignment): array
    {
        $vehicle = $this->vehicles[$assignment['id_vehicule']];
        $driver = $this->drivers[$assignment['id_chauffeur']];

        return $assignment + [
            'immatriculation' => $vehicle['immatriculation'],
            'marque' => $vehicle['marque'],
            'statut_vehicule' => $vehicle['statut'],
            'numero_permis' => $driver['numero_permis'],
            'date_validite_permis' => $driver['date_validite_permis'],
            'chauffeur_nom' => $driver['nom'],
            'chauffeur_prenom' => $driver['prenom'],
            'statut_disponibilite_chauffeur' => $driver['statut_disponibilite'],
        ];
    }
}

function makeAssignmentFixture(array $vehicleOverrides = [], array $driverOverrides = [], array $assignments = []): FakeAssignmentRepository
{
    $vehicles = [
        1 => [
            'id_vehicule' => 1,
            'immatriculation' => 'FT-100',
            'marque' => 'Faso',
            'modele' => 'City',
            'statut' => 'disponible',
        ],
        2 => [
            'id_vehicule' => 2,
            'immatriculation' => 'FT-200',
            'marque' => 'Faso',
            'modele' => 'City',
            'statut' => 'disponible',
        ],
    ];
    $drivers = [
        10 => [
            'id_chauffeur' => 10,
            'nom' => 'Traore',
            'prenom' => 'Awa',
            'numero_permis' => 'PERMIS-10',
            'date_validite_permis' => '2027-12-31',
            'statut_disponibilite' => 'disponible',
        ],
        20 => [
            'id_chauffeur' => 20,
            'nom' => 'Ouedraogo',
            'prenom' => 'Issa',
            'numero_permis' => 'PERMIS-20',
            'date_validite_permis' => '2027-12-31',
            'statut_disponibilite' => 'disponible',
        ],
    ];

    foreach ($vehicleOverrides as $id => $changes) {
        $vehicles[$id] = array_merge($vehicles[$id] ?? ['id_vehicule' => $id], $changes);
    }
    foreach ($driverOverrides as $id => $changes) {
        $drivers[$id] = array_merge($drivers[$id] ?? ['id_chauffeur' => $id], $changes);
    }

    return new FakeAssignmentRepository(
        $vehicles,
        $drivers,
        $assignments,
        new AssignmentValidator()
    );
}

$validator = new AssignmentValidator();
$validFilters = $validator->validateFilters([
    'statut' => 'active',
    'immatriculation' => 'FT-',
    'chauffeur' => 'PERMIS',
]);
assertAssignmentTest($validFilters['errors'] === [], 'Les filtres valides doivent être acceptés.');
assertAssignmentTest(
    $validator->validateFilters(['statut' => 'en_cours'])['errors'] !== [],
    'Un statut de filtre invalide doit être refusé.'
);

$validPermitErrors = $validator->validateEligibility(
    ['statut' => 'disponible'],
    ['statut_disponibilite' => 'disponible', 'date_validite_permis' => '2027-12-31'],
    false,
    false,
    '2026-12-23'
);
assertAssignmentTest($validPermitErrors === [], 'Un permis valide doit autoriser l’éligibilité.');
assertAssignmentTest(
    isset($validator->validateEligibility(
        ['statut' => 'disponible'],
        ['statut_disponibilite' => 'disponible', 'date_validite_permis' => null],
        false,
        false,
        '2026-12-23'
    )['permit_missing']),
    'Un permis sans date de validité doit bloquer l’attribution.'
);
assertAssignmentTest(
    isset($validator->validateEligibility(
        ['statut' => 'disponible'],
        ['statut_disponibilite' => 'disponible', 'date_validite_permis' => '2026-12-22'],
        false,
        false,
        '2026-12-23'
    )['permit_expired']),
    'Un permis expiré doit bloquer l’attribution.'
);

$repository = makeAssignmentFixture();
$service = new AssignmentService($repository, $validator);
$newAssignmentId = $service->assign(1, 10);
assertAssignmentTest($newAssignmentId > 0, 'Une attribution valide doit être créée.');
assertAssignmentTest(
    $repository->vehicles[1]['statut'] === 'affecte',
    'Une attribution réussie doit marquer le véhicule affecté.'
);
assertAssignmentTest(
    $repository->drivers[10]['statut_disponibilite'] === 'disponible',
    'Le statut de disponibilité du chauffeur ne doit pas être modifié.'
);

$assignmentDetails = $service->getDetails($newAssignmentId);
assertAssignmentTest(
    $assignmentDetails['immatriculation'] === 'FT-100'
        && $assignmentDetails['chauffeur_nom'] === 'Traore'
        && $assignmentDetails['numero_permis'] === 'PERMIS-10',
    'Le détail doit réunir affectation, véhicule et chauffeur.'
);
assertAssignmentTest(
    count($service->list(['immatriculation' => 'FT-100', 'chauffeur' => 'Awa'])) === 1,
    'La recherche par immatriculation et prénom du chauffeur doit fonctionner.'
);
assertAssignmentTest(
    count($service->list(['chauffeur' => 'PERMIS-10'])) === 1,
    'La recherche par numéro de permis doit fonctionner.'
);
assertAssignmentTest(
    count($service->list(['statut' => 'active'])) === 1,
    'Le filtre des affectations actives doit fonctionner.'
);

$vehicleConflictRepository = makeAssignmentFixture(
    [1 => ['statut' => 'affecte']],
    [],
    [50 => [
        'id_affectation' => 50,
        'id_vehicule' => 1,
        'id_chauffeur' => 20,
        'date_debut' => '2026-12-01 10:00:00',
        'date_fin' => null,
        'statut' => 'active',
    ]]
);
$vehicleConflict = false;
try {
    (new AssignmentService($vehicleConflictRepository, $validator))->assign(1, 10);
} catch (VehicleAlreadyAssignedException $exception) {
    $vehicleConflict = true;
}
assertAssignmentTest($vehicleConflict, 'Un véhicule déjà affecté doit être refusé.');

$driverConflictRepository = makeAssignmentFixture(
    [1 => ['statut' => 'affecte']],
    [],
    [51 => [
        'id_affectation' => 51,
        'id_vehicule' => 1,
        'id_chauffeur' => 10,
        'date_debut' => '2026-12-01 10:00:00',
        'date_fin' => null,
        'statut' => 'active',
    ]]
);
$driverConflict = false;
try {
    (new AssignmentService($driverConflictRepository, $validator))->assign(2, 10);
} catch (DriverAlreadyAssignedException $exception) {
    $driverConflict = true;
}
assertAssignmentTest($driverConflict, 'Un chauffeur ayant une affectation active doit être refusé.');

$unavailableVehicleRepository = makeAssignmentFixture([1 => ['statut' => 'maintenance']]);
$unavailableVehicle = false;
try {
    (new AssignmentService($unavailableVehicleRepository, $validator))->assign(1, 10);
} catch (VehicleUnavailableForAssignmentException $exception) {
    $unavailableVehicle = true;
}
assertAssignmentTest($unavailableVehicle, 'Un véhicule indisponible doit être refusé.');

$unavailableDriverRepository = makeAssignmentFixture(
    [],
    [10 => ['statut_disponibilite' => 'indisponible']]
);
$unavailableDriver = false;
try {
    (new AssignmentService($unavailableDriverRepository, $validator))->assign(1, 10);
} catch (DriverUnavailableForAssignmentException $exception) {
    $unavailableDriver = true;
}
assertAssignmentTest($unavailableDriver, 'Un chauffeur indisponible doit être refusé.');

$expiredPermitRepository = makeAssignmentFixture(
    [],
    [10 => ['date_validite_permis' => '2026-12-22']]
);
$expiredPermit = false;
try {
    (new AssignmentService($expiredPermitRepository, $validator))->assign(1, 10);
} catch (DriverPermitExpiredException $exception) {
    $expiredPermit = true;
}
assertAssignmentTest($expiredPermit, 'Un permis expiré doit être refusé.');

$missingPermitRepository = makeAssignmentFixture(
    [],
    [10 => ['date_validite_permis' => null]]
);
$missingPermit = false;
try {
    (new AssignmentService($missingPermitRepository, $validator))->assign(1, 10);
} catch (DriverPermitMissingException $exception) {
    $missingPermit = true;
}
assertAssignmentTest($missingPermit, 'Un permis sans date doit être refusé explicitement.');

$missingAssignment = false;
try {
    $service->getDetails(999);
} catch (AssignmentNotFoundException $exception) {
    $missingAssignment = true;
}
assertAssignmentTest($missingAssignment, 'Une affectation inexistante doit être signalée.');

$historyRepository = makeAssignmentFixture(
    [1 => ['statut' => 'affecte']],
    [],
    [$newAssignmentId => $repository->assignments[$newAssignmentId]]
);
$historyService = new AssignmentService($historyRepository, $validator);
$historyService->finish($newAssignmentId);
assertAssignmentTest(
    isset($historyRepository->assignments[$newAssignmentId])
        && $historyRepository->assignments[$newAssignmentId]['statut'] === 'terminee'
        && $historyRepository->assignments[$newAssignmentId]['date_fin'] !== null,
    'La fin doit conserver la ligne historique et renseigner sa date.'
);
assertAssignmentTest(
    $historyRepository->vehicles[1]['statut'] === 'disponible',
    'Un véhicule encore affecté doit redevenir disponible après la dernière affectation.'
);

$alreadyFinished = false;
try {
    $historyService->finish($newAssignmentId);
} catch (AssignmentAlreadyFinishedException $exception) {
    $alreadyFinished = true;
}
assertAssignmentTest($alreadyFinished, 'Une affectation terminée ne doit pas être terminée à nouveau.');

foreach (['maintenance', 'hors_service'] as $preservedStatus) {
    $preservedRepository = makeAssignmentFixture(
        [1 => ['statut' => $preservedStatus]],
        [],
        [60 => [
            'id_affectation' => 60,
            'id_vehicule' => 1,
            'id_chauffeur' => 10,
            'date_debut' => '2026-12-01 10:00:00',
            'date_fin' => null,
            'statut' => 'active',
        ]]
    );
    (new AssignmentService($preservedRepository, $validator))->finish(60);
    assertAssignmentTest(
        $preservedRepository->vehicles[1]['statut'] === $preservedStatus,
        'La fin ne doit pas remplacer maintenance ou hors_service.'
    );
}

$rollbackRepository = makeAssignmentFixture();
$rollbackRepository->failAfterInsert = true;
$rollbackOccurred = false;
try {
    (new AssignmentService($rollbackRepository, $validator))->assign(1, 10);
} catch (RuntimeException $exception) {
    $rollbackOccurred = true;
}
assertAssignmentTest(
    $rollbackOccurred
        && $rollbackRepository->assignments === []
        && $rollbackRepository->vehicles[1]['statut'] === 'disponible',
    'Une erreur simulée après insertion doit annuler tout l’état de la transaction simulée.'
);

$concurrentRepository = makeAssignmentFixture();
$concurrentServiceA = new AssignmentService($concurrentRepository, $validator);
$concurrentServiceB = new AssignmentService($concurrentRepository, $validator);
$concurrentServiceA->assign(1, 10);
$secondConcurrentRequestRejected = false;
try {
    $concurrentServiceB->assign(1, 20);
} catch (VehicleAlreadyAssignedException $exception) {
    $secondConcurrentRequestRejected = true;
}
assertAssignmentTest(
    $secondConcurrentRequestRejected,
    'Dans la simulation, la seconde demande pour le même véhicule doit échouer.'
);

echo 'Tests AssignmentService réussis (dépôt simulé ; verrous InnoDB non testés).' . PHP_EOL;
