<?php
declare(strict_types=1);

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

    /**
     * Insère des valeurs déjà validées par TariffService.
     *
     * @param array<string, mixed> $tariff
     */
    public function insertValidated(array $tariff): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO tarifs '
            . '(type_service, prix_base, prix_par_km, description, date_debut, date_fin, statut) '
            . 'VALUES (:type_service, :prix_base, :prix_par_km, :description, '
            . ':date_debut, :date_fin, :statut)'
        );
        $statement->execute($tariff);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Met à jour des valeurs déjà validées par TariffService.
     *
     * @param array<string, mixed> $tariff
     */
    public function updateValidated(int $tariffId, array $tariff): void
    {
        $this->assertExists($tariffId);

        $statement = $this->pdo->prepare(
            'UPDATE tarifs SET type_service = :type_service, prix_base = :prix_base, '
            . 'prix_par_km = :prix_par_km, description = :description, '
            . 'date_debut = :date_debut, date_fin = :date_fin, statut = :statut '
            . 'WHERE id_tarif = :id_tarif'
        );
        $tariff['id_tarif'] = $tariffId;
        $statement->execute($tariff);
    }

    public function setStatus(int $tariffId, string $status): void
    {
        if (!in_array($status, self::STATUSES, true)) {
            throw new InvalidArgumentException('Statut de tarif invalide.');
        }

        $this->assertExists($tariffId);
        $statement = $this->pdo->prepare(
            'UPDATE tarifs SET statut = :statut WHERE id_tarif = :id_tarif'
        );
        $statement->execute([
            'statut' => $status,
            'id_tarif' => $tariffId,
        ]);
    }

    private function assertExists(int $tariffId): void
    {
        if ($tariffId < 1 || $this->findById($tariffId) === null) {
            throw new OutOfBoundsException('Le tarif demandé est introuvable.');
        }
    }
}
