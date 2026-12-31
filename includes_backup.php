<?php
declare(strict_types=1);

require_once __DIR__ . '/assignment_repository.php';
require_once __DIR__ . '/assignment_validator.php';

final class AssignmentService
{
    private AssignmentRepositoryInterface $repository;
    private AssignmentValidator $validator;

    public function __construct(
        AssignmentRepositoryInterface $repository,
        AssignmentValidator $validator
    ) {
        $this->repository = $repository;
        $this->validator = $validator;
    }

    public function list(array $filters = []): array
    {
        $validated = $this->validator->validateFilters($filters);
        $this->throwOnValidationErrors($validated['errors']);

        return $this->repository->findAll($validated['values']);
    }

    public function getDetails(int $assignmentId): array
    {
        if ($assignmentId < 1) {
            throw new AssignmentInputValidationException([
                'id_affectation' => 'Identifiant d’affectation invalide.',
            ]);
        }

        $assignment = $this->repository->findById($assignmentId);
        if ($assignment === null) {
            throw new AssignmentNotFoundException('L’affectation demandée est introuvable.');
        }

        return $assignment;
    }

    public function assign(int $vehicleId, int $driverId): int
    {
        $validated = $this->validator->validateAssignmentIds($vehicleId, $driverId);
        $this->throwOnValidationErrors($validated['errors']);

        return $this->repository->createActive(
            $validated['values']['vehicle_id'],
            $validated['values']['driver_id']
        );
    }

    public function finish(int $assignmentId): void
    {
        if ($assignmentId < 1) {
            throw new AssignmentInputValidationException([
                'id_affectation' => 'Identifiant d’affectation invalide.',
            ]);
        }

        $this->repository->finishActive($assignmentId);
    }

    private function throwOnValidationErrors(array $errors): void
    {
        if ($errors !== []) {
            throw new AssignmentInputValidationException($errors);
        }
    }
}
