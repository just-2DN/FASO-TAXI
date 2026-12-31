<?php
declare(strict_types=1);

final class AssignmentValidator
{
    private const STATUSES = ['active', 'terminee'];

    /**
     * @return array{
     *     values: array{statut: ?string, immatriculation: ?string, chauffeur: ?string},
     *     errors: array<string, string>
     * }
     */
    public function validateFilters(array $input): array
    {
        $errors = [];

        return [
            'values' => [
                'statut' => $this->optionalChoice(
                    $input['statut'] ?? null,
                    self::STATUSES,
                    'statut',
                    $errors
                ),
                'immatriculation' => $this->optionalText(
                    $input['immatriculation'] ?? null,
                    'immatriculation',
                    $errors
                ),
                'chauffeur' => $this->optionalText(
                    $input['chauffeur'] ?? null,
                    'chauffeur',
                    $errors
                ),
            ],
            'errors' => $errors,
        ];
    }

    /**
     * @return array{values: array{vehicle_id: int, driver_id: int}, errors: array<string, string>}
     */
    public function validateAssignmentIds(int $vehicleId, int $driverId): array
    {
        $errors = [];
        if ($vehicleId < 1) {
            $errors['id_vehicule'] = 'Identifiant de véhicule invalide.';
        }
        if ($driverId < 1) {
            $errors['id_chauffeur'] = 'Identifiant de chauffeur invalide.';
        }

        return [
            'values' => [
                'vehicle_id' => $vehicleId,
                'driver_id' => $driverId,
            ],
            'errors' => $errors,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function validateEligibility(
        array $vehicle,
        array $driver,
        bool $vehicleHasActiveAssignment,
        bool $driverHasActiveAssignment,
        string $today
    ): array {
        $errors = [];

        if ($vehicleHasActiveAssignment) {
            $errors['vehicle_active'] = 'Le véhicule possède déjà une affectation active.';
        } elseif (($vehicle['statut'] ?? null) !== 'disponible') {
            $errors['vehicle_status'] = 'Le véhicule n’est pas disponible.';
        }

        if (($driver['statut_compte'] ?? 'actif') !== 'actif') {
            $errors['driver_status'] = 'Le compte utilisateur du chauffeur n’est pas actif.';
        } elseif ($driverHasActiveAssignment) {
            $errors['driver_active'] = 'Le chauffeur possède déjà une affectation active.';
        } elseif (($driver['statut_disponibilite'] ?? null) !== 'disponible') {
            $errors['driver_status'] = 'Le chauffeur n’est pas disponible.';
        }

        $validityDate = $driver['date_validite_permis'] ?? null;
        if ($validityDate === null || $validityDate === '') {
            $errors['permit_missing'] = 'La date de validité du permis est absente.';
        } elseif (!$this->isValidDate($validityDate) || !$this->isValidDate($today)) {
            $errors['permit_date_invalid'] = 'La date de validité du permis est invalide.';
        } elseif ($validityDate < $today) {
            $errors['permit_expired'] = 'Le permis du chauffeur est expiré.';
        }

        return $errors;
    }

    private function optionalChoice(
        $value,
        array $allowedValues,
        string $field,
        array &$errors
    ): ?string {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        if (!is_string($value) || !in_array($value, $allowedValues, true)) {
            $errors[$field] = 'La valeur de filtre n’est pas autorisée.';
            return null;
        }

        return $value;
    }

    private function optionalText($value, string $field, array &$errors): ?string
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        if (!is_string($value)) {
            $errors[$field] = 'Le filtre doit être un texte.';
            return null;
        }

        return trim($value);
    }

    private function isValidDate($value): bool
    {
        if (!is_string($value) || !preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $value, $matches)) {
            return false;
        }

        return checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1]);
    }
}

final class AssignmentInputValidationException extends InvalidArgumentException
{
    private array $errors;

    public function __construct(array $errors)
    {
        parent::__construct('Les paramètres d’affectation sont invalides.');
        $this->errors = $errors;
    }

    public function getErrors(): array
    {
        return $this->errors;
    }
}
