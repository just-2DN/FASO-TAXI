<?php
declare(strict_types=1);

class PaymentRepository
{
    private const STATUSES = ['en_attente', 'valide', 'rejete'];
    private const PAYMENT_TYPES = ['acompte', 'solde', 'total'];
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function findAll(array $filters): array
    {
        $conditions = [];
        $parameters = [];

        if (($filters['reference_transaction'] ?? null) !== null) {
            $conditions[] = 'p.reference_transaction LIKE :reference_transaction';
            $parameters['reference_transaction'] = '%' . $filters['reference_transaction'] . '%';
        }
        if (($filters['id_commande'] ?? null) !== null) {
            $conditions[] = 'p.id_commande = :id_commande';
            $parameters['id_commande'] = $filters['id_commande'];
        }
        if (($filters['statut_paiement'] ?? null) !== null) {
            if (!in_array($filters['statut_paiement'], self::STATUSES, true)) {
                throw new InvalidArgumentException('Statut de paiement invalide.');
            }
            $conditions[] = 'p.statut_paiement = :statut_paiement';
            $parameters['statut_paiement'] = $filters['statut_paiement'];
        }
        if (($filters['type_paiement'] ?? null) !== null) {
            if (!in_array($filters['type_paiement'], self::PAYMENT_TYPES, true)) {
                throw new InvalidArgumentException('Type de paiement invalide.');
            }
            $conditions[] = 'p.type_paiement = :type_paiement';
            $parameters['type_paiement'] = $filters['type_paiement'];
        }

        $sql = $this->selectWithOrder()
            . ($conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions))
            . ' ORDER BY p.date_paiement DESC, p.id_paiement DESC';
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);
        return $statement->fetchAll();
    }

    public function findById(int $paymentId): ?array
    {
        $statement = $this->pdo->prepare($this->selectWithOrder() . ' WHERE p.id_paiement = :id_paiement');
        $statement->execute(['id_paiement' => $paymentId]);
        $payment = $statement->fetch();
        return $payment === false ? null : $payment;
    }

    public function decideIfPending(int $paymentId, int $administratorId, string $decision): bool
    {
        if (!in_array($decision, ['valide', 'rejete'], true)) {
            throw new InvalidArgumentException('Décision de paiement invalide.');
        }

        if ($this->pdo->inTransaction()) {
            throw new LogicException('La décision de paiement doit contrôler sa propre transaction.');
        }

        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare(
                'UPDATE paiements SET statut_paiement = :decision, '
                . 'id_administrateur_validation = :id_administrateur_validation, date_validation = CURRENT_TIMESTAMP '
                . 'WHERE id_paiement = :id_paiement AND statut_paiement = :statut_en_attente'
            );
            $statement->execute([
                'decision' => $decision,
                'id_administrateur_validation' => $administratorId,
                'id_paiement' => $paymentId,
                'statut_en_attente' => 'en_attente',
            ]);

            $changed = $statement->rowCount() === 1;
            if ($changed && $decision === 'valide') {
                $order = $this->pdo->prepare(
                    'UPDATE commandes c INNER JOIN paiements p ON p.id_commande = c.id_commande '
                    . "SET c.statut = 'en_attente_validation' "
                    . "WHERE p.id_paiement = :id_paiement AND c.statut = 'en_attente_paiement'"
                );
                $order->execute(['id_paiement' => $paymentId]);
            }

            $this->pdo->commit();
            return $changed;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    private function selectWithOrder(): string
    {
        return 'SELECT p.id_paiement, p.id_commande, p.id_administrateur_validation, p.montant, '
            . 'p.type_paiement, p.mode_paiement, p.reference_transaction, p.statut_paiement, '
            . 'p.date_paiement, p.date_validation, '
            . 'c.type_service AS commande_type_service, '
            . 'c.montant_estime AS commande_montant_estime, c.montant_final AS commande_montant_final, '
            . 'c.statut AS commande_statut, c.date_creation AS commande_date_creation, '
            . 'c.date_reservation AS commande_date_reservation, '
            . 'client.nom AS client_nom, client.prenom AS client_prenom, '
            . 'admin.nom AS administrateur_nom, admin.prenom AS administrateur_prenom '
            . 'FROM paiements p '
            . 'INNER JOIN commandes c ON c.id_commande = p.id_commande '
            . 'INNER JOIN utilisateurs client ON client.id_utilisateur = c.id_client '
            . 'LEFT JOIN utilisateurs admin ON admin.id_utilisateur = p.id_administrateur_validation';
    }
}
