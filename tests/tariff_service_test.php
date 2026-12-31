<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/tariff_repository.php';
require_once __DIR__ . '/../includes/tariff_validator.php';
require_once __DIR__ . '/../includes/tariff_service.php';

function assertTariffTest(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$validTariff = [
    'type_service' => 'taxi',
    'prix_base' => '0',
    'prix_par_km' => '125',
    'description' => 'Tarif de test',
    'date_debut' => '2026-01-31',
    'date_fin' => '2026-12-31',
    'statut' => 'actif',
];
$validator = new TariffValidator();
$validated = $validator->validate($validTariff);
assertTariffTest($validated['errors'] === [], 'Le tarif valide doit être accepté.');
assertTariffTest(
    $validated['values']['prix_base'] === '0',
    'Le montant de base nul est accepté provisoirement.'
);
assertTariffTest(
    $validated['values']['prix_par_km'] === '125',
    'Le montant par kilomètre doit rester un entier décimal exact.'
);

$invalidCases = [
    ['type_service' => 'bus'],
    ['prix_base' => '-1'],
    ['prix_base' => '1.5'],
    ['prix_base' => '1000000000000'],
    ['prix_par_km' => '-1'],
    ['prix_par_km' => '2.5'],
    ['description' => str_repeat('D', 256)],
    ['date_debut' => '2026-02-30'],
    ['date_debut' => '31-01-2026'],
    ['date_fin' => '2026-01-30'],
    ['statut' => 'suspendu'],
];

foreach ($invalidCases as $changes) {
    $result = $validator->validate(array_merge($validTariff, $changes));
    assertTariffTest(
        $result['errors'] !== [],
        'Chaque entrée invalide doit produire au moins une erreur.'
    );
}

$optionalFields = $validator->validate(array_merge($validTariff, [
    'prix_par_km' => '',
    'description' => '',
    'date_fin' => '',
]));
assertTariffTest(
    $optionalFields['errors'] === []
        && $optionalFields['values']['prix_par_km'] === null
        && $optionalFields['values']['description'] === null
        && $optionalFields['values']['date_fin'] === null,
    'Les colonnes facultatives vides doivent être converties en NULL.'
);

$maximumAmounts = $validator->validate(array_merge($validTariff, [
    'prix_base' => '999999999999',
    'prix_par_km' => '999999999999',
]));
assertTariffTest(
    $maximumAmounts['errors'] === [],
    'Les montants entiers à la limite de DECIMAL(12,0) doivent être acceptés.'
);

$filterValidation = $validator->validateFilters('colis', 'inactif');
assertTariffTest(
    $filterValidation['errors'] === []
        && $filterValidation['values']['type_service'] === 'colis'
        && $filterValidation['values']['statut'] === 'inactif',
    'Les filtres valides doivent être normalisés.'
);
assertTariffTest(
    $validator->validateFilters('autre', null)['errors'] !== [],
    'Un type de service invalide doit être refusé comme filtre.'
);
assertTariffTest(
    $validator->validateFilters(null, 'supprime')['errors'] !== [],
    'Un statut invalide doit être refusé comme filtre.'
);

$fakeRepository = new class($pdo) extends TariffRepository {
    public array $calls = [];

    public function findAll(?string $typeService = null, ?string $status = null): array
    {
        $this->calls[] = ['findAll', $typeService, $status];
        return [];
    }

    public function insertValidated(array $tariff): int
    {
        $this->calls[] = ['insert', $tariff];
        return 42;
    }

    public function updateValidated(int $tariffId, array $tariff): void
    {
        $this->calls[] = ['update', $tariffId, $tariff];
    }

    public function setStatus(int $tariffId, string $status): void
    {
        $this->calls[] = ['status', $tariffId, $status];
    }
};
$service = new TariffService($fakeRepository, $validator);

assertTariffTest(
    $service->create($validTariff) === 42,
    'Le service doit transmettre les données validées au dépôt.'
);
$service->update(42, $validTariff);
$service->activate(42);
$service->deactivate(42);
$service->findAll('taxi', 'actif');

assertTariffTest(
    $fakeRepository->calls[0][0] === 'insert'
        && $fakeRepository->calls[1][0] === 'update'
        && $fakeRepository->calls[2] === ['status', 42, 'actif']
        && $fakeRepository->calls[3] === ['status', 42, 'inactif']
        && $fakeRepository->calls[4] === ['findAll', 'taxi', 'actif'],
    'Les opérations métier doivent déléguer les bons statuts et filtres.'
);

$realRepository = new TariffRepository($pdo);
$realService = new TariffService($realRepository, $validator);
$allTariffs = $realService->findAll();
assertTariffTest(is_array($allTariffs), 'La consultation MySQL doit retourner une liste.');

foreach (['taxi', 'colis'] as $typeService) {
    foreach (['actif', 'inactif'] as $status) {
        foreach ($realService->findAll($typeService, $status) as $tariff) {
            assertTariffTest(
                $tariff['type_service'] === $typeService && $tariff['statut'] === $status,
                'Les filtres MySQL doivent respecter le type et le statut demandés.'
            );
        }
    }
}

$invalidCreateRejected = false;
try {
    $service->create([]);
} catch (TariffValidationException $exception) {
    $invalidCreateRejected = $exception->getErrors() !== [];
}
assertTariffTest(
    $invalidCreateRejected,
    'Une création invalide doit être rejetée avant toute écriture.'
);

echo 'Tests tariff_service réussis.' . PHP_EOL;
