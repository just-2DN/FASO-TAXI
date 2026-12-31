<?php
declare(strict_types=1);

final class PaymentValidator
{
    private const STATUSES = ['en_attente', 'valide', 'rejete'];
    private const PAYMENT_TYPES = ['acompte', 'solde', 'total'];

    /**
     * @return array{
     *     values: array{
     *         reference_transaction: ?string,
     *         id_commande: ?int,
     *         statut_paiement: ?string,
     *         type_paiement: ?string
     *     },
     *     errors: array<string, string>
     * }
     */
    public function validateFilters(array $input): array
    {
        $errors = [];

        return [
            'values' => [
                'reference_transaction' => $this->optionalText(
                    $input['reference_transaction'] ?? null,
                    'reference_transaction',
                    $errors
                ),
                'id_commande' => $this->optionalPositiveId(
                    $input['id_commande'] ?? null,
                    'id_commande',
                    $errors
                ),
                'statut_paiement' => $this->optionalChoice(
                    $input['statut_paiement'] ?? null,
                    self::STATUSES,
                    'statut_paiement',
                    $errors
                ),
                'type_paiement' => $this->optionalChoice(
                    $input['type_paiement'] ?? null,
                    self::PAYMENT_TYPES,
                    'type_paiement',
                    $errors
                ),
            ],
            'errors' => $errors,
        ];
    }

    /**
     * @return array{values: array{payment_id: int, administrator_id: int}, errors: array<string, string>}
     */
    public function validateDecision(int $paymentId, int $administratorId): array
    {
        $errors = [];
        if ($paymentId < 1) {
            $errors['id_paiement'] = 'Identifiant de paiement invalide.';
        }
        if ($administratorId < 1) {
            $errors['id_administrateur'] = 'Identifiant administrateur invalide.';
        }

        return [
            'values' => [
                'payment_id' => $paymentId,
                'administrator_id' => $administratorId,
            ],
            'errors' => $errors,
        ];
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

    private function optionalPositiveId($value, string $field, array &$errors): ?int
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        if (!is_int($value) && !is_string($value)) {
            $errors[$field] = 'L’identifiant doit être un entier positif.';
            return null;
        }

        $value = trim((string) $value);
        if (!preg_match('/^[0-9]+$/D', $value)) {
            $errors[$field] = 'L’identifiant doit être un entier positif.';
            return null;
        }

        $normalized = ltrim($value, '0');
        if (
            $normalized === ''
            || strlen($normalized) > 10
            || (
                strlen($normalized) === 10
                && strcmp($normalized, '2147483647') > 0
            )
        ) {
            $errors[$field] = 'L’identifiant doit être un entier positif valide.';
            return null;
        }

        return (int) $normalized;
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
}

final class PaymentValidationException extends InvalidArgumentException
{
    private array $errors;

    public function __construct(array $errors)
    {
        parent::__construct('Les paramètres de paiement sont invalides.');
        $this->errors = $errors;
    }

    public function getErrors(): array
    {
        return $this->errors;
    }
}
