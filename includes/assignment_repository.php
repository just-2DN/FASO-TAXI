<?php
declare(strict_types=1);

require_once __DIR__ . '/assignment_validator.php';
require_once __DIR__ . '/vehicle_repository.php';

interface AssignmentRepositoryInterface
{
    public function findAll(array $filters): array;

    public function findById(int $assignmentId): ?array;

    public function createActive(int $vehicleId, int $driverId): int;

    public function finishActive(int $assignmentId): void;
}

final class AssignmentNotFoundException extends RuntimeException
{
}

final class AssignmentAlreadyFinishedException extends RuntimeException
{
}

final class VehicleForAssignmentNotFoundException extends RuntimeException
{
}

final class DriverForAssignmentNotFoundException extends RuntimeException
{
}

final class VehicleAlreadyAssignedException extends RuntimeException
{
}

final class DriverAlreadyAssignedException extends RuntimeException
{
}

final class VehicleUnavailableForAssignmentException extends RuntimeException
{
}

final class DriverUnavailableForAssignmentException extends RuntimeException
{
}

final class DriverPermitMissingException extends RuntimeException
{
}

final class DriverPermitInvalidException extends RuntimeException
{
}

final class DriverPermitExpiredException extends RuntimeException
{
}

final class AssignmentRepository implements AssignmentRepositoryInterface
{
    private const STATUSES = ['active', 'terminee'];

    private PDO $pdo;
    private AssignmentValidator $validator;

    public function __construct(PDO $pdo, ?AssignmentValidator $validator = null)
    {
        $this->pdo = $pdo;
        $this->validator = $validator ?? new AssignmentValidator();
    }

    /**
     * @param array{statut: ?string, immatriculation: ?string, chauffeur: ?string} $filters
     * @return array<int, array<string, mixed>>
     */
    public function findAll(array $filters): array
    {
        $conditions = [];
        $parameters = [];

        if (($filters['statut'] ?? null) !== null) {
            if (!in_array($filters['statut'], self::STATUSES, true)) {
                throw new InvalidArgumentException('Statut d’affectation invalide.');
            }
            $conditions[] = 'a.statut = :statut';
            $parameters['statut'] = $filters['statut'];
        }

        if (($filters['immatriculation'] ?? null) !== null) {
            $conditions[] = 'v.immatriculation LIKE :immatriculation';
            $parameters['immatriculation'] = '%' . $filters['immatriculation'] . '%';
        }

        if (($filters['chauffeur'] ?? null) !== null) {
            $conditions[] = '(u.nom LIKE :chauffeur_nom '
                . 'OR u.prenom LIKE :chauffeur_prenom '
                . 'OR ch.numero_permis LIKE :numero_permis)';
            $pattern = '%' . $filters['chauffeur'] . '%';
            $parameters['chauffeur_nom'] = $pattern;
            $parameters['chauffeur_prenom'] = $pattern;
            $parameters['numero_permis'] = $pattern;
        }

        $sql = $this->selectWithRelations()
            . ($conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions))
            . ' ORDER BY a.date_debut DESC, a.id_affectation DESC';

        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);

        return $statement->fetchAll();
    }

    public function findById(int $assignmentId): ?array
    {
        $statement = $this->pdo->prepare(
            $this->selectWithRelations() . ' WHERE a.id_affectation = :id_affectation'
        );
        $statement->execute(['id_affectation' => $assignmentId]);
        $assignment = $statement->fetch();

        return $assignment === false ? null : $assignment;
    }

    public function createActive(int $vehicleId, int $driverId): int
    {
        return $this->transaction(function () use ($vehicleId, $driverId): int {
            $vehicle = $this->lockVehicle($vehicleId);
            if ($vehicle === null) {
                throw new VehicleForAssignmentNotFoundException('Le véhicule demandé est introuvable.');
            }

            $driver = $this->lockDriver($driverId);
            if ($driver === null) {
                throw new DriverForAssignmentNotFoundException('Le chauffeur demandé est introuvable.');
            }

            $vehicleHasActiveAssignment = $this->hasActiveForVehicle($vehicleId);
            $driverHasActiveAssignment = $this->hasActiveForDriver($driverId);
            $errors = $this->validator->validateEligibility(
                $vehicle,
                $driver,
                $vehicleHasActiveAssignment,
                $driverHasActiveAssignment,
                (string) $driver['date_du_jour']
            );
            $this->throwOnEligibilityErrors($errors);

            if (
                !VehicleRepository::isStatusCompatibleWithActiveAssignment(
                    'affecte',
                    true
                )
            ) {
                throw new VehicleUnavailableForAssignmentException(
                    'Le statut affecté est incompatible avec une affectation active.'
                );
            }

            $insert = $this->pdo->prepare(
                'INSERT INTO affectations_vehicules '
                . '(id_chauffeur, id_vehicule, date_debut, date_fin, statut) '
                . 'VALUES (:id_chauffeur, :id_vehicule, CURRENT_TIMESTAMP, NULL, :statut)'
            );
            $insert->execute([
                'id_chauffeur' => $driverId,
                'id_vehicule' => $vehicleId,
                'statut' => 'active',
            ]);
            $assignmentId = (int) $this->pdo->lastInsertId();

            $updateVehicle = $this->pdo->prepare(
                'UPDATE vehicules SET statut = :statut_affecte '
                . 'WHERE id_vehicule = :id_vehicule AND statut = :statut_disponible'
            );
            $updateVehicle->execute([
                'statut_affecte' => 'affecte',
                'id_vehicule' => $vehicleId,
                'statut_disponible' => 'disponible',
            ]);

            if ($updateVehicle->rowCount() !== 1) {
                throw new VehicleUnavailableForAssignmentException(
                    'Le véhicule n’est plus disponible.'
                );
            }

            return $assignmentId;
        });
    }

    public function finishActive(int $assignmentId): void
    {
        $this->transaction(function () use ($assignmentId): void {
            $initialLookup = $this->pdo->prepare(
                'SELECT id_vehicule FROM affectations_vehicules '
                . 'WHERE id_affectation = :id_affectation'
            );
            $initialLookup->execute(['id_affectation' => $assignmentId]);
            $vehicleId = $initialLookup->fetchColumn();

            if ($vehicleId === false) {
                throw new AssignmentNotFoundException('L’affectation demandée est introuvable.');
            }

            $vehicle = $this->lockVehicle((int) $vehicleId);
            if ($vehicle === null) {
                throw new VehicleForAssignmentNotFoundException(
                    'Le véhicule associé à l’affectation est introuvable.'
                );
            }

            $lockAssignment = $this->pdo->prepare(
                'SELECT id_affectation, id_vehicule, statut '
                . 'FROM affectations_vehicules '
                . 'WHERE id_affectation = :id_affectation FOR UPDATE'
            );
            $lockAssignment->execute(['id_affectation' => $assignmentId]);
            $assignment = $lockAssignment->fetch();

            if ($assignment === false) {
                throw new AssignmentNotFoundException('L’affectation demandée est introuvable.');
            }
            if ((int) $assignment['id_vehicule'] !== (int) $vehicleId) {
                throw new RuntimeException('Le véhicule associé a changé pendant le traitement.');
            }
            if ($assignment['statut'] !== 'active') {
                throw new AssignmentAlreadyFinishedException(
                    'Cette affectation n’est plus active.'
                );
            }

            $finish = $this->pdo->prepare(
                'UPDATE affectations_vehicules SET statut = :statut_terminee, '
                . 'date_fin = CURRENT_TIMESTAMP '
                . 'WHERE id_affectation = :id_affectation AND statut = :statut_active'
            );
            $finish->execute([
                'statut_terminee' => 'terminee',
                'id_affectation' => $assignmentId,
                'statut_active' => 'active',
            ]);

            if ($finish->rowCount() !== 1) {
                throw new AssignmentAlreadyFinishedException(
                    'Cette affectation a déjà été terminée.'
                );
            }

            $remainingActive = $this->hasActiveForVehicle((int) $vehicleId);
            if (
                !$remainingActive
                && $vehicle['statut'] === 'affecte'
                && VehicleRepository::isStatusCompatibleWithActiveAssignment(
                    'disponible',
                    false
                )
            ) {
                $releaseVehicle = $this->pdo->prepare(
                    'UPDATE vehicules v SET statut = :statut_disponible '
                    . 'WHERE v.id_vehicule = :id_vehicule '
                    . 'AND v.statut = :statut_affecte '
                    . 'AND NOT EXISTS ('
                    . 'SELECT 1 FROM affectations_vehicules a '
                    . 'WHERE a.id_vehicule = v.id_vehicule AND a.statut = :statut_active'
                    . ')'
                );
                $releaseVehicle->execute([
                    'statut_disponible' => 'disponible',
                    'id_vehicule' => (int) $vehicleId,
                    'statut_affecte' => 'affecte',
                    'statut_active' => 'active',
                ]);
            }
        });
    }

    private function lockVehicle(int $vehicleId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id_vehicule, statut FROM vehicules '
            . 'WHERE id_vehicule = :id_vehicule FOR UPDATE'
        );
        $statement->execute(['id_vehicule' => $vehicleId]);
        $vehicle = $statement->fetch();

        return $vehicle === false ? null : $vehicle;
    }

    private function lockDriver(int $driverId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id_chauffeur, statut_disponibilite, date_validite_permis, '
            . 'CURRENT_DATE() AS date_du_jour '
            . 'FROM chauffeurs WHERE id_chauffeur = :id_chauffeur FOR UPDATE'
        );
        $statement->execute(['id_chauffeur' => $driverId]);
        $driver = $statement->fetch();

        return $driver === false ? null : $driver;
    }

    private function hasActiveForVehicle(int $vehicleId): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT id_affectation FROM affectations_vehicules '
            . 'WHERE id_vehicule = :id_vehicule AND statut = :statut '
            . 'LIMIT 1 FOR UPDATE'
        );
        $statement->execute([
            'id_vehicule' => $vehicleId,
            'statut' => 'active',
        ]);

        return $statement->fetchColumn() !== false;
    }

    private function hasActiveForDriver(int $driverId): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT id_affectation FROM affectations_vehicules '
            . 'WHERE id_chauffeur = :id_chauffeur AND statut = :statut '
            . 'LIMIT 1 FOR UPDATE'
        );
        $statement->execute([
            'id_chauffeur' => $driverId,
            'statut' => 'active',
        ]);

        return $statement->fetchColumn() !== false;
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

    private function selectWithRelations(): string
    {
        return 'SELECT a.id_affectation, a.id_vehicule, a.id_chauffeur, '
            . 'a.date_debut, a.date_fin, a.statut AS statut_affectation, '
            . 'v.immatriculation, v.marque, v.modele, v.nombre_places, '
            . 'v.statut AS statut_vehicule, '
            . 'ch.numero_permis, ch.date_validite_permis, '
            . 'ch.statut_disponibilite AS statut_disponibilite_chauffeur, '
            . 'u.nom AS chauffeur_nom, u.prenom AS chauffeur_prenom '
            . 'FROM affectations_vehicules a '
            . 'INNER JOIN vehicules v ON v.id_vehicule = a.id_vehicule '
            . 'INNER JOIN chauffeurs ch ON ch.id_chauffeur = a.id_chauffeur '
            . 'INNER JOIN utilisateurs u ON u.id_utilisateur = ch.id_utilisateur';
    }

    /**
     * @param callable(): mixed $operation
     * @return mixed
     */
    private function transaction(callable $operation)
    {
        if ($this->pdo->inTransaction()) {
            throw new LogicException('Le dépôt doit contrôler sa propre transaction.');
        }

        $this->pdo->beginTransaction();
        try {
            $result = $operation();
            $this->pdo->commit();

            return $result;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $exception;
        }
    }
}
