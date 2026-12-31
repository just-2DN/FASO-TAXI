<?php
declare(strict_types=1);

class VehicleRepository
{
    private const STATUSES = [
        'disponible',
        'affecte',
        'maintenance',
        'hors_service',
    ];

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Retourne les véhicules correspondant à la recherche et au statut.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findAll(string $search = '', ?string $status = null): array
    {
        $search = trim($search);

        if ($status === '') {
            $status = null;
        }

        if ($status !== null && !in_array($status, self::STATUSES, true)) {
            throw new InvalidArgumentException('Statut de véhicule invalide.');
        }

        $conditions = [];
        $parameters = [];

        if ($search !== '') {
            $conditions[] = '(v.immatriculation LIKE :immatriculation'
                . ' OR v.marque LIKE :marque'
                . ' OR v.modele LIKE :modele)';

            $pattern = '%' . $search . '%';
            $parameters['immatriculation'] = $pattern;
            $parameters['marque'] = $pattern;
            $parameters['modele'] = $pattern;
        }

        if ($status !== null) {
            $conditions[] = 'v.statut = :statut';
            $parameters['statut'] = $status;
        }

        $sql = 'SELECT v.id_vehicule, v.immatriculation, v.marque, '
            . 'v.modele, v.nombre_places, v.statut, '
            . 'EXISTS ('
            . 'SELECT 1 FROM affectations_vehicules a '
            . 'WHERE a.id_vehicule = v.id_vehicule AND a.statut = :active_status'
            . ') AS affectation_active '
            . 'FROM vehicules v';

        if ($conditions !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }

        $sql .= ' ORDER BY v.immatriculation ASC, v.id_vehicule ASC';
        $parameters['active_status'] = 'active';

        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);

        return $statement->fetchAll();
    }

    public function findById(int $vehicleId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id_vehicule, immatriculation, marque, modele, nombre_places, statut '
            . 'FROM vehicules WHERE id_vehicule = :id_vehicule'
        );
        $statement->execute(['id_vehicule' => $vehicleId]);
        $vehicle = $statement->fetch();

        return $vehicle === false ? null : $vehicle;
    }

    public function isImmatriculationTaken(
        string $immatriculation,
        ?int $exceptVehicleId = null
    ): bool {
        $sql = 'SELECT EXISTS ('
            . 'SELECT 1 FROM vehicules WHERE immatriculation = :immatriculation';
        $parameters = ['immatriculation' => $immatriculation];

        if ($exceptVehicleId !== null) {
            $sql .= ' AND id_vehicule <> :except_vehicle_id';
            $parameters['except_vehicle_id'] = $exceptVehicleId;
        }

        $sql .= ')';
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);

        return (bool) $statement->fetchColumn();
    }

    public function hasActiveAssignment(int $vehicleId): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT EXISTS ('
            . 'SELECT 1 FROM affectations_vehicules '
            . 'WHERE id_vehicule = :id_vehicule AND statut = :statut'
            . ')'
        );
        $statement->execute([
            'id_vehicule' => $vehicleId,
            'statut' => 'active',
        ]);

        return (bool) $statement->fetchColumn();
    }

    public function hasAssignmentHistory(int $vehicleId): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT EXISTS ('
            . 'SELECT 1 FROM affectations_vehicules '
            . 'WHERE id_vehicule = :id_vehicule'
            . ')'
        );
        $statement->execute(['id_vehicule' => $vehicleId]);

        return (bool) $statement->fetchColumn();
    }

    /**
     * Insère des données déjà validées par VehicleService.
     *
     * @param array{immatriculation: string, marque: string, modele: string, nombre_places: int, statut: string} $vehicle
     */
    public function insertValidated(array $vehicle): int
    {
        return $this->inTransaction(function () use ($vehicle): int {
            if ($vehicle['statut'] === 'affecte') {
                throw new InvalidArgumentException('Le statut « affecté » est réservé au mécanisme d’affectation.');
            }
            if ($this->isImmatriculationTaken($vehicle['immatriculation'])) {
                throw new VehicleDuplicateImmatriculationException(
                    'Cette immatriculation est déjà enregistrée.'
                );
            }

            $statement = $this->pdo->prepare(
                'INSERT INTO vehicules '
                . '(immatriculation, marque, modele, nombre_places, statut) '
                . 'VALUES (:immatriculation, :marque, :modele, :nombre_places, :statut)'
            );

            try {
                $statement->execute($vehicle);
            } catch (PDOException $exception) {
                $this->throwIfDuplicateImmatriculation($exception);
                throw $exception;
            }

            return (int) $this->pdo->lastInsertId();
        });
    }

    /**
     * Met à jour des données déjà validées par VehicleService.
     *
     * @param array{immatriculation: string, marque: string, modele: string, nombre_places: int, statut: string} $vehicle
     */
    public function updateValidated(int $vehicleId, array $vehicle): void
    {
        $this->inTransaction(function () use ($vehicleId, $vehicle): void {
            $lock = $this->pdo->prepare(
                'SELECT id_vehicule FROM vehicules '
                . 'WHERE id_vehicule = :id_vehicule FOR UPDATE'
            );
            $lock->execute(['id_vehicule' => $vehicleId]);

            if ($lock->fetchColumn() === false) {
                throw new VehicleNotFoundException('Le véhicule demandé est introuvable.');
            }

            if ($this->isImmatriculationTaken($vehicle['immatriculation'], $vehicleId)) {
                throw new VehicleDuplicateImmatriculationException(
                    'Cette immatriculation est déjà utilisée par un autre véhicule.'
                );
            }

            $hasActiveAssignment = $this->hasActiveAssignment($vehicleId);
            if (!self::isStatusCompatibleWithActiveAssignment($vehicle['statut'], $hasActiveAssignment)) {
                throw new VehicleActiveAssignmentException(
                    $hasActiveAssignment
                        ? 'Un véhicule affecté doit conserver le statut « affecté » jusqu’à la fin de son affectation.'
                        : 'Le statut « affecté » ne peut être défini que par le mécanisme d’affectation.'
                );
            }

            $statement = $this->pdo->prepare(
                'UPDATE vehicules SET '
                . 'immatriculation = :immatriculation, marque = :marque, '
                . 'modele = :modele, nombre_places = :nombre_places, statut = :statut '
                . 'WHERE id_vehicule = :id_vehicule'
            );
            $parameters = $vehicle;
            $parameters['id_vehicule'] = $vehicleId;

            try {
                $statement->execute($parameters);
            } catch (PDOException $exception) {
                $this->throwIfDuplicateImmatriculation($exception);
                throw $exception;
            }
        });
    }

    public static function isStatusCompatibleWithActiveAssignment(
        string $status,
        bool $hasActiveAssignment
    ): bool {
        return $hasActiveAssignment ? $status === 'affecte' : $status !== 'affecte';
    }

    public static function isDuplicateKeyException(PDOException $exception): bool
    {
        $errorInfo = $exception->errorInfo ?? [];

        return isset($errorInfo[0], $errorInfo[1])
            && $errorInfo[0] === '23000'
            && (int) $errorInfo[1] === 1062;
    }

    private function throwIfDuplicateImmatriculation(PDOException $exception): void
    {
        if (self::isDuplicateKeyException($exception)) {
            throw new VehicleDuplicateImmatriculationException(
                'Cette immatriculation est déjà enregistrée.',
                0,
                $exception
            );
        }
    }

    /**
     * @param callable(): mixed $operation
     * @return mixed
     */
    private function inTransaction(callable $operation)
    {
        $ownsTransaction = !$this->pdo->inTransaction();

        if ($ownsTransaction) {
            $this->pdo->beginTransaction();
        }

        try {
            $result = $operation();

            if ($ownsTransaction) {
                $this->pdo->commit();
            }

            return $result;
        } finally {
            if ($ownsTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }
}

final class VehicleDuplicateImmatriculationException extends RuntimeException
{
}

final class VehicleNotFoundException extends RuntimeException
{
}

final class VehicleActiveAssignmentException extends RuntimeException
{
}

final class VehicleAssignmentHistoryException extends RuntimeException
{
}
