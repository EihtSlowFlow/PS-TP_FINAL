<?php
/**
 * The owner's own settlements (screen PRO-04a, HU-21): period, property, gross, commission (percentage and amount),
 * net, transfer date, operation number and status of each one, with what was already credited and what is still
 * pending transfer, and the receipt of the transferred ones.
 *
 * @var list<array<string, mixed>> $settlements Rows of the current page (see SettlementModel::paginateForListing())
 * @var array{items: list<array<string, mixed>>, total: int, perPage: int, currentPage: int, totalPages: int, from: int, to: int} $pagination
 * @var array{status: string, period: string, property: string} $filters
 * @var array<string, string>      $filterErrors
 * @var list<string>               $periods    Periods ("YYYY-MM-01") the period filter offers
 * @var list<array{id: int, address: string, city: string}> $properties The owner's properties with settlements
 * @var array{count: int, gross: string, commission: string, net: string} $pending     Settlements pending transfer
 * @var array{count: int, gross: string, commission: string, net: string} $transferred Settlements already transferred
 * @var array{count: int, gross: string, commission: string, net: string} $totals      Everything the filters match
 * @var array<string, mixed>|null  $payoutAccount The owner's payout account (HU-35), if loaded
 */
use App\Models\InstallmentModel;
use App\Models\OwnerPayoutAccountModel;
use App\Models\PropertyModel;
use App\Models\SettlementModel;

$formatMoney = static function (mixed $amount): string {
    $value = (float) $amount;

    return '$ ' . number_format($value, fmod($value, 1.0) === 0.0 ? 0 : 2, ',', '.');
};

$formatDate = static function (mixed $value): string {
    return ! empty($value) ? date('d/m/Y', strtotime((string) $value)) : '—';
};

$formatPercentage = static function (mixed $value): string {
    $text = (string) $value;
    $text = str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;

    return str_replace('.', ',', $text) . ' %';
};

$plural = static fn (int $count, string $one, string $many): string => $count . ' ' . ($count === 1 ? $one : $many);

$buildPageUrl = static function (int $targetPage) use ($filters): string {
    $query = array_filter($filters, static fn (string $value): bool => $value !== '');
    $query['page'] = (string) $targetPage;

    return site_url('propietario/liquidaciones') . '?' . http_build_query($query);
};

$hasFilters = $filters['status'] !== '' || $filters['period'] !== '' || $filters['property'] !== '';

$this->extend('layouts/panel');
?>
<?php $this->section('content') ?>
            <div class="page-header">
                <div>
                    <div class="page-heading-row">
                        <h1 class="panel-title">Liquidaciones</h1>
                        <span class="badge-pill badge-neutral"><?= esc($plural((int) $pagination['total'], 'liquidación', 'liquidaciones')) ?></span>
                    </div>
                    <p class="panel-subtitle">Lo cobrado de tus alquileres, la comisión de la inmobiliaria y el neto que te transferimos en cada período.</p>
                </div>
            </div>

            <?= $this->include('partials/payout_account_missing_alert') ?>

            <section class="kpi-grid result-kpi-grid" aria-label="Resumen de tus liquidaciones">
                <div class="kpi-card">
                    <div>
                        <span class="kpi-label">Acreditado en tu cuenta</span>
                        <strong class="kpi-value" id="kpi-transferred"><?= esc($formatMoney($transferred['net'])) ?></strong>
                        <span class="kpi-note kpi-note-success" id="kpi-transferred-count">
                            <?= esc($plural((int) $transferred['count'], 'liquidación transferida', 'liquidaciones transferidas')) ?>
                        </span>
                    </div>
                </div>

                <div class="kpi-card">
                    <div>
                        <span class="kpi-label">Pendiente de transferencia</span>
                        <strong class="kpi-value" id="kpi-pending"><?= esc($formatMoney($pending['net'])) ?></strong>
                        <span class="kpi-note kpi-note-info" id="kpi-pending-count">
                            <?= esc($plural((int) $pending['count'], 'liquidación en proceso', 'liquidaciones en proceso')) ?>
                        </span>
                    </div>
                </div>

                <div class="kpi-card">
                    <div>
                        <span class="kpi-label">Comisiones retenidas</span>
                        <strong class="kpi-value" id="kpi-commission"><?= esc($formatMoney($totals['commission'])) ?></strong>
                        <span class="kpi-note kpi-note-primary">Sobre <?= esc($formatMoney($totals['gross'])) ?> cobrados</span>
                    </div>
                </div>

                <?php if (is_array($payoutAccount ?? null)): ?>
                    <div class="kpi-card" id="owner-payout-account">
                        <div>
                            <span class="kpi-label">Cuenta receptora</span>
                            <strong class="kpi-value kpi-value-compact"><?= esc((string) $payoutAccount['bank_name']) ?></strong>
                            <span class="kpi-note kpi-note-primary">
                                CBU <?= esc(OwnerPayoutAccountModel::maskCbu((string) $payoutAccount['cbu'])) ?>
                                · <a href="<?= esc(site_url('perfil') . '#datos-cobro') ?>">Cambiar datos de cobro</a>
                            </span>
                        </div>
                    </div>
                <?php endif; ?>
            </section>

            <?php if ($hasFilters): ?>
                <p class="field-help" id="kpi-filter-note">Los totales corresponden a los filtros aplicados.</p>
            <?php endif; ?>

            <section class="panel-card catalog-filters" aria-labelledby="settlement-filters-heading">
                <h2 id="settlement-filters-heading" class="section-title">Filtrar mis liquidaciones</h2>
                <form action="<?= esc(site_url('propietario/liquidaciones')) ?>" method="get" class="catalog-filter-form" id="settlement-filter-form">
                    <div class="form-field">
                        <label for="filter-property">Inmueble</label>
                        <select id="filter-property" name="property" class="form-control<?= isset($filterErrors['property']) ? ' is-invalid' : '' ?>">
                            <option value="">Todos mis inmuebles</option>
                            <?php foreach ($properties as $property): ?>
                                <option value="<?= esc((string) $property['id']) ?>"<?= $filters['property'] === (string) $property['id'] ? ' selected' : '' ?>>
                                    <?= esc($property['address'] . ', ' . $property['city']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (isset($filterErrors['property'])): ?><span class="field-error" role="alert"><?= esc($filterErrors['property']) ?></span><?php endif; ?>
                    </div>
                    <div class="form-field">
                        <label for="filter-period">Período</label>
                        <select id="filter-period" name="period" class="form-control<?= isset($filterErrors['period']) ? ' is-invalid' : '' ?>">
                            <option value="">Todos los períodos</option>
                            <?php foreach ($periods as $period): ?>
                                <option value="<?= esc(substr($period, 0, 7)) ?>"<?= $filters['period'] === substr($period, 0, 7) ? ' selected' : '' ?>>
                                    <?= esc(InstallmentModel::labelForPeriod($period)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (isset($filterErrors['period'])): ?><span class="field-error" role="alert"><?= esc($filterErrors['period']) ?></span><?php endif; ?>
                    </div>
                    <div class="form-field">
                        <label for="filter-status">Estado</label>
                        <select id="filter-status" name="status" class="form-control<?= isset($filterErrors['status']) ? ' is-invalid' : '' ?>">
                            <option value="">Todos los estados</option>
                            <?php foreach (SettlementModel::STATUS_LABELS as $statusValue => $statusLabel): ?>
                                <option value="<?= esc($statusValue) ?>"<?= $filters['status'] === $statusValue ? ' selected' : '' ?>>
                                    <?= esc($statusLabel) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (isset($filterErrors['status'])): ?><span class="field-error" role="alert"><?= esc($filterErrors['status']) ?></span><?php endif; ?>
                    </div>
                    <div class="catalog-filter-actions">
                        <a href="<?= esc(site_url('propietario/liquidaciones')) ?>" class="btn btn-secondary">Limpiar</a>
                        <button type="submit" class="btn btn-primary">Aplicar filtros</button>
                    </div>
                </form>
            </section>

            <section class="panel-card table-card" aria-label="Listado de tus liquidaciones">
                <div class="table-responsive">
                    <table class="data-table" id="owner-settlements-table">
                        <thead>
                            <tr>
                                <th scope="col">Período</th>
                                <th scope="col">Inmueble</th>
                                <th scope="col" class="text-right">Bruto cobrado</th>
                                <th scope="col" class="text-right">Comisión retenida</th>
                                <th scope="col" class="text-right">Neto</th>
                                <th scope="col">Estado</th>
                                <th scope="col">Acreditación</th>
                                <th scope="col">N.º de operación</th>
                                <th scope="col" class="text-right">Recibo</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($settlements === []): ?>
                                <tr>
                                    <td colspan="9" class="empty-table-cell" id="settlements-empty">
                                        <?= $hasFilters ? 'No se encontraron liquidaciones con los filtros seleccionados.' : 'Todavía no tenés liquidaciones generadas.' ?>
                                    </td>
                                </tr>
                            <?php endif; ?>

                            <?php foreach ($settlements as $row): ?>
                                <?php
                                $settlementId = (int) $row['id'];
                                $status       = (string) $row['status'];
                                $isPending    = $status === SettlementModel::STATUS_PENDING_TRANSFER;
                                ?>
                                <tr data-settlement-id="<?= esc((string) $settlementId) ?>" data-status="<?= esc($status) ?>">
                                    <td class="nowrap-cell">
                                        <?= esc(InstallmentModel::labelForPeriod((string) $row['period'])) ?>
                                        <span class="cell-note">Liquidación #<?= esc((string) $settlementId) ?></span>
                                    </td>
                                    <td>
                                        <div class="cell-meta">
                                            <span class="cell-title"><?= esc((string) $row['property_address']) ?></span>
                                            <span class="cell-sub">
                                                <?= esc((string) $row['property_city']) ?> · <?= esc(PropertyModel::labelForType((string) $row['property_type'])) ?>
                                                · contrato #<?= esc((string) $row['contract_id']) ?>
                                            </span>
                                        </div>
                                    </td>
                                    <td class="mono-cell nowrap-cell text-right"><?= esc($formatMoney($row['gross_amount'])) ?></td>
                                    <td class="mono-cell nowrap-cell text-right">
                                        − <?= esc($formatMoney($row['commission_amount'])) ?>
                                        <span class="cell-note"><?= esc($formatPercentage($row['commission_percentage'])) ?></span>
                                    </td>
                                    <td class="mono-cell nowrap-cell text-right"><strong><?= esc($formatMoney($row['net_amount'])) ?></strong></td>
                                    <td>
                                        <span class="badge-pill badge-settlement-<?= esc($status) ?>"><?= esc(SettlementModel::labelForStatus($status)) ?></span>
                                    </td>
                                    <td class="mono-cell nowrap-cell">
                                        <?= $isPending ? '<span class="cell-note">En proceso bancario</span>' : esc($formatDate($row['transferred_at'])) ?>
                                    </td>
                                    <td class="mono-cell"><?= $isPending ? '—' : esc((string) $row['operation_number']) ?></td>
                                    <td class="nowrap-cell text-right">
                                        <?php if ($isPending): ?>
                                            <span class="cell-note">Disponible al transferirse</span>
                                        <?php else: ?>
                                            <a
                                                href="<?= esc(site_url('propietario/liquidaciones/' . $settlementId . '/recibo')) ?>"
                                                class="btn btn-secondary btn-sm"
                                                title="Ver e imprimir el recibo de la liquidación #<?= esc((string) $settlementId) ?>"
                                            >Ver recibo</a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <?php if ($totals['count'] > 0): ?>
                            <tfoot>
                                <tr class="table-total-row">
                                    <td colspan="2">
                                        Total de lo filtrado (<?= esc($plural((int) $totals['count'], 'liquidación', 'liquidaciones')) ?>)
                                    </td>
                                    <td class="mono-cell nowrap-cell text-right" id="total-gross"><?= esc($formatMoney($totals['gross'])) ?></td>
                                    <td class="mono-cell nowrap-cell text-right" id="total-commission">− <?= esc($formatMoney($totals['commission'])) ?></td>
                                    <td class="mono-cell nowrap-cell text-right" id="total-net"><?= esc($formatMoney($totals['net'])) ?></td>
                                    <td colspan="4"></td>
                                </tr>
                            </tfoot>
                        <?php endif; ?>
                    </table>
                </div>

                <div class="pagination-footer">
                    <div class="pagination-summary">
                        Mostrando <strong><?= esc((string) $pagination['from']) ?>–<?= esc((string) $pagination['to']) ?></strong>
                        de <strong><?= esc((string) $pagination['total']) ?></strong> liquidaciones
                    </div>
                    <?php if ($pagination['totalPages'] > 1): ?>
                        <nav class="pagination-controls" aria-label="Paginación de liquidaciones">
                            <?php if ($pagination['currentPage'] > 1): ?>
                                <a href="<?= esc($buildPageUrl($pagination['currentPage'] - 1)) ?>" class="pagination-btn">Anterior</a>
                            <?php else: ?>
                                <span class="pagination-btn is-disabled" aria-disabled="true">Anterior</span>
                            <?php endif; ?>
                            <?php for ($page = 1; $page <= $pagination['totalPages']; $page++): ?>
                                <a
                                    href="<?= esc($buildPageUrl($page)) ?>"
                                    class="pagination-page<?= $page === $pagination['currentPage'] ? ' is-current' : '' ?>"
                                    <?= $page === $pagination['currentPage'] ? 'aria-current="page"' : '' ?>
                                ><?= esc((string) $page) ?></a>
                            <?php endfor; ?>
                            <?php if ($pagination['currentPage'] < $pagination['totalPages']): ?>
                                <a href="<?= esc($buildPageUrl($pagination['currentPage'] + 1)) ?>" class="pagination-btn">Siguiente</a>
                            <?php else: ?>
                                <span class="pagination-btn is-disabled" aria-disabled="true">Siguiente</span>
                            <?php endif; ?>
                        </nav>
                    <?php endif; ?>
                </div>
            </section>
<?php $this->endSection() ?>
