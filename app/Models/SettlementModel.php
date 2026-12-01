<?php

namespace App\Models;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\I18n\Time;
use CodeIgniter\Model;
use DateTimeImmutable;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Settlements paid to the owners (HU-19): what the agency collected for a contract and period, minus the commission
 * agreed in the contract.
 *
 * There is one settlement per contract and period (analysis, section 9.4); the installments it covers are recorded in
 * `settlement_installments`, whose UNIQUE key on the installment guarantees each one is settled only once. Since a
 * contract has at most one installment per period, in practice each settlement covers exactly one installment.
 *
 * Amounts are handled in whole cents, never in floating point:
 * - gross      = sum of the approved payments of the installment (what was actually collected);
 * - commission = gross × percentage ÷ 100, rounded half up to the cent;
 * - net        = gross − commission, so the three always add up.
 *
 * The percentage is the one in the contract when the settlement is generated, and it is stored on the settlement, so
 * changing the contract later does not alter past settlements.
 *
 * A settlement is born "pending transfer". When the administrator records the bank transfer to the owner (HU-20) it
 * becomes "transferred", with the transfer date and the operation number, and it is never modified again.
 */
class SettlementModel extends Model
{
    public const STATUS_PENDING_TRANSFER = 'pending_transfer';
    public const STATUS_TRANSFERRED      = 'transferred';

    /**
     * Spanish labels for each settlement status.
     *
     * @var array<string, string>
     */
    public const STATUS_LABELS = [
        self::STATUS_PENDING_TRANSFER => 'Pendiente de transferencia',
        self::STATUS_TRANSFERRED      => 'Transferida',
    ];

    /** No installment was chosen. */
    public const ERROR_NOTHING_SELECTED = 'nothing_selected';

    /** One of the chosen installments does not exist. */
    public const ERROR_NOT_FOUND = 'not_found';

    /** One of the chosen installments is not paid or has no approved payment (HU-19 Scenario 2). */
    public const ERROR_NOT_COLLECTED = 'not_collected';

    /** One of the chosen installments was already settled (HU-19 Scenario 3). */
    public const ERROR_ALREADY_SETTLED = 'already_settled';

    /** The settlements could not be stored; nothing was persisted. */
    public const ERROR_PERSISTENCE = 'persistence';

    /** The transfer date or the operation number is missing or invalid (HU-20 Scenario 2). */
    public const ERROR_INVALID_TRANSFER = 'invalid_transfer';

    /** The settlement is already "transferred": it cannot be transferred again nor modified (HU-20 Scenario 3). */
    public const ERROR_ALREADY_TRANSFERRED = 'already_transferred';

    /** Longest operation number accepted: the size of the `operation_number` column. */
    public const OPERATION_NUMBER_MAX_LENGTH = 100;

    /** MySQL error number of a duplicate key: another operator settled the same installment at the same time. */
    private const MYSQL_DUPLICATE_KEY = 1062;

    protected $table            = 'settlements';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'owner_id',
        'contract_id',
        'period',
        'gross_amount',
        'commission_percentage',
        'commission_amount',
        'net_amount',
        'status',
        'transferred_at',
        'operation_number',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    /**
     * Returns the Spanish label of a settlement status.
     */
    public static function labelForStatus(string $status): string
    {
        return self::STATUS_LABELS[$status] ?? $status;
    }

    /**
     * Calculates the commission and the net amount of a gross amount (HU-19 business rules).
     *
     * The commission is gross × percentage ÷ 100 rounded half up to the cent, and the net is gross − commission, so
     * the net plus the commission is always exactly the gross. All the arithmetic is done in integers.
     *
     * @param int|string $gross      Collected amount, e.g. "500000.00"
     * @param int|string $percentage Commission percentage between 0 and 100 with up to two decimals, e.g. "8.50"
     *
     * @return array{gross: string, commission: string, net: string}
     */
    public static function calculate(int|string $gross, int|string $percentage): array
    {
        $grossCents = self::toCents($gross);
        // The percentage, like the amounts, has two decimals: 8.5 % is 850 hundredths of a percent.
        $basisPoints = self::toCents($percentage);

        if ($grossCents < 0 || $basisPoints < 0 || $basisPoints > 10000) {
            throw new RuntimeException('The gross amount must not be negative and the percentage must be between 0 and 100.');
        }

        // gross (cents) × percentage (hundredths) ÷ 10 000 = commission in cents; adding half the divisor rounds half up.
        $commissionCents = intdiv($grossCents * $basisPoints + 5000, 10000);

        return [
            'gross'      => self::fromCents($grossCents),
            'commission' => self::fromCents($commissionCents),
            'net'        => self::fromCents($grossCents - $commissionCents),
        ];
    }

    /**
     * Lists the installments ready to be settled: "paid", with at least one approved payment and not included in any
     * settlement yet (HU-19 Scenario 1). Each row carries the collected amount, the contract's current commission
     * percentage and the resulting commission and net, plus the owner, tenant and property data the screen shows.
     *
     * Deactivated owners and tenants are included on purpose: what was collected for them is still owed.
     *
     * @return list<array<string, mixed>>
     */
    public function findSettleableInstallments(): array
    {
        $db = $this->db;

        $rows = $db->query(
            'SELECT i.id AS installment_id, i.number, i.period, i.due_date, i.base_amount, i.late_fee, '
            . 'c.id AS contract_id, c.commission_percentage, c.owner_id, '
            . 'owner.first_name AS owner_first_name, owner.last_name AS owner_last_name, '
            . 'owner.document_number AS owner_document_number, owner.deleted_at AS owner_deleted_at, '
            . 'tenant.first_name AS tenant_first_name, tenant.last_name AS tenant_last_name, '
            . 'p.address AS property_address, p.city AS property_city, p.type AS property_type, p.rooms AS property_rooms, '
            . 'ap.collected_amount, ap.last_paid_on '
            . 'FROM ' . $db->prefixTable('installments') . ' i '
            . 'INNER JOIN ' . $db->prefixTable('contracts') . ' c ON c.id = i.contract_id '
            . 'INNER JOIN ' . $db->prefixTable('properties') . ' p ON p.id = c.property_id '
            . 'INNER JOIN ' . $db->prefixTable('users') . ' owner ON owner.id = c.owner_id '
            . 'INNER JOIN ' . $db->prefixTable('users') . ' tenant ON tenant.id = c.tenant_id '
            // What was collected for each installment: the sum of its approved payments.
            . 'INNER JOIN (SELECT installment_id, SUM(amount) AS collected_amount, MAX(paid_on) AS last_paid_on '
            . '    FROM ' . $db->prefixTable('payments') . ' WHERE status = ? GROUP BY installment_id) ap '
            . '    ON ap.installment_id = i.id '
            . 'LEFT JOIN ' . $db->prefixTable('settlement_installments') . ' si ON si.installment_id = i.id '
            . 'WHERE i.status = ? AND si.id IS NULL '
            . 'ORDER BY owner.last_name, owner.first_name, c.owner_id, i.period, c.id',
            [PaymentModel::STATUS_APPROVED, InstallmentModel::STATUS_PAID]
        )->getResultArray();

        foreach ($rows as &$row) {
            $amounts                  = self::calculate((string) $row['collected_amount'], (string) $row['commission_percentage']);
            $row['gross_amount']      = $amounts['gross'];
            $row['commission_amount'] = $amounts['commission'];
            $row['net_amount']        = $amounts['net'];
        }

        unset($row);

        return $rows;
    }

    /**
     * Generates the settlements of the chosen installments in ONE transaction (HU-19 Scenarios 1 to 3): either all of
     * them are created or none is.
     *
     * The installments and their contracts are locked first (in id order), and every check is made on the locked rows:
     * each installment must exist, be "paid", have an approved payment and not be settled yet. Then one settlement per
     * contract and period is created as "pending transfer", with the contract's current commission percentage, and its
     * installments are linked to it. If a simultaneous operation settled one of them first, the UNIQUE keys reject the
     * duplicate and nothing is stored.
     *
     * @param list<int> $installmentIds
     *
     * @return array{
     *     error: string|null,
     *     installment: array<string, mixed>|null,
     *     settlement_ids: list<int>,
     *     count: int,
     *     gross_total: string,
     *     commission_total: string,
     *     net_total: string
     * }
     */
    public function generate(array $installmentIds): array
    {
        $installmentIds = array_values(array_unique(array_map('intval', $installmentIds)));
        sort($installmentIds);

        if ($installmentIds === []) {
            return $this->generateResult(self::ERROR_NOTHING_SELECTED);
        }

        $db           = $this->db;
        $now          = date('Y-m-d H:i:s');
        $placeholders = implode(', ', array_fill(0, count($installmentIds), '?'));

        $db->transBegin();

        try {
            $installments = $db->query(
                'SELECT i.id, i.number, i.period, i.status, i.contract_id, c.owner_id, c.commission_percentage '
                . 'FROM ' . $db->prefixTable('installments') . ' i '
                . 'INNER JOIN ' . $db->prefixTable('contracts') . ' c ON c.id = i.contract_id '
                . 'WHERE i.id IN (' . $placeholders . ') '
                . 'ORDER BY i.id '
                . 'FOR UPDATE',
                $installmentIds
            )->getResultArray();

            if (count($installments) !== count($installmentIds)) {
                return $this->rollBackWith(self::ERROR_NOT_FOUND);
            }

            $collected = [];

            foreach ($db->query(
                'SELECT installment_id, SUM(amount) AS collected_amount '
                . 'FROM ' . $db->prefixTable('payments') . ' '
                . 'WHERE status = ? AND installment_id IN (' . $placeholders . ') '
                . 'GROUP BY installment_id',
                [PaymentModel::STATUS_APPROVED, ...$installmentIds]
            )->getResultArray() as $row) {
                $collected[(int) $row['installment_id']] = (string) $row['collected_amount'];
            }

            $settled = [];

            foreach ($db->query(
                'SELECT installment_id FROM ' . $db->prefixTable('settlement_installments') . ' '
                . 'WHERE installment_id IN (' . $placeholders . ')',
                $installmentIds
            )->getResultArray() as $row) {
                $settled[(int) $row['installment_id']] = true;
            }

            // Scenario 3 is checked before Scenario 2 so a settled installment is reported as such, whatever its state.
            foreach ($installments as $installment) {
                if (isset($settled[(int) $installment['id']])) {
                    return $this->rollBackWith(self::ERROR_ALREADY_SETTLED, $installment);
                }
            }

            foreach ($installments as $installment) {
                if ((string) $installment['status'] !== InstallmentModel::STATUS_PAID || ! isset($collected[(int) $installment['id']])) {
                    return $this->rollBackWith(self::ERROR_NOT_COLLECTED, $installment);
                }
            }

            // One settlement per contract and period (a contract has one installment per period, but the grouping
            // keeps the rule explicit).
            $groups = [];

            foreach ($installments as $installment) {
                $key = $installment['contract_id'] . '|' . $installment['period'];

                $groups[$key] ??= [
                    'owner_id'              => (int) $installment['owner_id'],
                    'contract_id'           => (int) $installment['contract_id'],
                    'period'                => (string) $installment['period'],
                    'commission_percentage' => (string) $installment['commission_percentage'],
                    'installment_ids'       => [],
                    'collected'             => [],
                ];
                $groups[$key]['installment_ids'][] = (int) $installment['id'];
                $groups[$key]['collected'][]       = $collected[(int) $installment['id']];
            }

            $settlementIds = [];
            $totals        = ['gross' => 0, 'commission' => 0, 'net' => 0];

            foreach ($groups as $group) {
                $grossCents = 0;

                foreach ($group['collected'] as $amount) {
                    $grossCents += self::toCents($amount);
                }

                $amounts = self::calculate(self::fromCents($grossCents), $group['commission_percentage']);

                $inserted = $db->table('settlements')->insert([
                    'owner_id'              => $group['owner_id'],
                    'contract_id'           => $group['contract_id'],
                    'period'                => $group['period'],
                    'gross_amount'          => $amounts['gross'],
                    'commission_percentage' => $group['commission_percentage'],
                    'commission_amount'     => $amounts['commission'],
                    'net_amount'            => $amounts['net'],
                    'status'                => self::STATUS_PENDING_TRANSFER,
                    'created_at'            => $now,
                    'updated_at'            => $now,
                ]);

                if ($inserted === false) {
                    throw new RuntimeException('Could not store the settlement.');
                }

                $settlementId = (int) $db->insertID();

                foreach ($group['installment_ids'] as $installmentId) {
                    if ($db->table('settlement_installments')->insert([
                        'settlement_id'  => $settlementId,
                        'installment_id' => $installmentId,
                        'created_at'     => $now,
                        'updated_at'     => $now,
                    ]) === false) {
                        throw new RuntimeException('Could not link the installment to its settlement.');
                    }
                }

                $settlementIds[]       = $settlementId;
                $totals['gross']      += self::toCents($amounts['gross']);
                $totals['commission'] += self::toCents($amounts['commission']);
                $totals['net']        += self::toCents($amounts['net']);
            }

            $db->transCommit();

            return [
                'error'            => null,
                'installment'      => null,
                'settlement_ids'   => $settlementIds,
                'count'            => count($settlementIds),
                'gross_total'      => self::fromCents($totals['gross']),
                'commission_total' => self::fromCents($totals['commission']),
                'net_total'        => self::fromCents($totals['net']),
            ];
        } catch (Throwable $e) {
            $db->transRollback();
            $db->resetTransStatus();

            if ($this->isDuplicateKey($e)) {
                return $this->generateResult(self::ERROR_ALREADY_SETTLED);
            }

            log_message('error', 'Failed to generate settlements: {message}', ['message' => $e->getMessage()]);

            return $this->generateResult(self::ERROR_PERSISTENCE);
        }
    }

    /**
     * Finds settlements by id with the owner, contract and property data the screen shows.
     *
     * @param list<int> $ids
     *
     * @return list<array<string, mixed>>
     */
    public function findWithDetails(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return $this->builder()
            ->select(
                'settlements.*, '
                . 'owner.first_name AS owner_first_name, owner.last_name AS owner_last_name, '
                . 'owner.document_number AS owner_document_number, '
                . 'properties.address AS property_address, properties.city AS property_city'
            )
            ->join('users AS owner', 'owner.id = settlements.owner_id')
            ->join('contracts', 'contracts.id = settlements.contract_id')
            ->join('properties', 'properties.id = contracts.property_id')
            ->whereIn('settlements.id', array_map('intval', $ids))
            ->orderBy('owner.last_name', 'ASC')
            ->orderBy('owner.first_name', 'ASC')
            ->orderBy('settlements.period', 'ASC')
            ->orderBy('settlements.id', 'ASC')
            ->get()
            ->getResultArray();
    }

    /**
     * Finds one settlement with everything its detail screen shows (HU-20): the owner and their contact data, the
     * owner's payout account (HU-35, `payout_*`, null when not loaded), the contract, the property and the tenant.
     * Returns null when it does not exist.
     *
     * @return array<string, mixed>|null
     */
    public function findDetail(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $row = $this->builder()
            ->select(
                'settlements.*, '
                . 'owner.first_name AS owner_first_name, owner.last_name AS owner_last_name, '
                . 'owner.document_number AS owner_document_number, owner.email AS owner_email, '
                . 'owner.phone AS owner_phone, owner.deleted_at AS owner_deleted_at, '
                . 'contracts.status AS contract_status, contracts.start_date AS contract_start_date, '
                . 'contracts.end_date AS contract_end_date, '
                . 'properties.address AS property_address, properties.city AS property_city, '
                . 'properties.type AS property_type, properties.rooms AS property_rooms, '
                . 'tenant.first_name AS tenant_first_name, tenant.last_name AS tenant_last_name, '
                . 'tenant.document_number AS tenant_document_number, '
                // The owner's payout account (HU-35), null when they have not loaded it.
                . 'payout.bank_name AS payout_bank_name, payout.account_holder AS payout_account_holder, '
                . 'payout.cbu AS payout_cbu, payout.alias AS payout_alias'
            )
            ->join('users AS owner', 'owner.id = settlements.owner_id')
            ->join('contracts', 'contracts.id = settlements.contract_id')
            ->join('properties', 'properties.id = contracts.property_id')
            ->join('users AS tenant', 'tenant.id = contracts.tenant_id')
            ->join('owner_payout_accounts AS payout', 'payout.user_id = settlements.owner_id', 'left')
            ->where('settlements.id', $id)
            ->get()
            ->getRowArray();

        return $row ?? null;
    }

    /**
     * Lists the installments a settlement covers, with what was collected for each one (the sum of its approved
     * payments) and the date of the last of those payments.
     *
     * @return list<array<string, mixed>>
     */
    public function findSettledInstallments(int $settlementId): array
    {
        $db = $this->db;

        return $db->query(
            'SELECT i.id, i.number, i.period, i.due_date, i.base_amount, i.late_fee, i.status, '
            . 'COALESCE(ap.collected_amount, 0) AS collected_amount, ap.last_paid_on '
            . 'FROM ' . $db->prefixTable('settlement_installments') . ' si '
            . 'INNER JOIN ' . $db->prefixTable('installments') . ' i ON i.id = si.installment_id '
            . 'LEFT JOIN (SELECT installment_id, SUM(amount) AS collected_amount, MAX(paid_on) AS last_paid_on '
            . '    FROM ' . $db->prefixTable('payments') . ' WHERE status = ? GROUP BY installment_id) ap '
            . '    ON ap.installment_id = i.id '
            . 'WHERE si.settlement_id = ? '
            . 'ORDER BY i.period, i.id',
            [PaymentModel::STATUS_APPROVED, $settlementId]
        )->getResultArray();
    }

    /**
     * Lists the settlements one page at a time, newest period first, with the owner and the property (screen
     * ADM-14a, HU-20).
     *
     * @param array{q?: string, status?: string, period?: string} $filters
     *
     * @return array{items: list<array<string, mixed>>, total: int, perPage: int, currentPage: int, totalPages: int, from: int, to: int}
     */
    public function paginateForListing(int $perPage = 20, int $page = 1, array $filters = []): array
    {
        $perPage     = max(1, min(100, $perPage));
        $total       = (int) $this->listingBuilder($filters)->countAllResults();
        $totalPages  = max(1, (int) ceil($total / $perPage));
        $currentPage = min(max(1, $page), $totalPages);
        $offset      = ($currentPage - 1) * $perPage;

        $items = $this->listingBuilder($filters)
            ->select(
                'settlements.*, '
                . 'owner.first_name AS owner_first_name, owner.last_name AS owner_last_name, '
                . 'owner.document_number AS owner_document_number, '
                . 'properties.address AS property_address, properties.city AS property_city, '
                . 'properties.type AS property_type, properties.rooms AS property_rooms'
            )
            ->orderBy('settlements.period', 'DESC')
            ->orderBy('owner.last_name', 'ASC')
            ->orderBy('owner.first_name', 'ASC')
            ->orderBy('settlements.id', 'DESC')
            ->limit($perPage, $offset)
            ->get()
            ->getResultArray();

        return [
            'items'       => $items,
            'total'       => $total,
            'perPage'     => $perPage,
            'currentPage' => $currentPage,
            'totalPages'  => $totalPages,
            'from'        => $total > 0 ? $offset + 1 : 0,
            'to'          => $total > 0 ? min($total, $offset + count($items)) : 0,
        ];
    }

    /**
     * Adds up the settlements that match the same filters as {@see paginateForListing()} (all pages), by status: how
     * many there are and the sum of their gross, commission and net amounts, as strings with two decimals.
     *
     * @param array{q?: string, status?: string, period?: string} $filters
     *
     * @return array<string, array{count: int, gross: string, commission: string, net: string}> Every status is present
     */
    public function summarizeListing(array $filters = []): array
    {
        $summary = [];

        foreach (array_keys(self::STATUS_LABELS) as $status) {
            $summary[$status] = ['count' => 0, 'gross' => '0.00', 'commission' => '0.00', 'net' => '0.00'];
        }

        $rows = $this->listingBuilder($filters)
            ->select(
                'settlements.status, COUNT(*) AS settlements_count, SUM(settlements.gross_amount) AS gross_total, '
                . 'SUM(settlements.commission_amount) AS commission_total, SUM(settlements.net_amount) AS net_total',
                false
            )
            ->groupBy('settlements.status')
            ->get()
            ->getResultArray();

        foreach ($rows as $row) {
            $summary[(string) $row['status']] = [
                'count'      => (int) $row['settlements_count'],
                'gross'      => self::fromCents(self::toCents((string) ($row['gross_total'] ?? '0'))),
                'commission' => self::fromCents(self::toCents((string) ($row['commission_total'] ?? '0'))),
                'net'        => self::fromCents(self::toCents((string) ($row['net_total'] ?? '0'))),
            ];
        }

        return $summary;
    }

    /**
     * The balance still owed to the owners: how many settlements are "pending transfer" and the sum of their net
     * amounts (HU-20 Scenario 1). Once a settlement is transferred it no longer counts. Optionally only one owner's.
     *
     * @return array{count: int, amount: string}
     */
    public function pendingBalance(?int $ownerId = null): array
    {
        $builder = $this->builder()
            ->select('COUNT(*) AS settlements_count, SUM(net_amount) AS net_total', false)
            ->where('status', self::STATUS_PENDING_TRANSFER);

        if ($ownerId !== null) {
            $builder->where('owner_id', $ownerId);
        }

        $row = $builder->get()->getRowArray() ?? [];

        return [
            'count'  => (int) ($row['settlements_count'] ?? 0),
            'amount' => self::fromCents(self::toCents((string) ($row['net_total'] ?? '0'))),
        ];
    }

    /**
     * Net amount credited to one owner by transfers in the trailing twelve-month period, including today.
     *
     * @return array{count: int, amount: string}
     */
    public function transferredSummaryForOwner(int $ownerId, ?string $today = null): array
    {
        if ($ownerId <= 0) {
            throw new InvalidArgumentException('Owner ID must be positive.');
        }

        $todayDate = new DateTimeImmutable($today ?? Time::now()->format('Y-m-d'));
        $fromDate = $todayDate->modify('-1 year')->format('Y-m-d');
        $untilDate = $todayDate->modify('+1 day')->format('Y-m-d');

        $row = $this->builder()
            ->select('COUNT(*) AS settlements_count, SUM(net_amount) AS net_total', false)
            ->where('owner_id', $ownerId)
            ->where('status', self::STATUS_TRANSFERRED)
            ->where('transferred_at >=', $fromDate)
            ->where('transferred_at <', $untilDate)
            ->get()
            ->getRowArray() ?? [];

        return [
            'count' => (int) ($row['settlements_count'] ?? 0),
            'amount' => self::fromCents(self::toCents((string) ($row['net_total'] ?? '0'))),
        ];
    }

    /**
     * Most recent settlements of one owner, with the property label for their dashboard.
     *
     * @return list<array<string, mixed>>
     */
    public function findRecentForOwner(int $ownerId, int $limit = 3): array
    {
        if ($ownerId <= 0) {
            throw new InvalidArgumentException('Owner ID must be positive.');
        }

        return $this->builder()
            ->select(
                'settlements.id AS settlement_id, settlements.period, settlements.net_amount, '
                . 'settlements.status, settlements.transferred_at, '
                . 'properties.address AS property_address, properties.city AS property_city'
            )
            ->join('contracts', 'contracts.id = settlements.contract_id')
            ->join('properties', 'properties.id = contracts.property_id')
            ->where('settlements.owner_id', $ownerId)
            ->orderBy('settlements.period', 'DESC')
            ->orderBy('settlements.id', 'DESC')
            ->limit(max(1, min(10, $limit)))
            ->get()
            ->getResultArray();
    }

    /**
     * The periods ("YYYY-MM-01") that have at least one settlement, newest first, for the period filter. Optionally
     * only those of one owner (HU-21).
     *
     * @return list<string>
     */
    public function periodsWithSettlements(?int $ownerId = null): array
    {
        $builder = $this->builder()->select('period')->distinct()->orderBy('period', 'DESC');

        if ($ownerId !== null) {
            $builder->where('owner_id', $ownerId);
        }

        return array_map('strval', array_column($builder->get()->getResultArray(), 'period'));
    }

    /**
     * The properties of an owner that have at least one settlement, for the property filter of their listing (HU-21).
     *
     * @return list<array{id: int, address: string, city: string}>
     */
    public function propertiesWithSettlements(int $ownerId): array
    {
        $rows = $this->builder()
            ->select('properties.id, properties.address, properties.city')
            ->distinct()
            ->join('contracts', 'contracts.id = settlements.contract_id')
            ->join('properties', 'properties.id = contracts.property_id')
            ->where('settlements.owner_id', $ownerId)
            ->orderBy('properties.address', 'ASC')
            ->orderBy('properties.id', 'ASC')
            ->get()
            ->getResultArray();

        return array_map(static fn (array $row): array => [
            'id'      => (int) $row['id'],
            'address' => (string) $row['address'],
            'city'    => (string) $row['city'],
        ], $rows);
    }

    /**
     * Finds one settlement of the given owner with everything its receipt shows (HU-21). Returns null when it does not
     * exist or belongs to another owner, so the caller cannot tell one case from the other.
     *
     * @return array<string, mixed>|null
     */
    public function findForOwner(int $settlementId, int $ownerId): ?array
    {
        $settlement = $this->findDetail($settlementId);

        if ($settlement === null || $ownerId <= 0 || (int) $settlement['owner_id'] !== $ownerId) {
            return null;
        }

        return $settlement;
    }

    /**
     * Checks the transfer data typed by the administrator (HU-20 Scenario 2 and business rules): the date is
     * mandatory, a real calendar date, not in the future and not before the settlement was generated; the operation
     * number is mandatory, at most {@see OPERATION_NUMBER_MAX_LENGTH} characters and without control characters.
     *
     * @param array{transferred_at: string, operation_number: string} $input Already trimmed
     * @param string      $today       Today's date ("YYYY-MM-DD")
     * @param string|null $generatedOn Date the settlement was generated ("YYYY-MM-DD"), or null when unknown
     *
     * @return array<string, string> Error message per field; empty when the data is valid
     */
    public static function validateTransfer(array $input, string $today, ?string $generatedOn = null): array
    {
        $errors = [];
        $date   = $input['transferred_at'];

        if ($date === '') {
            $errors['transferred_at'] = 'Ingresá la fecha de la transferencia.';
        } else {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

            if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
                $errors['transferred_at'] = 'La fecha de la transferencia no es válida.';
            } elseif ($date > $today) {
                $errors['transferred_at'] = 'La fecha de la transferencia no puede ser futura.';
            } elseif ($generatedOn !== null && $date < $generatedOn) {
                $errors['transferred_at'] = sprintf(
                    'La fecha de la transferencia no puede ser anterior a la generación de la liquidación (%s).',
                    date('d/m/Y', (int) strtotime($generatedOn))
                );
            }
        }

        $operation = $input['operation_number'];

        if ($operation === '') {
            $errors['operation_number'] = 'Ingresá el número de operación de la transferencia.';
        } elseif (preg_match('//u', $operation) !== 1 || preg_match('/[\x00-\x1F\x7F]/', $operation) === 1) {
            $errors['operation_number'] = 'El número de operación tiene caracteres no válidos.';
        } elseif (mb_strlen($operation) > self::OPERATION_NUMBER_MAX_LENGTH) {
            $errors['operation_number'] = sprintf(
                'El número de operación no puede superar los %d caracteres.',
                self::OPERATION_NUMBER_MAX_LENGTH
            );
        }

        return $errors;
    }

    /**
     * Records the bank transfer of a settlement to its owner (HU-20 Scenarios 1 to 3): the settlement goes from
     * "pending transfer" to "transferred" with the transfer date and the operation number, and its net stops counting
     * in the pending balance.
     *
     * The settlement is locked first and every check is made on the locked row, so two administrators cannot transfer
     * the same settlement twice: the second one finds it already "transferred" and is rejected. A transferred
     * settlement is never modified again.
     *
     * @param array{transferred_at: string, operation_number: string} $input
     * @param string $today Today's date ("YYYY-MM-DD")
     *
     * @return array{error: string|null, errors: array<string, string>}
     */
    public function registerTransfer(int $settlementId, array $input, string $today): array
    {
        $input = [
            'transferred_at'   => trim($input['transferred_at']),
            'operation_number' => trim($input['operation_number']),
        ];

        $db = $this->db;
        $db->transBegin();

        try {
            $settlement = $db->query(
                'SELECT id, status, created_at FROM ' . $db->prefixTable('settlements') . ' WHERE id = ? FOR UPDATE',
                [$settlementId]
            )->getRowArray();

            if ($settlement === null) {
                return $this->rollBackTransferWith(self::ERROR_NOT_FOUND);
            }

            // Scenario 3 first: a transferred settlement is rejected whatever data comes with the request.
            if ((string) $settlement['status'] !== self::STATUS_PENDING_TRANSFER) {
                return $this->rollBackTransferWith(self::ERROR_ALREADY_TRANSFERRED);
            }

            $generatedOn = empty($settlement['created_at']) ? null : substr((string) $settlement['created_at'], 0, 10);
            $errors      = self::validateTransfer($input, $today, $generatedOn);

            if ($errors !== []) {
                return $this->rollBackTransferWith(self::ERROR_INVALID_TRANSFER, $errors);
            }

            $db->query(
                'UPDATE ' . $db->prefixTable('settlements') . ' '
                . 'SET status = ?, transferred_at = ?, operation_number = ?, updated_at = ? '
                . 'WHERE id = ? AND status = ?',
                [
                    self::STATUS_TRANSFERRED,
                    $input['transferred_at'],
                    $input['operation_number'],
                    Time::now()->format('Y-m-d H:i:s'),
                    $settlementId,
                    self::STATUS_PENDING_TRANSFER,
                ]
            );

            if ($db->affectedRows() !== 1) {
                throw new RuntimeException('The settlement was not updated.');
            }

            $db->transCommit();

            return ['error' => null, 'errors' => []];
        } catch (Throwable $e) {
            $db->transRollback();
            $db->resetTransStatus();

            log_message('error', 'Failed to register the transfer of settlement {id}: {message}', [
                'id'      => $settlementId,
                'message' => $e->getMessage(),
            ]);

            return ['error' => self::ERROR_PERSISTENCE, 'errors' => []];
        }
    }

    /**
     * Converts a decimal amount with up to two decimals ("500000", "8.5", "12.34") to whole cents without going
     * through floating point.
     */
    public static function toCents(int|string $amount): int
    {
        $amount = trim((string) $amount);

        if (preg_match('/^(-?)([0-9]+)(?:\.([0-9]{1,2}))?$/', $amount, $parts) !== 1) {
            throw new RuntimeException('Invalid amount: ' . $amount);
        }

        $cents = (int) $parts[2] * 100 + (int) str_pad($parts[3] ?? '', 2, '0');

        return $parts[1] === '-' ? -$cents : $cents;
    }

    /**
     * Formats whole cents as a decimal amount with two decimals, e.g. 50000050 → "500000.50".
     */
    public static function fromCents(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $abs  = abs($cents);

        return sprintf('%s%d.%02d', $sign, intdiv($abs, 100), $abs % 100);
    }

    /**
     * Rolls the open transaction back and reports the error, with the installment that caused it.
     *
     * @param array<string, mixed>|null $installment
     *
     * @return array{error: string, installment: array<string, mixed>|null, settlement_ids: list<int>, count: int, gross_total: string, commission_total: string, net_total: string}
     */
    private function rollBackWith(string $error, ?array $installment = null): array
    {
        $this->db->transRollback();
        $this->db->resetTransStatus();

        return $this->generateResult($error, $installment);
    }

    /**
     * @param array<string, mixed>|null $installment
     *
     * @return array{error: string, installment: array<string, mixed>|null, settlement_ids: list<int>, count: int, gross_total: string, commission_total: string, net_total: string}
     */
    private function generateResult(string $error, ?array $installment = null): array
    {
        return [
            'error'            => $error,
            'installment'      => $installment,
            'settlement_ids'   => [],
            'count'            => 0,
            'gross_total'      => '0.00',
            'commission_total' => '0.00',
            'net_total'        => '0.00',
        ];
    }

    /**
     * Rolls the open transaction back and reports why the transfer was not recorded.
     *
     * @param array<string, string> $errors
     *
     * @return array{error: string, errors: array<string, string>}
     */
    private function rollBackTransferWith(string $error, array $errors = []): array
    {
        $this->db->transRollback();
        $this->db->resetTransStatus();

        return ['error' => $error, 'errors' => $errors];
    }

    /**
     * The settlements with their owner and property, limited by the listing filters: owner name, DNI or property
     * address (`q`), status and period, and for the owner's own listing (HU-21) the owner and one of their properties.
     *
     * @param array{q?: string, status?: string, period?: string, owner_id?: int, property_id?: int} $filters
     */
    private function listingBuilder(array $filters): BaseBuilder
    {
        $builder = $this->builder()
            ->join('users AS owner', 'owner.id = settlements.owner_id')
            ->join('contracts', 'contracts.id = settlements.contract_id')
            ->join('properties', 'properties.id = contracts.property_id');

        // HU-21: an owner only ever sees their own settlements, optionally of one of their properties.
        if (isset($filters['owner_id'])) {
            $builder->where('settlements.owner_id', (int) $filters['owner_id']);
        }

        if (isset($filters['property_id'])) {
            $builder->where('contracts.property_id', (int) $filters['property_id']);
        }

        if (isset($filters['status']) && array_key_exists($filters['status'], self::STATUS_LABELS)) {
            $builder->where('settlements.status', $filters['status']);
        }

        if (isset($filters['period']) && $filters['period'] !== '') {
            $builder->where('settlements.period', $filters['period']);
        }

        if (isset($filters['q']) && $filters['q'] !== '') {
            // `%` and `_` typed by the user are searched literally, not as LIKE wildcards (the query builder appends
            // the matching ESCAPE clause).
            $escape = $this->db->likeEscapeChar;
            $term   = str_replace([$escape, '%', '_'], [$escape . $escape, $escape . '%', $escape . '_'], $filters['q']);

            $builder->groupStart()
                ->like('owner.first_name', $term, 'both', true)
                ->orLike('owner.last_name', $term, 'both', true)
                ->orLike('owner.document_number', $term, 'both', true)
                ->orLike('properties.address', $term, 'both', true)
                ->groupEnd();
        }

        return $builder;
    }

    private function isDuplicateKey(Throwable $e): bool
    {
        return (int) $e->getCode() === self::MYSQL_DUPLICATE_KEY
            || str_contains($e->getMessage(), 'Duplicate entry');
    }
}
