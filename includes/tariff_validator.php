<?php
declare(strict_types=1);

final class TariffValidator
{
    private const SERVICE_TYPES = ['taxi', 'colis'];
    private const STATUSES = ['actif', 'inactif'];

    /**
     * @return array{
     *     values: array{
     *         type_service: string,
     *         prix_base: string,
     *         prix_par_km: ?string,
     *         description: ?string,
     *         date_debut: string,
     *         date_fin: ?string,
     *         statut: string
     *     },
     *     errors: array<string, string>
     * }
     */
    public function validate(array $input): array
    {
        $errors = [];
        $typeService = $this->requiredChoice(
            $input['type_service'] ?? null,
            self::SERVICE_TYPES,
            'type_service',
            $errors
        );
        $prixBase = $this->requiredAmount($input['prix_base'] ?? null, 'prix_base', $errors);
        $prixParKm = $this->optionalAmount($input['prix_par_km'] ?? null, 'prix_par_km', $errors);
        $description = $this->optionalDescription($input['description'] ?? null, $errors);
        $dateDebut = $this->requiredDate($input['date_debut'] ?? null, 'date_debut', $errors);
        $dateFin = $this->optionalDate($input['date_fin'] ?? null, $errors);
        $statut = $this->requiredChoice(
            $input['statut'] ?? null,
            self::STATUSES,
            'statut',
            $errors
        );

        if ($dateDebut !== '' && $dateFin !== null && $dateFin < $dateDebut) {
            $errors['date_fin'] = 'La date de fin ne peut pas précéder la date de début.';
        }

        return [
            'values' => [
                'type_service' => $typeService,
                'prix_base' => $prixBase,
                'prix_par_km' => $prixParKm,
                'description' => $description,
                'date_debut' => $dateDebut,
                'date_fin' => $dateFin,
                'statut' => $statut,
            ],
            'errors' => $errors,
        ];
    }

    /**
     * @return array{
     *     values: array{type_service: ?string, statut: ?string},
     *     errors: array<string, string>
     * }
     */
    public function validateFilters(?string $typeService, ?string $status): array
    {
        $errors = [];
        $typeService = $this->optionalChoice(
            $typeService,
            self::SERVICE_TYPES,
            'type_service',
            $errors
        );
        $status = $this->optionalChoice($status, self::STATUSES, 'statut', $errors);

        return [
            'values' => [
                'type_service' => $typeService,
                'statut' => $status,
            ],
            'errors' => $errors,
        ];
    }

    private function requiredChoice(
        $value,
        array $allowedValues,
        string $field,
        array &$errors
    ): string {
        if (!is_string($value) || !in_array($value, $allowedValues, true)) {
            $errors[$field] = 'La valeur sélectionnée n’est pas autorisée.';
            return '';
        }

        return $value;
    }

    private function optionalChoice(
        ?string $value,
        array $allowedValues,
        string $field,
        array &$errors
    ): ?string {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $value = trim($value);
        if (!in_array($value, $allowedValues, true)) {
            $errors[$field] = 'Le filtre sélectionné n’est pas autorisé.';
            return null;
        }

        return $value;
    }

    private function requiredAmount($value, string $field, array &$errors): string
    {
        if (!is_string($value) && !is_int($value)) {
            $errors[$field] = 'Le montant doit être un entier positif ou nul.';
            return '0';
        }

        return $this->normalizeAmount((string) $value, $field, $errors, false);
    }

    private function optionalAmount($value, string $field, array &$errors): ?string
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        if (!is_string($value) && !is_int($value)) {
            $errors[$field] = 'Le montant doit être un entier positif ou nul.';
            return null;
        }

        return $this->normalizeAmount((string) $value, $field, $errors, true);
    }

    private function normalizeAmount(
        string $value,
        string $field,
        array &$errors,
        bool $nullable
    ): ?string {
        $value = trim($value);
        if (!preg_match('/^[0-9]+$/D', $value)) {
            $errors[$field] = 'Le montant doit être un entier positif ou nul.';
            return $nullable ? null : '0';
        }

        $normalized = ltrim($value, '0');
        if ($normalized === '') {
            $normalized = '0';
        }

        if (
            strlen($normalized) > 12
            || (
                strlen($normalized) === 12
                && strcmp($normalized, '999999999999') > 0
            )
        ) {
            $errors[$field] = 'Le montant dépasse la capacité de la colonne DECIMAL(12,0).';
            return $nullable ? null : '0';
        }

        return $normalized;
    }

    private function optionalDescription($value, array &$errors): ?string
    {
        if ($value === null) {
            return null;
        }

        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            $errors['description'] = 'La description doit être un texte UTF-8 valide.';
            return null;
        }

        $value = trim($value);
        if ($value === '') {
            return null;
        }

        if (mb_strlen($value, 'UTF-8') > 500) {
            $errors['description'] = 'La description ne peut pas dépasser 500 caractères.';
            return null;
        }

        return $value;
    }

    private function requiredDate($value, string $field, array &$errors): string
    {
        if (!is_string($value) || !$this->isValidDate($value)) {
            $errors[$field] = 'Une date valide au format AAAA-MM-JJ est obligatoire.';
            return '';
        }

        return $value;
    }

    private function optionalDate($value, array &$errors): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (!is_string($value) || !$this->isValidDate($value)) {
            $errors['date_fin'] = 'La date de fin doit être une date valide au format AAAA-MM-JJ.';
            return null;
        }

        return $value;
    }

    private function isValidDate(string $value): bool
    {
        if (!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $value, $matches)) {
            return false;
        }

        return checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1]);
    }
}

final class TariffValidationException extends InvalidArgumentException
{
    private array $errors;

    public function __construct(array $errors)
    {
        parent::__construct('Les données du tarif sont invalides.');
        $this->errors = $errors;
    }

    public function getErrors(): array
    {
        return $this->errors;
    }
}
