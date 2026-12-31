<?php
declare(strict_types=1);

require_once __DIR__ . '/payment_repository.php';
require_once __DIR__ . '/payment_validator.php';

final class PaymentNotFoundException extends RuntimeException
{
}

final class PaymentAlreadyProcessedException extends RuntimeException
{
    private ?string $currentStatus;

    public function __construct(?string $currentStatus)
    {
        parent::__construct(
            'Ce paiement n’est plus en attente ; sa décision ne peut pas être remplacée.'
        );
        $this->currentStatus = $currentStatus;
    }

    public function getCurrentStatus(): ?string
    {
        return $this->currentStatus;
    }
}

final class PaymentService
{
    private PaymentRepository $repository;
    private PaymentValidator $validator;

    public function __construct(PaymentRepository $repository, PaymentValidator $validator)
    {
        $this->repository = $repository;
        $this->validator = $validator;
    }

    public function findAll(array $filters = []): array
    {
        $validated = $this->validator->validateFilters($filters);
        $this->throwOnValidationErrors($validated['errors']);

        return $this->repository->findAll($validated['values']);
    }

    public function getDetails(int $paymentId): array
    {
        if ($paymentId < 1) {
            throw new PaymentValidationException([
                'id_paiement' => 'Identifiant de paiement invalide.',
            ]);
        }

        $payment = $this->repository->findById($paymentId);
        if ($payment === null) {
            throw new PaymentNotFoundException('Le paiement demandé est introuvable.');
        }

        return $payment;
    }

    public function validatePayment(int $paymentId, int $administratorId): void
    {
        $this->decide($paymentId, $administratorId, 'valide');
    }

    public function rejectPayment(int $paymentId, int $administratorId): void
    {
        $this->decide($paymentId, $administratorId, 'rejete');
    }

    private function decide(int $paymentId, int $administratorId, string $decision): void
    {
        $validated = $this->validator->validateDecision($paymentId, $administratorId);
        $this->throwOnValidationErrors($validated['errors']);

        if (
            $this->repository->decideIfPending(
                $validated['values']['payment_id'],
                $validated['values']['administrator_id'],
                $decision
            )
        ) {
            return;
        }

        $payment = $this->repository->findById($paymentId);
        if ($payment === null) {
            throw new PaymentNotFoundException('Le paiement demandé est introuvable.');
        }

        throw new PaymentAlreadyProcessedException(
            $payment['statut_paiement'] === null
                ? null
                : (string) $payment['statut_paiement']
        );
    }

    private function throwOnValidationErrors(array $errors): void
    {
        if ($errors !== []) {
            throw new PaymentValidationException($errors);
        }
    }
}
