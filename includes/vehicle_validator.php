<?php
declare(strict_types=1);

final class VehicleValidator
{
    private const STATUSES = [
        'disponible',
        'affecte',
        'maintenance',
        'hors_service',
    ];

    /**
     * @return array{
     *     values: array{immatriculation: string, marque: string, modele: string, nombre_places: int, statut: string},
     *     errors: array<string, string>
     * }
     */
    public function validate(array $input): array
    {
        $errors = [];
        $immatriculation = $this->requiredText($input, 'immatriculation', 30, $errors);
        $marque = $this->requiredText($input, 'marque', 100, $errors);
        $modele = $this->requiredText($input, 'modele', 100, $errors);

        if ($immatriculation !== '') {
            $immatriculation = mb_strtoupper($immatriculation, 'UTF-8');
            if (mb_strlen($immatriculation, 'UTF-8') > 30) {
                $errors['immatriculation'] = 'L’immatriculation ne peut pas dépasser 30 caractères.';
            }
        }

        $nombrePlaces = $this->positiveInteger($input['nombre_places'] ?? null, $errors);
        $statut = $this->validStatus($input['statut'] ?? null, $errors);

        return [
            'values' => [
                'immatriculation' => $immatriculation,
                'marque' => $marque,
                'modele' => $modele,
                'nombre_places' => $nombrePlaces,
                'statut' => $statut,
            ],
            'errors' => $errors,
        ];
    }

    private function requiredText(
        array $input,
        string $field,
        int $maxLength,
        array &$errors
    ): string {
        if (!isset($input[$field]) || !is_string($input[$field])) {
            $errors[$field] = 'Ce champ est obligatoire.';
            return '';
        }

        $value = trim($input[$field]);
        if ($value === '') {
            $errors[$field] = 'Ce champ est obligatoire.';
            return '';
        }

        if (!mb_check_encoding($value, 'UTF-8')) {
            $errors[$field] = 'Ce champ contient un texte invalide.';
            return '';
        }

        if (mb_strlen($value, 'UTF-8') > $maxLength) {
            $errors[$field] = 'Ce champ dépasse la longueur maximale autorisée.';
            return '';
        }

        return $value;
    }

    private function positiveInteger($value, array &$errors): int
    {
        if (!is_int($value) && !is_string($value)) {
            $errors['nombre_places'] = 'Le nombre de places doit être un entier positif.';
            return 0;
        }

        $value = trim((string) $value);
        if (!preg_match('/^[0-9]+$/D', $value)) {
            $errors['nombre_places'] = 'Le nombre de places doit être un entier positif.';
            return 0;
        }

        $canonicalValue = ltrim($value, '0');
        if (
            $canonicalValue === ''
            || strlen($canonicalValue) > 10
            || (
                strlen($canonicalValue) === 10
                && strcmp($canonicalValue, '2147483647') > 0
            )
        ) {
            $errors['nombre_places'] = 'Le nombre de places doit être un entier positif valide.';
            return 0;
        }

        return (int) $canonicalValue;
    }

    private function validStatus($value, array &$errors): string
    {
        if (!is_string($value) || !in_array($value, self::STATUSES, true)) {
            $errors['statut'] = 'Le statut sélectionné n’est pas autorisé.';
            return '';
        }

        return $value;
    }
}

final class VehicleValidationException extends InvalidArgumentException
{
    private array $errors;

    public function __construct(array $errors)
    {
        parent::__construct('Les données du véhicule sont invalides.');
        $this->errors = $errors;
    }

    public function getErrors(): array
    {
        return $this->errors;
    }
}
