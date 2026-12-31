<?php
declare(strict_types=1);

require_once __DIR__ . '/vehicle_repository.php';
require_once __DIR__ . '/vehicle_validator.php';

final class VehicleService
{
    private VehicleRepository $repository;
    private VehicleValidator $validator;

    public function __construct(
        VehicleRepository $repository,
        VehicleValidator $validator
    ) {
        $this->repository = $repository;
        $this->validator = $validator;
    }

    public function create(array $input): int
    {
        $validated = $this->validator->validate($input);
        $this->throwOnValidationErrors($validated['errors']);
        if ($validated['values']['statut'] === 'affecte') {
            throw new InvalidArgumentException('Le statut « affecté » est attribué automatiquement lors d’une affectation.');
        }

        return $this->repository->insertValidated($validated['values']);
    }

    public function update(int $vehicleId, array $input): void
    {
        $validated = $this->validator->validate($input);
        $this->throwOnValidationErrors($validated['errors']);

        $this->repository->updateValidated($vehicleId, $validated['values']);
    }

    public function assertNoAssignmentHistory(int $vehicleId): void
    {
        if ($this->repository->findById($vehicleId) === null) {
            throw new VehicleNotFoundException('Le véhicule demandé est introuvable.');
        }

        if ($this->repository->hasAssignmentHistory($vehicleId)) {
            throw new VehicleAssignmentHistoryException(
                'Un véhicule ayant un historique d’affectation ne peut pas être supprimé.'
            );
        }
    }

    private function throwOnValidationErrors(array $errors): void
    {
        if ($errors !== []) {
            throw new VehicleValidationException($errors);
        }
    }
}
