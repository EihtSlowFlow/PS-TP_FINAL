<?php

namespace App\Models;

use CodeIgniter\I18n\Time;
use CodeIgniter\Model;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Persistence for tenant-reported payments and their lifecycle (HU-16, HU-17).
 */
class PaymentModel extends Model
{
    public const STATUS_PENDING_VALIDATION = 'pending_validation';
    public const STATUS_APPROVED           = 'approved';
    public const STATUS_REJECTED           = 'rejected';

    /**
     * Spanish labels for each payment status.
     *
     * @var array<string, string>
     */
    public const STATUS_LABELS = [
        self::STATUS_PENDING_VALIDATION => 'Pendiente de validación',
        self::STATUS_APPROVED           => 'Aprobado',
        self::STATUS_REJECTED           => 'Rechazado',
    ];

    public const METHOD_BANK_TRANSFER   = 'bank_transfer';
    public const METHOD_DEPOSIT         = 'deposit';
    public const METHOD_DIGITAL_GATEWAY = 'digital_gateway';

    /**
     * Allowed payment methods and their Spanish labels.
     *
     * @var array<string, string>
     */
    public const METHODS = [
        self::METHOD_BANK_TRANSFER   => 'Transferencia bancaria',
        self::METHOD_DEPOSIT         => 'Depósito bancario',
        self::METHOD_DIGITAL_GATEWAY => 'Pasarela digital',
    ];

    /** Error codes returned by {@see registerTenantPayment()}. */
    public const ERROR_FORBIDDEN_OR_NOT_FOUND = 'forbidden_or_not_found';
    public const ERROR_INVALID_STATUS         = 'invalid_status';
    public const ERROR_CONTRACT_CLOSED        = 'contract_closed';
    public const ERROR_PERSISTENCE            = 'persistence';

    protected $table            = 'payments';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'installment_id',
        'amount',
        'paid_on',
        'method',
        'reference_number',
        'status',
        'rejection_reason',
        'resolved_by',
        'resolved_at',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    /**
     * Returns the Spanish label of a payment status.
     */
    public static function labelForStatus(string $status): string
    {
        return self::STATUS_LABELS[$status] ?? $status;
    }

    /**
     * Returns the Spanish label of a payment method.
     */
    public static function labelForMethod(string $method): string
    {
        return self::METHODS[$method] ?? $method;
    }

    /**
     * The latest approved or pending-validation payment for each installment in an account statement.
     *
     * @param list<int> $installmentIds
     *
     * @return array<int, array<string, mixed>> Keyed by installment id.
     */
    public function findTenantAccountDetails(array $installmentIds): array
    {
        if ($installmentIds === []) {
            return [];
        }

        $rows = $this->builder()
            ->select(
                'payments.id, payments.installment_id, payments.amount, payments.paid_on, payments.method, '
                . 'payments.status, payment_receipts.id AS receipt_id'
            )
            ->join('installments', 'installments.id = payments.installment_id')
            ->join('payment_receipts', 'payment_receipts.payment_id = payments.id', 'left')
            ->whereIn('payments.installment_id', $installmentIds)
            ->groupStart()
                ->groupStart()
                    ->where('installments.status', InstallmentModel::STATUS_PAID)
                    ->where('payments.status', self::STATUS_APPROVED)
                ->groupEnd()
                ->orGroupStart()
                    ->where('installments.status', InstallmentModel::STATUS_UNDER_REVIEW)
                    ->where('payments.status', self::STATUS_PENDING_VALIDATION)
                ->groupEnd()
            ->groupEnd()
            ->orderBy('payments.id', 'DESC')
            ->get()
            ->getResultArray();

        $details = [];

        foreach ($rows as $row) {
            $installmentId = (int) $row['installment_id'];

            if (! isset($details[$installmentId])) {
                $details[$installmentId] = $row;
            }
        }

        return $details;
    }

    /**
     * Lists payments waiting for an admin/employee review, oldest first; optionally limits the result.
     *
     * @param int|null $limit Maximum rows to return; null leaves the queue unbounded
     * @return list<array<string, mixed>>
     */
    public function findPendingValidationQueue(?int $limit = null): array
    {
        $builder = $this->builder()
            ->select(
                'payments.id AS payment_id, payments.amount, payments.paid_on, payments.method, payments.reference_number, '
                . 'payments.created_at AS submitted_at, payments.status, '
                . 'installments.id AS installment_id, installments.number AS installment_number, installments.period, '
                . 'installments.base_amount, installments.late_fee, installments.due_date, installments.status AS installment_status, '
                . 'contracts.id AS contract_id, '
                . 'tenant.first_name AS tenant_first_name, tenant.last_name AS tenant_last_name, '
                . 'property.address AS property_address, property.city AS property_city, '
                . 'receipt.id AS receipt_id, receipt.original_name AS receipt_original_name, receipt.mime_type AS receipt_mime_type, receipt.size_bytes AS receipt_size_bytes'
            )
            ->join('installments', 'installments.id = payments.installment_id')
            ->join('contracts', 'contracts.id = installments.contract_id')
            ->join('users AS tenant', 'tenant.id = contracts.tenant_id')
            ->join('properties AS property', 'property.id = contracts.property_id')
            ->join('payment_receipts AS receipt', 'receipt.payment_id = payments.id', 'left')
            ->where('payments.status', self::STATUS_PENDING_VALIDATION)
            ->orderBy('payments.created_at', 'ASC')
            ->orderBy('payments.id', 'ASC');

        if ($limit !== null) {
            $builder->limit(max(1, min(50, $limit)));
        }

        $rows = $builder->get()
            ->getResultArray();

        return array_values($rows);
    }

    /**
     * Approved collections grouped into the current month and the previous five calendar months (HU-25).
     *
     * @return array{months: list<array{period: string, label: string, amount: string, count: int, is_current: bool}>, total: string}
     */
    public function approvedCollectionsByMonth(?string $today = null): array
    {
        $today = $today ?? Time::now()->format('Y-m-d');
        $currentMonth = substr($today, 0, 7);
        $currentStart = $currentMonth . '-01';
        $firstMonth = (new \DateTimeImmutable($currentStart))->modify('-5 months');
        $endExclusive = (new \DateTimeImmutable($currentStart))->modify('+1 month')->format('Y-m-d');

        $months = [];
        for ($offset = 0; $offset < 6; $offset++) {
            $period = $firstMonth->modify('+' . $offset . ' months')->format('Y-m');
            $monthNumber = (int) substr($period, 5, 2);
            $months[$period] = [
                'period' => $period,
                'label' => substr(InstallmentModel::MONTH_NAMES[$monthNumber], 0, 3),
                'amount' => '0.00',
                'count' => 0,
                'is_current' => $period === $currentMonth,
            ];
        }

        $rows = $this->builder()
            ->select('amount, paid_on')
            ->where('status', self::STATUS_APPROVED)
            ->where('paid_on >=', $firstMonth->format('Y-m-d'))
            ->where('paid_on <', $endExclusive)
            ->orderBy('paid_on', 'ASC')
            ->get()
            ->getResultArray();

        foreach ($rows as $row) {
            $period = substr((string) $row['paid_on'], 0, 7);
            if (! isset($months[$period])) {
                continue;
            }

            $months[$period]['amount'] = InstallmentModel::sumAmounts([
                $months[$period]['amount'],
                (string) $row['amount'],
            ]);
            $months[$period]['count']++;
        }

        $monthRows = array_values($months);

        return [
            'months' => $monthRows,
            'total' => InstallmentModel::sumAmounts(array_column($monthRows, 'amount')),
        ];
    }

    /**
     * Approved payments for the HU-27 collections report, filtered by paid month and payment method.
     *
     * @return array{
     *     items: list<array<string, mixed>>,
     *     payment_count: int,
     *     total: string,
     *     period_totals: list<array{period: string, label: string, amount: string}>
     * }
     */
    public function findApprovedCollectionsForReport(?string $from, ?string $to, ?string $method): array
    {
        foreach ([$from, $to] as $period) {
            if ($period !== null && preg_match('/^(?:19|20|21)[0-9]{2}-(0[1-9]|1[0-2])$/D', $period) !== 1) {
                throw new InvalidArgumentException('Report months must use YYYY-MM format.');
            }
        }

        if ($from !== null && $to !== null && $from > $to) {
            throw new InvalidArgumentException('The report start month cannot be after its end month.');
        }

        if ($method !== null && ! array_key_exists($method, self::METHODS)) {
            throw new InvalidArgumentException('The report payment method is not supported.');
        }

        $builder = $this->builder()
            ->select(
                'payments.id AS payment_id, payments.amount, payments.paid_on, payments.method, payments.reference_number, '
                . 'installments.period, '
                . 'tenant.first_name AS tenant_first_name, tenant.last_name AS tenant_last_name, '
                . 'property.address AS property_address, property.city AS property_city'
            )
            ->join('installments', 'installments.id = payments.installment_id')
            ->join('contracts', 'contracts.id = installments.contract_id')
            ->join('users AS tenant', 'tenant.id = contracts.tenant_id')
            ->join('properties AS property', 'property.id = contracts.property_id')
            ->where('payments.status', self::STATUS_APPROVED)
            ->orderBy('payments.paid_on', 'DESC')
            ->orderBy('payments.id', 'DESC');

        if ($from !== null) {
            $builder->where('payments.paid_on >=', $from . '-01');
        }

        if ($to !== null) {
            $endExclusive = (new \DateTimeImmutable($to . '-01'))->modify('+1 month')->format('Y-m-d');
            $builder->where('payments.paid_on <', $endExclusive);
        }

        if ($method !== null) {
            $builder->where('payments.method', $method);
        }

        $items = array_values($builder->get()->getResultArray());
        $periodAmounts = [];
        $amounts = [];

        foreach ($items as $item) {
            $period = substr((string) $item['paid_on'], 0, 7);
            $periodAmounts[$period] ??= [];
            $periodAmounts[$period][] = (string) $item['amount'];
            $amounts[] = (string) $item['amount'];
        }

        ksort($periodAmounts);
        $periodTotals = [];

        foreach ($periodAmounts as $period => $periodAmountList) {
            $periodTotals[] = [
                'period' => $period,
                'label' => InstallmentModel::labelForPeriod($period . '-01'),
                'amount' => InstallmentModel::sumAmounts($periodAmountList),
            ];
        }

        return [
            'items' => $items,
            'payment_count' => count($items),
            'total' => InstallmentModel::sumAmounts($amounts),
            'period_totals' => $periodTotals,
        ];
    }

    /**
     * Counts the payments waiting for review: the number shown next to "Pagos" in the administration menu (HU-17).
     * Same rows as findPendingValidationQueue(), so the badge always matches the queue.
     */
    public function countPendingValidation(): int
    {
        return (int) $this->builder()
            ->join('installments', 'installments.id = payments.installment_id')
            ->join('contracts', 'contracts.id = installments.contract_id')
            ->join('users AS tenant', 'tenant.id = contracts.tenant_id')
            ->join('properties AS property', 'property.id = contracts.property_id')
            ->where('payments.status', self::STATUS_PENDING_VALIDATION)
            ->countAllResults();
    }

    /**
     * Sums approved payments whose paid-on date belongs to the current calendar month (HU-25).
     *
     * @return array{count: int, amount: string}
     */
    public function approvedCollectedInMonth(?string $today = null): array
    {
        $today = $today ?? Time::now()->format('Y-m-d');
        $monthStart = substr($today, 0, 7) . '-01';
        $nextMonth = (new \DateTimeImmutable($monthStart))->modify('+1 month')->format('Y-m-d');

        $row = $this->builder()
            ->select('COUNT(*) AS payment_count, SUM(amount) AS collected_total', false)
            ->where('status', self::STATUS_APPROVED)
            ->where('paid_on >=', $monthStart)
            ->where('paid_on <', $nextMonth)
            ->get()
            ->getRowArray() ?? [];

        return [
            'count' => (int) ($row['payment_count'] ?? 0),
            'amount' => InstallmentModel::sumAmounts([$row['collected_total'] ?? '0']),
        ];
    }

    /**
     * Returns the full data needed to review one pending payment.
     *
     * @return array<string, mixed>|null
     */
    public function findForReview(int $paymentId): ?array
    {
        $row = $this->builder()
            ->select(
                'payments.*, '
                . 'installments.id AS installment_id, installments.number AS installment_number, installments.period, '
                . 'installments.base_amount, installments.late_fee, installments.due_date, installments.status AS installment_status, '
                . 'contracts.id AS contract_id, contracts.owner_id, contracts.status AS contract_status, '
                . 'tenant.id AS tenant_id, tenant.first_name AS tenant_first_name, tenant.last_name AS tenant_last_name, '
                . 'property.address AS property_address, property.city AS property_city, '
                . 'receipt.id AS receipt_id, receipt.original_name AS receipt_original_name, receipt.mime_type AS receipt_mime_type, receipt.size_bytes AS receipt_size_bytes'
            )
            ->join('installments', 'installments.id = payments.installment_id')
            ->join('contracts', 'contracts.id = installments.contract_id')
            ->join('users AS tenant', 'tenant.id = contracts.tenant_id')
            ->join('properties AS property', 'property.id = contracts.property_id')
            ->join('payment_receipts AS receipt', 'receipt.payment_id = payments.id', 'left')
            ->where('payments.id', $paymentId)
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    /**
     * Lists a tenant's payment history, newest first, including receipt metadata when present.
     *
     * @return list<array<string, mixed>>
     */
    public function findTenantHistory(int $tenantId, ?string $status = null): array
    {
        $builder = $this->builder()
            ->select(
                'payments.id AS payment_id, payments.amount, payments.paid_on, payments.method, payments.reference_number, payments.status, '
                . 'payments.rejection_reason, payments.created_at, payments.resolved_at, '
                . 'installments.id AS installment_id, installments.number AS installment_number, installments.period, '
                . 'installments.base_amount, installments.late_fee, '
                . 'payment_receipts.id AS receipt_id, payment_receipts.original_name AS receipt_original_name'
            )
            ->join('installments', 'installments.id = payments.installment_id')
            ->join('contracts', 'contracts.id = installments.contract_id')
            ->join('payment_receipts', 'payment_receipts.payment_id = payments.id', 'left')
            ->where('contracts.tenant_id', $tenantId)
            ->orderBy('payments.created_at', 'DESC')
            ->orderBy('payments.id', 'DESC');

        if ($status !== null && $status !== '') {
            $builder->where('payments.status', $status);
        }

        return $builder->get()->getResultArray();
    }

    /**
     * Lists the complete payment history for admin/employee filtering by status and period.
     *
     * @param string|null $status
     * @param string|null $period
     *
     * @return list<array<string, mixed>>
     */
    public function findAdminHistory(?string $status = null, ?string $period = null): array
    {
        $builder = $this->builder()
            ->select(
                'payments.id AS payment_id, payments.amount, payments.paid_on, payments.method, payments.reference_number, payments.status, '
                . 'payments.rejection_reason, payments.created_at, payments.resolved_at, '
                . 'installments.id AS installment_id, installments.number AS installment_number, installments.period, '
                . 'installments.base_amount, installments.late_fee, '
                . 'contracts.id AS contract_id, contracts.status AS contract_status, '
                . 'tenant.id AS tenant_id, tenant.first_name AS tenant_first_name, tenant.last_name AS tenant_last_name, '
                . 'property.address AS property_address, property.city AS property_city, '
                . 'payment_receipts.id AS receipt_id, payment_receipts.original_name AS receipt_original_name'
            )
            ->join('installments', 'installments.id = payments.installment_id')
            ->join('contracts', 'contracts.id = installments.contract_id')
            ->join('users AS tenant', 'tenant.id = contracts.tenant_id')
            ->join('properties AS property', 'property.id = contracts.property_id')
            ->join('payment_receipts', 'payment_receipts.payment_id = payments.id', 'left')
            ->orderBy('payments.created_at', 'DESC')
            ->orderBy('payments.id', 'DESC');

        if ($status !== null && $status !== '') {
            $builder->where('payments.status', $status);
        }

        if ($period !== null && $period !== '') {
            if (preg_match('/^\d{4}-\d{2}$/', $period) === 1) {
                $builder->where('SUBSTR(installments.period, 1, 7) =', $period);
            } else {
                $builder->where('installments.period', $period);
            }
        }

        return $builder->get()->getResultArray();
    }

    /**
     * Returns unique payment periods ordered newest first.
     *
     * @return list<string>
     */
    public function periodsWithPayments(): array
    {
        $rows = $this->builder()
            ->select('DISTINCT SUBSTR(installments.period, 1, 7) AS period')
            ->join('installments', 'installments.id = payments.installment_id')
            ->orderBy('period', 'DESC')
            ->get()
            ->getResultArray();

        return array_values(array_map(static fn (array $row): string => (string) ($row['period'] ?? ''), $rows));
    }

    /**
     * Resolves a pending payment; approves it or rejects it with a required reason.
     *
     * @return array{ok: bool, error?: string, payment_status?: string, installment_status?: string}
     */
    public function resolvePendingPayment(int $paymentId, int $resolverId, bool $approve, ?string $rejectionReason = null): array
    {
        $db  = $this->db;
        $now = date('Y-m-d H:i:s');

        // The row is locked inside the transaction: under autocommit `FOR UPDATE` is released as soon as the SELECT
        // ends, so two operators could both read the payment as pending and resolve it twice.
        $db->transBegin();

        try {
            $row = $db->query(
                'SELECT p.*, i.id AS installment_id, i.status AS installment_status, i.due_date, i.base_amount, i.late_fee '
                . 'FROM payments p '
                . 'INNER JOIN installments i ON i.id = p.installment_id '
                . 'WHERE p.id = ? '
                . 'FOR UPDATE',
                [$paymentId]
            )->getRowArray();

            if ($row === null) {
                $db->transRollback();

                return ['ok' => false, 'error' => 'not_found'];
            }

            if ((string) $row['status'] !== self::STATUS_PENDING_VALIDATION) {
                $db->transRollback();

                return ['ok' => false, 'error' => 'invalid_status'];
            }

            if ($approve) {
                $update = [
                    'status'           => self::STATUS_APPROVED,
                    'rejection_reason' => null,
                    'resolved_by'      => $resolverId,
                    'resolved_at'      => $now,
                    'updated_at'       => $now,
                ];
                $installmentStatus = InstallmentModel::STATUS_PAID;
            } else {
                $reason = trim((string) ($rejectionReason ?? ''));

                if ($reason === '') {
                    $db->transRollback();

                    return ['ok' => false, 'error' => 'missing_reason'];
                }

                $update = [
                    'status'           => self::STATUS_REJECTED,
                    'rejection_reason' => $reason,
                    'resolved_by'      => $resolverId,
                    'resolved_at'      => $now,
                    'updated_at'       => $now,
                ];
                $installmentStatus = (string) $row['due_date'] < InstallmentModel::today()
                    ? InstallmentModel::STATUS_OVERDUE
                    : InstallmentModel::STATUS_PENDING;
            }

            $updatedPayment = $db->table('payments')
                ->where('id', $paymentId)
                ->update($update);

            if ($updatedPayment === false) {
                throw new RuntimeException('Could not resolve payment record.');
            }

            $updatedInstallment = $db->table('installments')
                ->where('id', (int) $row['installment_id'])
                ->update([
                    'status'     => $installmentStatus,
                    'updated_at' => $now,
                ]);

            if ($updatedInstallment === false) {
                throw new RuntimeException('Could not update installment state after payment resolution.');
            }

            // HU-22: notify the tenant inside the same transaction so a rolled-back resolution leaves no notification.
            // The message data is read without FOR UPDATE: only the payment and installment rows need the lock.
            $context         = $this->notificationContextForInstallment($db, (int) $row['installment_id']);
            $periodLabel     = InstallmentModel::labelForPeriod($context['period']);
            $propertyAddress = $context['property_address'];
            $tenantId        = $context['tenant_id'];

            if ($approve) {
                service('notifications')->notifyPaymentApproved($tenantId, $paymentId, $periodLabel, $propertyAddress, $db);
            } else {
                service('notifications')->notifyPaymentRejected($tenantId, $paymentId, $periodLabel, $propertyAddress, $reason, $db);
            }

            if ($db->transStatus() === false) {
                throw new RuntimeException('Could not record payment resolution notification.');
            }

            $db->transCommit();

            return [
                'ok' => true,
                'payment_status' => $approve ? self::STATUS_APPROVED : self::STATUS_REJECTED,
                'installment_status' => $installmentStatus,
            ];
        } catch (Throwable $e) {
            $db->transRollback();
            $db->resetTransStatus();
            log_message('error', 'Failed to resolve payment {id}: {message}', ['id' => $paymentId, 'message' => $e->getMessage()]);

            return ['ok' => false, 'error' => 'persistence'];
        }
    }

    /**
     * Data needed to word a payment notification (HU-22): tenant, period and property of an installment.
     * Plain read (no locking read) on the caller's connection, so it runs inside the caller's transaction.
     *
     * @return array{tenant_id: int, tenant_name: string, period: string, property_address: string}
     */
    private function notificationContextForInstallment(\CodeIgniter\Database\BaseConnection $db, int $installmentId): array
    {
        $row = $db->table('installments')
            ->select('installments.period, contracts.tenant_id, tenant.first_name, tenant.last_name, property.address')
            ->join('contracts', 'contracts.id = installments.contract_id')
            ->join('users AS tenant', 'tenant.id = contracts.tenant_id')
            ->join('properties AS property', 'property.id = contracts.property_id')
            ->where('installments.id', $installmentId)
            ->get()
            ->getRowArray() ?? [];

        return [
            'tenant_id'        => (int) ($row['tenant_id'] ?? 0),
            'tenant_name'      => trim((string) ($row['first_name'] ?? '') . ' ' . (string) ($row['last_name'] ?? '')),
            'period'           => (string) ($row['period'] ?? ''),
            'property_address' => (string) ($row['address'] ?? ''),
        ];
    }

    public static function amountDifference(string|float $paidAmount, string|float $expectedTotal): string
    {
        $paidCents     = (int) round(((float) $paidAmount) * 100);
        $expectedCents = (int) round(((float) $expectedTotal) * 100);
        $diff          = $paidCents - $expectedCents;
        $sign          = $diff < 0 ? '-' : '';
        $abs           = abs($diff);

        return sprintf('%s%d.%02d', $sign, intdiv($abs, 100), $abs % 100);
    }

    /**
     * Registers a tenant payment and its receipt atomically inside a database transaction (HU-16 Scenarios 1 and 5).
     *
     * Locks the installment row first (`FOR UPDATE`) so concurrent submissions cannot register two active payments
     * for the same installment. Moves the uploaded file via `$moveFile` only after all DB checks pass, and removes
     * any moved file if the transaction fails.
     *
     * @param array{amount: string, paid_on: string, method: string, reference_number: string} $paymentData
     * @param array{original_name: string, stored_name: string, mime_type: string, size_bytes: int} $receiptData
     * @param callable(): bool $moveFile Callback that persists the uploaded file to disk and returns true on success
     *
     * @return array{
     *     ok: true,
     *     payment_id: int,
     *     receipt_id: int,
     *     expected_total: string,
     *     amount_difference: string
     * }|array{
     *     ok: false,
     *     error: string,
     *     contract_status?: string
     * }
     */
    public function registerTenantPayment(
        int $installmentId,
        int $tenantId,
        array $paymentData,
        array $receiptData,
        callable $moveFile
    ): array {
        $db        = $this->db;
        $storage   = service('receiptStorage');
        $fileMoved = false;

        $db->transBegin();

        try {
            $installmentsTable = $db->prefixTable('installments');
            $contractsTable    = $db->prefixTable('contracts');

            $row = $db->query(
                "SELECT i.id, i.status, i.base_amount, i.late_fee, c.tenant_id, c.status AS contract_status
                 FROM `{$installmentsTable}` i
                 INNER JOIN `{$contractsTable}` c ON c.id = i.contract_id
                 WHERE i.id = ?
                 FOR UPDATE",
                [$installmentId]
            )->getRowArray();

            if ($row === null || (int) $row['tenant_id'] !== $tenantId) {
                $db->transRollback();

                return ['ok' => false, 'error' => self::ERROR_FORBIDDEN_OR_NOT_FOUND];
            }

            if (! in_array((string) $row['status'], [InstallmentModel::STATUS_PENDING, InstallmentModel::STATUS_OVERDUE], true)) {
                $db->transRollback();

                return ['ok' => false, 'error' => self::ERROR_INVALID_STATUS];
            }

            // A finished or rescinded contract no longer takes payments (HU-16).
            if ((string) $row['contract_status'] !== ContractModel::STATUS_IN_FORCE) {
                $db->transRollback();

                return [
                    'ok'              => false,
                    'error'           => self::ERROR_CONTRACT_CLOSED,
                    'contract_status' => (string) $row['contract_status'],
                ];
            }

            $now = date('Y-m-d H:i:s');

            $insertedPayment = $db->table('payments')->insert([
                'installment_id'   => $installmentId,
                'amount'           => $paymentData['amount'],
                'paid_on'          => $paymentData['paid_on'],
                'method'           => $paymentData['method'],
                'reference_number' => $paymentData['reference_number'],
                'status'           => self::STATUS_PENDING_VALIDATION,
                'rejection_reason' => null,
                'resolved_by'      => null,
                'resolved_at'      => null,
                'created_at'       => $now,
                'updated_at'       => $now,
            ]);

            if ($insertedPayment === false) {
                throw new RuntimeException('Could not insert payment record.');
            }

            $paymentId = (int) $db->insertID();

            if (! $moveFile()) {
                throw new RuntimeException('Could not store receipt file on disk.');
            }

            $fileMoved = true;

            $insertedReceipt = $db->table('payment_receipts')->insert([
                'payment_id'    => $paymentId,
                'original_name' => $receiptData['original_name'],
                'stored_name'   => $receiptData['stored_name'],
                'mime_type'     => $receiptData['mime_type'],
                'size_bytes'    => $receiptData['size_bytes'],
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);

            if ($insertedReceipt === false) {
                throw new RuntimeException('Could not insert payment receipt record.');
            }

            $receiptId = (int) $db->insertID();

            $updatedInstallment = $db->table('installments')
                ->where('id', $installmentId)
                ->update([
                    'status'     => InstallmentModel::STATUS_UNDER_REVIEW,
                    'updated_at' => $now,
                ]);

            if ($updatedInstallment === false || $db->transStatus() === false) {
                throw new RuntimeException('Could not update installment status to under_review.');
            }

            // HU-22: notify active admins and employees atomically with the payment registration.
            // The message data is read without FOR UPDATE so the tenant and property rows are not locked.
            $context       = $this->notificationContextForInstallment($db, $installmentId);
            $notifications = service('notifications');
            $notifications->notifyPaymentSubmitted(
                $paymentId,
                $context['tenant_name'],
                InstallmentModel::labelForPeriod($context['period']),
                $context['property_address'],
                $db
            );
            // HU-23: once the tenant reports payment, any unread due-soon alert for this installment is dismissed.
            $notifications->markInstallmentDueSoonAsRead($tenantId, $installmentId, $db);

            if ($db->transStatus() === false) {
                throw new RuntimeException('Could not record payment submission notifications.');
            }

            $db->transCommit();

            $expectedTotal = InstallmentModel::sumAmounts([$row['base_amount'], $row['late_fee']]);

            return [
                'ok'                => true,
                'payment_id'        => $paymentId,
                'receipt_id'        => $receiptId,
                'expected_total'    => $expectedTotal,
                'amount_difference' => self::amountDifference($paymentData['amount'], $expectedTotal),
            ];
        } catch (Throwable $e) {
            $db->transRollback();
            // A failed query leaves the connection's transaction status "failed", which would make the
            // next transaction on this connection roll back too; the rollback above already discarded everything.
            $db->resetTransStatus();

            if ($fileMoved) {
                $storage->delete($receiptData['stored_name']);
            }

            log_message('error', 'Failed to register payment for installment {id}: {message}', [
                'id'      => $installmentId,
                'message' => $e->getMessage(),
            ]);

            return ['ok' => false, 'error' => self::ERROR_PERSISTENCE];
        }
    }
}
