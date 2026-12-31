<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/payment_repository.php';
require_once __DIR__ . '/../includes/payment_validator.php';
require_once __DIR__ . '/../includes/payment_service.php';

function assertPaymentTest(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$initialPayments = [
    101 => [
        'id_paiement' => 101,
        'id_commande' => 5001,
        'id_administrateur_validation' => null,
        'montant' => '500',
        'type_paiement' => 'acompte',
        'mode_paiement' => 'mobile_money',
        'reference_transaction' => 'REF-TAXI-101',
        'statut_paiement' => 'en_attente',
        'date_paiement' => '2026-12-01 10:00:00',
        'date_validation' => null,
        'commande_type_service' => 'taxi',
        'commande_montant_estime' => '1000',
        'commande_montant_final' => null,
        'commande_statut' => 'en_attente_validation',
        'client_nom' => 'Test',
        'client_prenom' => 'Client',
    ],
    102 => [
        'id_paiement' => 102,
        'id_commande' => 5002,
        'id_administrateur_validation' => 70,
        'montant' => '800',
        'type_paiement' => 'total',
        'mode_paiement' => 'mobile_money',
        'reference_transaction' => 'REF-COLIS-102',
        'statut_paiement' => 'valide',
        'date_paiement' => '2026-12-01 11:00:00',
        'date_validation' => '2026-12-01 11:05:00',
        'commande_type_service' => 'colis',
        'commande_montant_estime' => '800',
        'commande_montant_final' => null,
        'commande_statut' => 'en_attente_validation',
        'client_nom' => 'Test',
        'client_prenom' => 'Client',
    ],
    103 => [
        'id_paiement' => 103,
        'id_commande' => 5003,
        'id_administrateur_validation' => 71,
        'montant' => '300',
        'type_paiement' => 'solde',
        'mode_paiement' => 'mobile_money',
        'reference_transaction' => 'REF-TAXI-103',
        'statut_paiement' => 'rejete',
        'date_paiement' => '2026-12-01 12:00:00',
        'date_validation' => '2026-12-01 12:05:00',
        'commande_type_service' => 'taxi',
        'commande_montant_estime' => '1000',
        'commande_montant_final' => null,
        'commande_statut' => 'en_attente_validation',
        'client_nom' => 'Test',
        'client_prenom' => 'Client',
    ],
    104 => [
        'id_paiement' => 104,
        'id_commande' => 5004,
        'id_administrateur_validation' => null,
        'montant' => '250',
        'type_paiement' => 'acompte',
        'mode_paiement' => 'mobile_money',
        'reference_transaction' => 'REF-TAXI-104',
        'statut_paiement' => 'en_attente',
        'date_paiement' => '2026-12-01 13:00:00',
        'date_validation' => null,
        'commande_type_service' => 'taxi',
        'commande_montant_estime' => '500',
        'commande_montant_final' => null,
        'commande_statut' => 'en_attente_validation',
        'client_nom' => 'Test',
        'client_prenom' => 'Client',
    ],
    105 => [
        'id_paiement' => 105,
        'id_commande' => 5005,
        'id_administrateur_validation' => null,
        'montant' => '900',
        'type_paiement' => 'total',
        'mode_paiement' => 'mobile_money',
        'reference_transaction' => 'REF-COLIS-105',
        'statut_paiement' => 'en_attente',
        'date_paiement' => '2026-12-01 14:00:00',
        'date_validation' => null,
        'commande_type_service' => 'colis',
        'commande_montant_estime' => '900',
        'commande_montant_final' => null,
        'commande_statut' => 'en_attente_validation',
        'client_nom' => 'Test',
        'client_prenom' => 'Client',
    ],
];

$fakeRepository = new class($pdo, $initialPayments) extends PaymentRepository {
    private array $payments;
    private array $decisions = [];

    public function __construct(PDO $pdo, array $payments)
    {
        parent::__construct($pdo);
        $this->payments = $payments;
    }

    public function findAll(array $filters): array
    {
        $payments = array_values($this->payments);

        return array_values(array_filter($payments, function (array $payment) use ($filters): bool {
            if (
                $filters['reference_transaction'] !== null
                && stripos(
                    $payment['reference_transaction'] ?? '',
                    $filters['reference_transaction']
                ) === false
            ) {
                return false;
            }
            if (
                $filters['id_commande'] !== null
                && (int) $payment['id_commande'] !== $filters['id_commande']
            ) {
                return false;
            }
            if (
                $filters['statut_paiement'] !== null
                && $payment['statut_paiement'] !== $filters['statut_paiement']
            ) {
                return false;
            }
            if (
                $filters['type_paiement'] !== null
                && $payment['type_paiement'] !== $filters['type_paiement']
            ) {
                return false;
            }

            return true;
        }));
    }

    public function findById(int $paymentId): ?array
    {
        return $this->payments[$paymentId] ?? null;
    }

    public function decideIfPending(
        int $paymentId,
        int $administratorId,
        string $decision
    ): bool {
        if (!isset($this->payments[$paymentId])) {
            return false;
        }
        if ($this->payments[$paymentId]['statut_paiement'] !== 'en_attente') {
            return false;
        }

        $this->payments[$paymentId]['statut_paiement'] = $decision;
        $this->payments[$paymentId]['id_administrateur_validation'] = $administratorId;
        $this->payments[$paymentId]['date_validation'] = '2026-12-23 12:00:00';
        $this->decisions[] = [$paymentId, $administratorId, $decision];

        return true;
    }

    public function getDecisions(): array
    {
        return $this->decisions;
    }
};

$service = new PaymentService($fakeRepository, new PaymentValidator());

$allPayments = $service->findAll();
assertPaymentTest(count($allPayments) === 5, 'La consultation doit retourner tous les paiements simulés.');
assertPaymentTest(
    count($service->findAll(['reference_transaction' => 'taxi-101'])) === 1,
    'La recherche partielle par référence doit fonctionner.'
);
assertPaymentTest(
    count($service->findAll(['id_commande' => '5002'])) === 1,
    'Le filtre par identifiant de commande doit fonctionner.'
);
assertPaymentTest(
    count($service->findAll(['statut_paiement' => 'en_attente'])) === 3,
    'Le filtre par statut doit fonctionner.'
);
assertPaymentTest(
    count($service->findAll(['type_paiement' => 'total'])) === 2,
    'Le filtre par type de paiement doit fonctionner.'
);

$details = $service->getDetails(101);
assertPaymentTest(
    $details['commande_type_service'] === 'taxi'
        && $details['commande_montant_estime'] === '1000',
    'Le détail doit contenir les informations associées à la commande.'
);

$notFound = false;
try {
    $service->getDetails(9999);
} catch (PaymentNotFoundException $exception) {
    $notFound = true;
}
assertPaymentTest($notFound, 'Un paiement inexistant doit être signalé.');

foreach ([
    ['statut_paiement' => 'annule'],
    ['type_paiement' => 'partiel'],
    ['id_commande' => '0'],
    ['reference_transaction' => []],
] as $invalidFilters) {
    $invalidFilterRejected = false;
    try {
        $service->findAll($invalidFilters);
    } catch (PaymentValidationException $exception) {
        $invalidFilterRejected = $exception->getErrors() !== [];
    }
    assertPaymentTest($invalidFilterRejected, 'Un filtre invalide doit être refusé.');
}

$service->validatePayment(101, 80);
$validatedPayment = $service->getDetails(101);
assertPaymentTest(
    $validatedPayment['statut_paiement'] === 'valide'
        && (int) $validatedPayment['id_administrateur_validation'] === 80
        && $validatedPayment['date_validation'] !== null,
    'La validation doit conserver le statut, l’administrateur et la date de décision.'
);

$service->rejectPayment(104, 81);
$rejectedPayment = $service->getDetails(104);
assertPaymentTest(
    $rejectedPayment['statut_paiement'] === 'rejete'
        && (int) $rejectedPayment['id_administrateur_validation'] === 81
        && $rejectedPayment['date_validation'] !== null,
    'Le rejet doit conserver le statut, l’administrateur et la date de décision.'
);

foreach ([102, 103] as $processedId) {
    $alreadyProcessed = false;
    try {
        $service->validatePayment($processedId, 82);
    } catch (PaymentAlreadyProcessedException $exception) {
        $alreadyProcessed = true;
    }
    assertPaymentTest(
        $alreadyProcessed,
        'Un paiement déjà validé ou rejeté ne doit pas être retraité.'
    );
}

$service->validatePayment(105, 83);
$doubleDecisionRejected = false;
try {
    $service->rejectPayment(105, 84);
} catch (PaymentAlreadyProcessedException $exception) {
    $doubleDecisionRejected = $exception->getCurrentStatus() === 'valide';
}
assertPaymentTest(
    $doubleDecisionRejected,
    'Le second traitement concurrent simulé doit échouer sans remplacer la première décision.'
);
assertPaymentTest(
    count($fakeRepository->getDecisions()) === 3,
    'Un paiement ne doit produire qu’une seule décision acceptée.'
);

$readOnlyRepository = new PaymentRepository($pdo);
assertPaymentTest(
    is_array($readOnlyRepository->findAll([
        'reference_transaction' => 'no-match-test-reference',
        'id_commande' => null,
        'statut_paiement' => 'en_attente',
        'type_paiement' => null,
    ])),
    'La requête préparée de liste doit fonctionner en lecture seule sur MySQL.'
);
$readOnlyDetail = $readOnlyRepository->findById(1);
assertPaymentTest(
    $readOnlyDetail === null || (int) $readOnlyDetail['id_paiement'] === 1,
    'La requête préparée de détail doit fonctionner en lecture seule sur MySQL.'
);

echo 'Tests PaymentService réussis (dépôt simulé, aucune écriture MySQL).' . PHP_EOL;
