<?php

namespace App\Controllers;

use App\Models\InstallmentModel;
use App\Models\OwnerPayoutAccountModel;
use App\Models\SettlementModel;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Settlements paid to the owners, for the administrator only (HU-19, HU-20): the screen "Generar liquidaciones"
 * (ADM-13) lists the installments already collected and not settled yet, with the commission and the net that each
 * one would produce, and generates the settlements of the chosen ones; the listing (ADM-14a) and the detail (ADM-14b)
 * show the settlements and record the bank transfer of each one to its owner.
 *
 * The employee does not get this screen: the analysis (section 3) leaves open which administrator functions the
 * employee may use, and settlements move money, so they stay with the administrator until that is decided.
 *
 * The owner gets a read-only view of their own settlements and the printable receipt of the transferred ones
 * (HU-21, `ownerIndex()` and `ownerReceipt()`, behind `role:owner`).
 */
class SettlementController extends BaseController
{
    public const NOTHING_SELECTED_MESSAGE = 'Seleccioná al menos una cuota cobrada para liquidar.';
    public const NOT_FOUND_MESSAGE        = 'Alguna de las cuotas elegidas no existe. No se generó ninguna liquidación.';
    /** Message with the installment description as its only `%s`. */
    public const NOT_COLLECTED_MESSAGE    = 'La cuota %s no está cobrada: no está «Pagada» o su pago no fue aprobado. No se generó ninguna liquidación.';
    /** Message with the installment description as its only `%s`. */
    public const ALREADY_SETTLED_MESSAGE  = 'La cuota %s ya tiene una liquidación generada. No se generó ninguna liquidación, para evitar duplicados.';
    public const ALREADY_SETTLED_GENERIC  = 'Una de las cuotas elegidas acaba de ser liquidada en otra operación. No se generó ninguna liquidación, para evitar duplicados.';
    public const SAVE_ERROR_MESSAGE       = 'No pudimos generar las liquidaciones por un error interno. No se guardó ninguna. Intentá nuevamente.';
    public const INVALID_OWNER_MESSAGE    = 'Seleccioná un propietario válido.';

    /** Flash key that carries the ids of the settlements just generated from the POST to the screen. */
    public const REPORT_FLASH_KEY = 'settlement_report';

    /** Most installments accepted in one request; far above any real month of the agency. */
    private const MAX_SELECTION = 500;

    public const SETTLEMENT_NOT_FOUND_MESSAGE  = 'La liquidación solicitada no existe.';
    public const ALREADY_TRANSFERRED_MESSAGE   = 'La liquidación ya está «Transferida»: no se puede registrar otra transferencia ni modificarla.';
    public const INVALID_TRANSFER_MESSAGE      = 'Revisá los datos de la transferencia: no se registró.';
    public const TRANSFER_SAVE_ERROR_MESSAGE   = 'No pudimos registrar la transferencia por un error interno. La liquidación sigue «Pendiente de transferencia». Intentá nuevamente.';
    public const INVALID_QUERY_MESSAGE         = 'Ingresá un término de búsqueda válido, de hasta 100 caracteres.';
    public const INVALID_STATUS_FILTER_MESSAGE = 'Seleccioná un estado válido.';
    public const INVALID_PERIOD_FILTER_MESSAGE = 'Seleccioná un período válido.';
    public const INVALID_PROPERTY_FILTER_MESSAGE    = 'Seleccioná uno de tus inmuebles.';
    public const OWNER_SETTLEMENT_NOT_FOUND_MESSAGE = 'La liquidación solicitada no existe o no es tuya.';
    public const RECEIPT_NOT_AVAILABLE_MESSAGE      = 'El recibo solo se emite cuando la liquidación fue transferida. Esta todavía está «Pendiente de transferencia».';

    /** Settlements shown per page in the listing. */
    public const SETTLEMENTS_PER_PAGE = 20;

    /**
     * Renders the screen ADM-14a "Liquidaciones" (HU-20): every settlement with its owner, property, amounts and
     * status, filtered by owner or property, status and period, with the totals and the balance still pending transfer.
     */
    public function index(): string
    {
        $model = model(SettlementModel::class);

        [$filters, $filterErrors, $page] = $this->listingFilters();

        $pagination  = $model->paginateForListing(self::SETTLEMENTS_PER_PAGE, $page, $filters);
        $summary     = $model->summarizeListing($filters);
        $pending     = $summary[SettlementModel::STATUS_PENDING_TRANSFER];
        $transferred = $summary[SettlementModel::STATUS_TRANSFERRED];

        $periods = $model->periodsWithSettlements();

        if (isset($filters['period']) && ! in_array($filters['period'], $periods, true)) {
            $periods[] = $filters['period'];
            rsort($periods);
        }

        return view('admin/settlements/index', array_merge($this->panelContext(
            pageTitle: 'Liquidaciones',
            breadcrumb: 'Liquidaciones',
            activeMenu: 'liquidaciones'
        ), [
            'settlements'  => $pagination['items'],
            'pagination'   => $pagination,
            'filters'      => [
                'q'      => $filters['q'] ?? '',
                'status' => $filters['status'] ?? '',
                'period' => isset($filters['period']) ? substr($filters['period'], 0, 7) : '',
            ],
            'filterErrors' => $filterErrors,
            'periods'      => $periods,
            'pending'      => $pending,
            'transferred'  => $transferred,
            'totals'       => [
                'count'      => $pending['count'] + $transferred['count'],
                'gross'      => self::sum([$pending['gross'], $transferred['gross']]),
                'commission' => self::sum([$pending['commission'], $transferred['commission']]),
                'net'        => self::sum([$pending['net'], $transferred['net']]),
            ],
        ]));
    }

    /**
     * Renders the screen ADM-14b: the breakdown of one settlement, its contract and parties, the installments it
     * covers and, while it is "pending transfer", the form to record the transfer (HU-20). A transferred settlement
     * shows the transfer data instead, read only.
     */
    public function show(int|string $settlementId): RedirectResponse|string
    {
        $model      = model(SettlementModel::class);
        $settlement = $model->findDetail((int) $settlementId);

        if ($settlement === null) {
            return redirect()->to(site_url('admin/liquidaciones'))->with('error', self::SETTLEMENT_NOT_FOUND_MESSAGE);
        }

        $errors = session()->getFlashdata('errors');

        return view('admin/settlements/show', array_merge($this->panelContext(
            pageTitle: 'Liquidación #' . (int) $settlement['id'],
            breadcrumb: 'Liquidaciones / Liquidación #' . (int) $settlement['id'],
            activeMenu: 'liquidaciones'
        ), [
            'settlement'   => $settlement,
            'installments' => $model->findSettledInstallments((int) $settlement['id']),
            'today'        => InstallmentModel::today(),
            'errors'       => is_array($errors) ? $errors : [],
        ]));
    }

    /**
     * Records the bank transfer of a settlement (HU-20 Scenarios 1 to 3). Every check is made by the model on the
     * locked row, so a stale page, a double click or a hand-made request cannot transfer a settlement twice nor
     * modify one already transferred.
     */
    public function transfer(int|string $settlementId): RedirectResponse
    {
        $id   = (int) $settlementId;
        $back = site_url('admin/liquidaciones/' . $id);

        $date      = $this->request->getPost('transferred_at');
        $operation = $this->request->getPost('operation_number');

        $result = model(SettlementModel::class)->registerTransfer($id, [
            'transferred_at'   => is_string($date) ? $date : '',
            'operation_number' => is_string($operation) ? $operation : '',
        ], InstallmentModel::today());

        return match ($result['error']) {
            null => redirect()->to($back)->with('success', 'Transferencia registrada: la liquidación pasó a «Transferida» y dejó de contarse en el saldo pendiente.'),
            SettlementModel::ERROR_NOT_FOUND => redirect()->to(site_url('admin/liquidaciones'))->with('error', self::SETTLEMENT_NOT_FOUND_MESSAGE),
            SettlementModel::ERROR_ALREADY_TRANSFERRED => redirect()->to($back)->with('error', self::ALREADY_TRANSFERRED_MESSAGE),
            SettlementModel::ERROR_INVALID_TRANSFER => redirect()->to($back)
                ->withInput()
                ->with('error', self::INVALID_TRANSFER_MESSAGE)
                ->with('errors', $result['errors']),
            default => redirect()->to($back)->withInput()->with('error', self::TRANSFER_SAVE_ERROR_MESSAGE),
        };
    }

    /**
     * Renders the owner's screen PRO-04a "Liquidaciones" (HU-21 Scenario 1): only their own settlements, with the
     * gross, the commission (percentage and amount), the net, the transfer date and operation number and the status,
     * filtered by status, period and property, plus what was already credited and what is still pending transfer.
     */
    public function ownerIndex(): string
    {
        $ownerId = (int) session()->get('user_id');
        $model   = model(SettlementModel::class);

        [$filters, $filterErrors, $page] = $this->listingFilters();
        // The owner's listing has no free-text search: everything in it is already theirs.
        unset($filters['q'], $filterErrors['q']);

        $properties = $model->propertiesWithSettlements($ownerId);
        $property   = $this->request->getGet('property');

        if ($property !== null && $property !== '') {
            $propertyIds = array_column($properties, 'id');

            if (is_string($property) && preg_match('/^[1-9][0-9]{0,9}$/', $property) === 1
                && in_array((int) $property, $propertyIds, true)
            ) {
                $filters['property_id'] = (int) $property;
            } else {
                $filterErrors['property'] = self::INVALID_PROPERTY_FILTER_MESSAGE;
            }
        }

        $filters['owner_id'] = $ownerId;

        $pagination  = $model->paginateForListing(self::SETTLEMENTS_PER_PAGE, $page, $filters);
        $summary     = $model->summarizeListing($filters);
        $pending     = $summary[SettlementModel::STATUS_PENDING_TRANSFER];
        $transferred = $summary[SettlementModel::STATUS_TRANSFERRED];

        $periods = $model->periodsWithSettlements($ownerId);

        if (isset($filters['period']) && ! in_array($filters['period'], $periods, true)) {
            $periods[] = $filters['period'];
            rsort($periods);
        }

        $payoutAccount = model(OwnerPayoutAccountModel::class)->findForOwner($ownerId);

        return view('owner/settlements/index', array_merge($this->panelContext(
            pageTitle: 'Liquidaciones',
            breadcrumb: 'Liquidaciones',
            activeMenu: 'propietario-liquidaciones'
        ), [
            'settlements'  => $pagination['items'],
            'pagination'   => $pagination,
            'filters'      => [
                'status'   => $filters['status'] ?? '',
                'period'   => isset($filters['period']) ? substr($filters['period'], 0, 7) : '',
                'property' => isset($filters['property_id']) ? (string) $filters['property_id'] : '',
            ],
            'filterErrors'         => $filterErrors,
            'periods'              => $periods,
            'properties'           => $properties,
            'pending'              => $pending,
            'transferred'          => $transferred,
            'totals'               => [
                'count'      => $pending['count'] + $transferred['count'],
                'gross'      => self::sum([$pending['gross'], $transferred['gross']]),
                'commission' => self::sum([$pending['commission'], $transferred['commission']]),
                'net'        => self::sum([$pending['net'], $transferred['net']]),
            ],
            'payoutAccount'        => $payoutAccount,
            'payoutAccountMissing' => $payoutAccount === null,
        ]));
    }

    /**
     * Renders the printable receipt PRO-04b of one of the owner's settlements (HU-21 Scenarios 2 and 3). It is only
     * issued for a transferred settlement; a settlement of another owner is answered exactly like one that does not
     * exist, so its existence is not revealed.
     */
    public function ownerReceipt(int|string $settlementId): RedirectResponse|string
    {
        $ownerId    = (int) session()->get('user_id');
        $model      = model(SettlementModel::class);
        $settlement = $model->findForOwner((int) $settlementId, $ownerId);
        $back       = site_url('propietario/liquidaciones');

        if ($settlement === null) {
            return redirect()->to($back)->with('error', self::OWNER_SETTLEMENT_NOT_FOUND_MESSAGE);
        }

        if ((string) $settlement['status'] !== SettlementModel::STATUS_TRANSFERRED) {
            return redirect()->to($back)->with('error', self::RECEIPT_NOT_AVAILABLE_MESSAGE);
        }

        return view('owner/settlements/receipt', [
            'settlement'   => $settlement,
            'installments' => $model->findSettledInstallments((int) $settlement['id']),
            'issuedOn'     => InstallmentModel::today(),
        ]);
    }

    /**
     * Renders the screen ADM-13: the installments ready to be settled, optionally only those of one owner, with the
     * totals; after a generation, also the settlements just created.
     */
    public function generate(): string
    {
        $model = model(SettlementModel::class);
        $rows  = $model->findSettleableInstallments();

        // The owners that have something to settle, for the filter.
        $owners = [];

        foreach ($rows as $row) {
            $ownerId = (int) $row['owner_id'];
            $owners[$ownerId] ??= [
                'id'    => $ownerId,
                'name'  => trim($row['owner_last_name'] . ', ' . $row['owner_first_name']),
                'count' => 0,
            ];
            $owners[$ownerId]['count']++;
        }

        $ownerFilter = null;
        $ownerError  = null;
        $rawOwner    = $this->request->getGet('owner');

        if ($rawOwner !== null && $rawOwner !== '') {
            if (is_string($rawOwner) && preg_match('/^[1-9][0-9]{0,9}$/', $rawOwner) === 1) {
                $ownerFilter = (int) $rawOwner;
                $rows        = array_values(array_filter($rows, static fn (array $row): bool => (int) $row['owner_id'] === $ownerFilter));
            } else {
                $ownerError = self::INVALID_OWNER_MESSAGE;
            }
        }

        $report = session()->getFlashdata(self::REPORT_FLASH_KEY);
        $generated = [];

        if (is_array($report) && isset($report['ids']) && is_array($report['ids'])) {
            $generated = $model->findWithDetails(array_map('intval', $report['ids']));
        }

        return view('admin/settlements/generate', array_merge($this->panelContext(
            pageTitle: 'Generar liquidaciones',
            breadcrumb: 'Liquidaciones / Generar liquidaciones',
            activeMenu: 'liquidaciones'
        ), [
            'today'       => InstallmentModel::today(),
            'rows'        => $rows,
            'owners'      => array_values($owners),
            'ownerFilter' => $ownerFilter,
            'ownerError'  => $ownerError,
            'totals'      => [
                'gross'      => self::sum(array_column($rows, 'gross_amount')),
                'commission' => self::sum(array_column($rows, 'commission_amount')),
                'net'        => self::sum(array_column($rows, 'net_amount')),
            ],
            'ownerCount'  => count(array_unique(array_map(static fn (array $row): int => (int) $row['owner_id'], $rows))),
            'generated'   => $generated,
        ]));
    }

    /**
     * Generates the settlements of the installments chosen in `installment_ids[]` (HU-19 Scenarios 1 to 3). Every
     * check is repeated by the model on the locked rows, so a stale page or a hand-made request cannot settle an
     * installment that is not collected or settle one twice; when any of them fails nothing is generated.
     */
    public function store(): RedirectResponse
    {
        $back = '/admin/liquidaciones/generar';
        $raw  = $this->request->getPost('installment_ids');

        if ($raw === null || $raw === '' || $raw === []) {
            return redirect()->to($back)->with('error', self::NOTHING_SELECTED_MESSAGE);
        }

        if (! is_array($raw) || count($raw) > self::MAX_SELECTION) {
            return redirect()->to($back)->with('error', self::NOT_FOUND_MESSAGE);
        }

        $ids = [];

        foreach ($raw as $value) {
            if (! is_string($value) || preg_match('/^[1-9][0-9]{0,9}$/', $value) !== 1) {
                return redirect()->to($back)->with('error', self::NOT_FOUND_MESSAGE);
            }

            $ids[] = (int) $value;
        }

        $result = model(SettlementModel::class)->generate($ids);

        if ($result['error'] !== null) {
            return redirect()->to($back)->with('error', $this->errorMessage($result['error'], $result['installment']));
        }

        $count = $result['count'];

        return redirect()->to($back)
            ->with('success', sprintf(
                '%s «Pendiente de transferencia»: bruto %s, comisión %s y neto a transferir %s.',
                $count === 1 ? 'Se generó 1 liquidación' : 'Se generaron ' . $count . ' liquidaciones',
                self::money($result['gross_total']),
                self::money($result['commission_total']),
                self::money($result['net_total'])
            ))
            ->with(self::REPORT_FLASH_KEY, ['ids' => $result['settlement_ids']]);
    }

    /**
     * The message for an error of {@see SettlementModel::generate()}, naming the installment that caused it.
     *
     * @param array<string, mixed>|null $installment
     */
    private function errorMessage(string $error, ?array $installment): string
    {
        $description = $installment === null ? null : sprintf(
            'N.º %d del contrato #%d (%s)',
            (int) $installment['number'],
            (int) $installment['contract_id'],
            InstallmentModel::labelForPeriod((string) $installment['period'])
        );

        return match ($error) {
            SettlementModel::ERROR_NOTHING_SELECTED => self::NOTHING_SELECTED_MESSAGE,
            SettlementModel::ERROR_NOT_FOUND        => self::NOT_FOUND_MESSAGE,
            SettlementModel::ERROR_NOT_COLLECTED    => sprintf(self::NOT_COLLECTED_MESSAGE, (string) $description),
            SettlementModel::ERROR_ALREADY_SETTLED  => $description === null
                ? self::ALREADY_SETTLED_GENERIC
                : sprintf(self::ALREADY_SETTLED_MESSAGE, $description),
            default => self::SAVE_ERROR_MESSAGE,
        };
    }

    /**
     * Reads and validates the listing filters: the search term, the status and the period ("YYYY-MM"), plus the page.
     *
     * @return array{0: array{q?: string, status?: string, period?: string}, 1: array<string, string>, 2: int}
     */
    private function listingFilters(): array
    {
        $filters = [];
        $errors  = [];

        $query = $this->request->getGet('q');

        if ($query !== null && $query !== '') {
            $query = is_string($query) ? trim($query) : null;

            if ($query === null || mb_strlen($query) > 100) {
                $errors['q'] = self::INVALID_QUERY_MESSAGE;
            } elseif ($query !== '') {
                $filters['q'] = $query;
            }
        }

        $status = $this->request->getGet('status');

        if ($status !== null && $status !== '') {
            if (is_string($status) && array_key_exists($status, SettlementModel::STATUS_LABELS)) {
                $filters['status'] = $status;
            } else {
                $errors['status'] = self::INVALID_STATUS_FILTER_MESSAGE;
            }
        }

        $period = $this->request->getGet('period');

        if ($period !== null && $period !== '') {
            if (is_string($period) && preg_match('/^([0-9]{4})-(0[1-9]|1[0-2])$/', $period, $parts) === 1
                && InstallmentModel::buildPeriod($parts[1], $parts[2]) !== null
            ) {
                $filters['period'] = InstallmentModel::buildPeriod($parts[1], $parts[2]);
            } else {
                $errors['period'] = self::INVALID_PERIOD_FILTER_MESSAGE;
            }
        }

        $page = $this->request->getGet('page');
        $page = is_scalar($page) && ctype_digit((string) $page) ? max(1, (int) $page) : 1;

        return [$filters, $errors, $page];
    }

    /**
     * Adds up amounts with two decimals exactly.
     *
     * @param list<string> $amounts
     */
    private static function sum(array $amounts): string
    {
        $cents = 0;

        foreach ($amounts as $amount) {
            $cents += SettlementModel::toCents($amount);
        }

        return SettlementModel::fromCents($cents);
    }

    /**
     * Formats an amount for the flash message, e.g. "$ 460.000" or "$ 28,33".
     */
    private static function money(string $amount): string
    {
        $value = (float) $amount;

        return '$ ' . number_format($value, fmod($value, 1.0) === 0.0 ? 0 : 2, ',', '.');
    }
}
