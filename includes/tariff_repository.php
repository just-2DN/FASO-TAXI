<?php
declare(strict_types=1);

final class TariffPeriodOverlapException extends RuntimeException
{
}

final class TariffPeriodExpiredException extends RuntimeException
{
}

final class ApplicableTariffNotFoundException extends RuntimeException
{
}

final class AmbiguousApplicableTariffException extends RuntimeException
{
}

class TariffRepository
{
    private const SERVICE_TYPES = ['taxi', 'colis'];
    private const STATUSES = ['actif', 'inactif'];

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function findAll(?string $typeService = null, ?string $status = null): array
    {
        if ($typeService !== null && !in_array($typeService, self::SERVICE_TYPES, true)) {
            throw new InvalidArgumentException('Type de service invalide.');
        }
        if ($status !== null && !in_array($status, self::STATUSES, true)) {
            throw new InvalidArgumentException('Statut de tarif invalide.');
        }

        $conditions = [];
        $parameters = [];
        if ($typeService !== null) {
            $conditions[] = 'type_service = :type_service';
            $parameters['type_service'] = $typeService;
        }
        if ($status !== null) {
            $conditions[] = 'statut = :statut';
            $parameters['statut'] = $status;
        }

        $sql = 'SELECT id_tarif, type_service, prix_base, prix_par_km, '
            . 'description, date_debut, date_fin, statut FROM tarifs';
        if ($conditions !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }
        $sql .= ' ORDER BY date_debut DESC, id_tarif DESC';

        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);

        return $statement->fetchAll();
    }

    public function findById(int $tariffId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id_tarif, type_service, prix_base, prix_par_km, '
            . 'description, date_debut, date_fin, statut '
            . 'FROM tarifs WHERE id_tarif = :id_tarif'
        );
        $statement->execute(['id_tarif' => $tariffId]);
        $tariff = $statement->fetch();

        return $tariff === false ? null : $tariff;
    }

    public function findApplicable(string $typeService, string $serviceDate): array
    {
        if (!in_array($typeService, self::SERVICE_TYPES, true)) {
            throw new InvalidArgumentException('Type de service invalide.');
        }

        $statement = $this->pdo->prepare(
            'SELECT id_tarif, type_service, prix_base, prix_par_km '
            . 'FROM tarifs WHERE type_service = :type_service AND statut = :statut '
            . 'AND date_debut <= :service_date '
            . 'AND (date_fin IS NULL OR date_fin >= :service_date_fin) '
            . 'ORDER BY date_debut DESC, id_tarif DESC LIMIT 2'
        );
        $statement->execute([
            'type_service' => $typeService,
            'statut' => 'actif',
            'service_date' => $serviceDate,
            'service_date_fin' => $serviceDate,
        ]);
        $tariffs = $statement->fetchAll();

        if ($tariffs === []) {
            throw new ApplicableTariffNotFoundException(
                'Aucun tarif actif ne couvre la date de service sélectionnée.'
            );
        }
        if (count($tariffs) > 1) {
            throw new AmbiguousApplicableTariffException(
                'Plusieurs tarifs actifs couvrent cette date. Contactez l’administration.'
            );
        }

        return $tariffs[0];
    }

    /**
     * Insère des valeurs déjà validées par TariffService.
     *
     * @param array<string, mixed> $tariff
     */
    public function insertValidated(array $tariff): int
    {
        return $this->transaction(function () use ($tariff): int {
            if ($tariff['statut'] === 'actif') {
                $this->assertPeriodNotExpired($tariff);
                $this->assertNoActiveOverlap($tariff);
            }

            $statement = $this->pdo->prepare(
                'INSERT INTO tarifs '
                . '(type_service, prix_base, prix_par_km, description, date_debut, date_fin, statut) '
                . 'VALUES (:type_service, :prix_base, :prix_par_km, :description, '
                . ':date_debut, :date_fin, :statut)'
            );
            $statement->execute($tariff);

            return (int) $this->pdo->lastInsertId();
        });
    }

    /**
     * Met à jour des valeurs déjà validées par TariffService.
     *
     * @param array<string, mixed> $tariff
     */
    public function updateValidated(int $tariffId, array $tariff): void
    {
        $this->transaction(function () use ($tariffId, $tariff): void {
            $this->lockExistingTariff($tariffId);

            if ($tariff['statut'] === 'actif') {
                $this->assertPeriodNotExpired($tariff);
                $this->assertNoActiveOverlap($tariff, $tariffId);
            }

            $statement = $this->pdo->prepare(
                'UPDATE tarifs SET type_service = :type_service, prix_base = :prix_base, '
                . 'prix_par_km = :prix_par_km, description = :description, '
                . 'date_debut = :date_debut, date_fin = :date_fin, statut = :statut '
                . 'WHERE id_tarif = :id_tarif'
            );
            $tariff['id_tarif'] = $tariffId;
            $statement->execute($tariff);
        });
    }

    public function setStatus(int $tariffId, string $status): void
    {
        if (!in_array($status, self::STATUSES, true)) {
            throw new InvalidArgumentException('Statut de tarif invalide.');
        }

        $this->transaction(function () use ($tariffId, $status): void {
            $tariff = $this->lockExistingTariff($tariffId);

            if ($status === 'actif') {
                $this->assertPeriodNotExpired($tariff);
                $tariff['statut'] = 'actif';
                $this->assertNoActiveOverlap($tariff, $tariffId);
            }

            $statement = $this->pdo->prepare(
                'UPDATE tarifs SET statut = :statut WHERE id_tarif = :id_tarif'
            );
            $statement->execute([
                'statut' => $status,
                'id_tarif' => $tariffId,
            ]);
        });
    }

    /**
     * Un tarif actif ne peut pas être créé ou réactivé avec une date de fin passée.
     *
     * @param array<string, mixed> $tariff
     */
    private function assertPeriodNotExpired(array $tariff): void
    {
        if ($tariff['date_fin'] !== null && $tariff['date_fin'] < date('Y-m-d')) {
            throw new TariffPeriodExpiredException(
                'Un tarif dont la période est terminée doit être enregistré comme inactif.'
            );
        }
    }

    /**
     * Verrouille les tarifs du même service avant de contrôler les périodes.
     * Les bornes sont inclusives : deux tarifs ne peuvent pas se chevaucher
     * sur une même journée.
     *
     * @param array<string, mixed> $tariff
     */
    private function assertNoActiveOverlap(array $tariff, ?int $exceptTariffId = null): void
    {
        $lock = $this->pdo->prepare(
            'SELECT id_tarif, date_debut, date_fin, statut '
            . 'FROM tarifs WHERE type_service = :type_service '
            . 'ORDER BY id_tarif FOR UPDATE'
        );
        $lock->execute(['type_service' => $tariff['type_service']]);

        $newStart = (string) $tariff['date_debut'];
        $newEnd = $tariff['date_fin'] === null ? '9999-12-31' : (string) $tariff['date_fin'];

        foreach ($lock->fetchAll() as $existing) {
            if (
                $existing['statut'] !== 'actif'
                || ($exceptTariffId !== null && (int) $existing['id_tarif'] === $exceptTariffId)
            ) {
                continue;
            }

            $existingStart = (string) $existing['date_debut'];
            $existingEnd = $existing['date_fin'] === null
                ? '9999-12-31'
                : (string) $existing['date_fin'];

            if ($newStart <= $existingEnd && $existingStart <= $newEnd) {
                throw new TariffPeriodOverlapException(
                    'Un tarif actif existe déjà pour ce service sur une partie de cette période. '
                    . 'Désactivez-le ou choisissez des dates qui ne se chevauchent pas.'
                );
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function lockExistingTariff(int $tariffId): array
    {
        if ($tariffId < 1) {
            throw new OutOfBoundsException('Identifiant de tarif invalide.');
        }

        $statement = $this->pdo->prepare(
            'SELECT id_tarif, type_service, date_debut, date_fin, statut '
            . 'FROM tarifs WHERE id_tarif = :id_tarif FOR UPDATE'
        );
        $statement->execute(['id_tarif' => $tariffId]);
        $tariff = $statement->fetch();

        if ($tariff === false) {
            throw new OutOfBoundsException('Le tarif demandé est introuvable.');
        }

        return $tariff;
    }

    /**
     * @param callable(): mixed $operation
     * @return mixed
     */
    private function transaction(callable $operation)
    {
        if ($this->pdo->inTransaction()) {
            throw new LogicException('Le dépôt de tarifs doit contrôler sa propre transaction.');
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
