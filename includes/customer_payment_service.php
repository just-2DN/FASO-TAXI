<?php
declare(strict_types=1);

final class CustomerPaymentException extends RuntimeException
{
}

final class CustomerPaymentService
{
    private const MODES = ['mobile_money', 'especes', 'virement'];

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function submit(
        int $clientId,
        int $orderId,
        string $mode,
        string $reference
    ): int {
        if ($clientId < 1 || $orderId < 1) {
            throw new CustomerPaymentException('Commande invalide.');
        }
        if (!in_array($mode, self::MODES, true)) {
            throw new CustomerPaymentException('Mode de paiement invalide.');
        }
        $reference = trim($reference);
        if (strlen($reference) > 100) {
            throw new CustomerPaymentException('La référence ne peut pas dépasser 100 caractères.');
        }

        $this->pdo->beginTransaction();
        try {
            $orderQuery = $this->pdo->prepare(
                'SELECT id_commande, type_service, statut, montant_estime, montant_final '
                . 'FROM commandes WHERE id_commande = :order_id AND id_client = :client_id FOR UPDATE'
            );
            $orderQuery->execute(['order_id' => $orderId, 'client_id' => $clientId]);
            $order = $orderQuery->fetch();
            if ($order === false) {
                throw new CustomerPaymentException('Commande introuvable.');
            }
            if (!in_array($order['statut'], ['en_attente_paiement', 'en_attente_validation', 'acceptee', 'en_cours', 'terminee'], true)) {
                throw new CustomerPaymentException('La commande doit être dans un état autorisant la déclaration du paiement.');
            }

            $total = (int) round((float) ($order['montant_final'] ?? $order['montant_estime']));
            if ($total < 1) {
                throw new CustomerPaymentException('Le montant de la commande est invalide.');
            }

            $paymentQuery = $this->pdo->prepare(
                "SELECT COALESCE(SUM(CASE WHEN statut_paiement = 'valide' THEN montant ELSE 0 END), 0) AS montant_valide, "
                . "SUM(CASE WHEN statut_paiement = 'en_attente' THEN 1 ELSE 0 END) AS paiements_en_attente "
                . 'FROM paiements WHERE id_commande = :order_id'
            );
            $paymentQuery->execute(['order_id' => $orderId]);
            $paymentState = $paymentQuery->fetch();
            $paid = (int) round((float) $paymentState['montant_valide']);
            if ((int) $paymentState['paiements_en_attente'] > 0) {
                throw new CustomerPaymentException('Un paiement de cette commande attend déjà la validation.');
            }
            if ($paid >= $total) {
                throw new CustomerPaymentException('Cette commande est déjà intégralement payée.');
            }

            if ($order['type_service'] === 'colis') {
                $paymentType = 'total';
                $amount = $total - $paid;
            } elseif ($order['type_service'] === 'taxi') {
                if ($order['statut'] === 'terminee') {
                    $paymentType = $paid === 0 ? 'total' : 'solde';
                    $amount = $total - $paid;
                } elseif ($paid === 0) {
                    $paymentType = 'acompte';
                    $amount = intdiv($total + 1, 2);
                } else {
                    throw new CustomerPaymentException(
                        'Le solde taxi pourra être déclaré après la fin de la course.'
                    );
                }
            } else {
                throw new CustomerPaymentException('Type de service invalide pour cette commande.');
            }

            if ($amount < 1) {
                throw new CustomerPaymentException('Aucun montant restant à payer.');
            }

            $insert = $this->pdo->prepare(
                "INSERT INTO paiements (id_commande, montant, type_paiement, mode_paiement, reference_transaction) "
                . "VALUES (:order_id, :amount, :payment_type, :mode, :reference)"
            );
            $insert->execute([
                'order_id' => $orderId,
                'amount' => $amount,
                'payment_type' => $paymentType,
                'mode' => $mode,
                'reference' => $reference === '' ? null : $reference,
            ]);
            $paymentId = (int) $this->pdo->lastInsertId();
            $this->pdo->commit();

            return $paymentId;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function findPayableOrders(int $clientId): array
    {
        $statement = $this->pdo->prepare(
            "SELECT c.id_commande, c.type_service, c.statut, c.montant_estime, c.montant_final, "
            . 'COALESCE(p.montant_valide, 0) AS montant_valide, '
            . 'COALESCE(p.paiements_en_attente, 0) AS paiements_en_attente '
            . 'FROM commandes c LEFT JOIN ('
            . "SELECT id_commande, SUM(CASE WHEN statut_paiement = 'valide' THEN montant ELSE 0 END) AS montant_valide, "
            . "SUM(CASE WHEN statut_paiement = 'en_attente' THEN 1 ELSE 0 END) AS paiements_en_attente "
            . 'FROM paiements GROUP BY id_commande'
            . ') p ON p.id_commande = c.id_commande '
            . "WHERE c.id_client = :client_id AND c.statut IN ('en_attente_paiement', 'en_attente_validation', 'acceptee', 'en_cours', 'terminee') "
            . 'ORDER BY c.date_creation DESC'
        );
        $statement->execute(['client_id' => $clientId]);
        $orders = $statement->fetchAll();

        foreach ($orders as &$order) {
            $total = (int) round((float) ($order['montant_final'] ?? $order['montant_estime']));
            $paid = (int) round((float) $order['montant_valide']);
            $pending = (int) ($order['paiements_en_attente'] ?? 0) > 0;
            $order['montant_a_payer'] = 0;
            $order['type_paiement_suivant'] = null;
            if ($pending || $total < 1 || $paid >= $total) {
                continue;
            }
            if ($order['type_service'] === 'colis') {
                $order['type_paiement_suivant'] = 'total';
                $order['montant_a_payer'] = $total - $paid;
            } elseif ($order['type_service'] === 'taxi') {
                if ($order['statut'] === 'terminee') {
                    $order['type_paiement_suivant'] = $paid === 0 ? 'total' : 'solde';
                    $order['montant_a_payer'] = $total - $paid;
                } elseif ($paid === 0) {
                    $order['type_paiement_suivant'] = 'acompte';
                    $order['montant_a_payer'] = intdiv($total + 1, 2);
                }
            }
        }
        unset($order);

        return $orders;
    }
}
