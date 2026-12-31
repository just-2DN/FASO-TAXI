<?php
declare(strict_types=1);

require_once __DIR__ . '/tariff_repository.php';
require_once __DIR__ . '/tariff_validator.php';

final class TariffService
{
    private TariffRepository $repository;
    private TariffValidator $validator;

    public function __construct(TariffRepository $repository, TariffValidator $validator)
    {
        $this->repository = $repository;
        $this->validator = $validator;
    }

    public function findAll(?string $typeService = null, ?string $status = null): array
    {
        $filters = $this->validator->validateFilters($typeService, $status);
        $this->throwOnValidationErrors($filters['errors']);

        return $this->repository->findAll(
            $filters['values']['type_service'],
            $filters['values']['statut']
        );
    }

    public function create(array $input): int
    {
        $validated = $this->validator->validate($input);
        $this->throwOnValidationErrors($validated['errors']);

        return $this->repository->insertValidated($validated['values']);
    }

    public function update(int $tariffId, array $input): void
    {
        if ($tariffId < 1) {
            throw new OutOfBoundsException('Identifiant de tarif invalide.');
        }

        $validated = $this->validator->validate($input);
        $this->throwOnValidationErrors($validated['errors']);

        $this->repository->updateValidated($tariffId, $validated['values']);
    }

    public function activate(int $tariffId): void
    {
        $this->assertValidId($tariffId);
        $this->repository->setStatus($tariffId, 'actif');
    }

    public function deactivate(int $tariffId): void
    {
        $this->assertValidId($tariffId);
        $this->repository->setStatus($tariffId, 'inactif');
    }

    private function assertValidId(int $tariffId): void
    {
        if ($tariffId < 1) {
            throw new OutOfBoundsException('Identifiant de tarif invalide.');
        }
    }

    private function throwOnValidationErrors(array $errors): void
    {
        if ($errors !== []) {
            throw new TariffValidationException($errors);
        }
    }
}
