<?php
/**
 * Settlements listing (screen ADM-14a, HU-20): every settlement with its owner, property, amounts and status, the
 * balance still pending transfer and what was already transferred.
 *
 * @var list<array<string, mixed>> $settlements Rows of the current page (see SettlementModel::paginateForListing())
 * @var array{items: list<array<string, mixed>>, total: int, perPage: int, currentPage: int, totalPages: int, from: int, to: int} $pagination
 * @var array{q: string, status: string, period: string} $filters
 * @var array<string, string>      $filterErrors
 * @var list<string>               $periods     Periods ("YYYY-MM-01") the period filter offers
 * @var array{count: int, gross: string, commission: string, net: string} $pending     Settlements pending transfer
 * @var array{count: int, gross: string, commission: string, net: string} $transferred Settlements already transferred
 * @var array{count: int, gross: string, commission: string, net: string} $totals      Everything the filters match
 */
use App\Models\InstallmentModel;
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

    return site_url('admin/liquidaciones') . '?' . http_build_query($query);
};

$hasFilters = $filters['q'] !== '' || $filters['status'] !== '' || $filters['period'] !== '';

$this->extend('layouts/panel');
?>
<?php $this->section('content') ?>
            <div class="page-header">
                <div>
                    <div class="page-heading-row">
                        <h1 class="panel-title">Liquidaciones</h1>
                        <span class="badge-pill badge-neutral"><?= esc($plural((int) $pagination['total'], 'liquidación', 'liquidaciones')) ?></span>
                    </div>
                    <p class="panel-subtitle">Liquidaciones a propietarios: lo cobrado de cada contrato y período menos la comisión pactada, y su transferencia.</p>
                </div>
                <a href="<?= esc(site_url('admin/liquidaciones/generar')) ?>" class="btn btn-primary" id="btn-generate-settlements">Generar liquidaciones</a>
            </div>

            <section class="kpi-grid result-kpi-grid" aria-label="Resumen de liquidaciones">
                <div class="kpi-card">
                    <div>
                        <span class="kpi-label">Pendiente de transferencia</span>
                        <strong class="kpi-value" id="kpi-pending"><?= esc($formatMoney($pending['net'])) ?></strong>
                        <span class="kpi-note kpi-note-info" id="kpi-pending-count">
                            <?= esc($plural((int) $pending['count'], 'liquidación a transferir', 'liquidaciones a transferir')) ?>
                        </span>
                    </div>
                </div>

                <div class="kpi-card">
                    <div>
                        <span class="kpi-label">Transferido a propietarios</span>
                        <strong class="kpi-value" id="kpi-transferred"><?= esc($formatMoney($transferred['net'])) ?></strong>
                        <span class="kpi-note kpi-note-success" id="kpi-transferred-count">
                            <?= esc($plural((int) $transferred['count'], 'liquidación transferida', 'liquidaciones transferidas')) ?>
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
            </section>

            <?php if ($hasFilters): ?>
                <p class="field-help" id="kpi-filter-note">Los totales corresponden a los filtros aplicados.</p>
            <?php endif; ?>

            <section class="panel-card catalog-filters" aria-labelledby="settlement-filters-heading">
                <h2 id="settlement-filters-heading" class="section-title">Buscar y filtrar liquidaciones</h2>
                <form action="<?= esc(site_url('admin/liquidaciones')) ?>" method="get" class="catalog-filter-form" id="settlement-filter-form">
                    <div class="form-field">
                        <label for="filter-query">Propietario, DNI o inmueble</label>
                        <input
                            id="filter-query"
                            name="q"
                            type="search"
                            maxlength="100"
                            value="<?= esc($filters['q']) ?>"
                            class="form-control<?= isset($filterErrors['q']) ? ' is-invalid' : '' ?>"
                        >
                        <?php if (isset($filterErrors['q'])): ?><span class="field-error" role="alert"><?= esc($filterErrors['q']) ?></span><?php endif; ?>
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
                        <a href="<?= esc(site_url('admin/liquidaciones')) ?>" class="btn btn-secondary">Limpiar</a>
                        <button type="submit" class="btn btn-primary">Aplicar filtros</button>
                    </div>
                </form>
            </section>

            <section class="panel-card table-card" aria-label="Listado de liquidaciones">
                <div class="table-responsive">
                    <table class="data-table" id="settlements-table">
                        <thead>
                            <tr>
                                <th scope="col">Liquidación</th>
                                <th scope="col">Propietario</th>
                                <th scope="col">Inmueble</th>
                                <th scope="col">Período</th>
                                <th scope="col" class="text-right">Bruto</th>
                                <th scope="col" class="text-right">Comisión</th>
                                <th scope="col" class="text-right">Neto</th>
                                <th scope="col">Estado</th>
                                <th scope="col" class="text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($settlements === []): ?>
                                <tr>
                                    <td colspan="9" class="empty-table-cell" id="settlements-empty">
                                        <?= $hasFilters ? 'No se encontraron liquidaciones con los filtros seleccionados.' : 'Todavía no hay liquidaciones generadas.' ?>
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
                                    <td class="mono-cell nowrap-cell">
                                        <a href="<?= esc(site_url('admin/liquidaciones/' . $settlementId)) ?>">#<?= esc((string) $settlementId) ?></a>
                                        <span class="cell-note">Generada el <?= esc($formatDate($row['created_at'])) ?></span>
                                    </td>
                                    <td>
                                        <div class="cell-meta">
                                            <span class="cell-title"><?= esc(trim($row['owner_last_name'] . ', ' . $row['owner_first_name'])) ?></span>
                                            <span class="cell-sub">DNI <?= esc((string) $row['owner_document_number']) ?></span>
                                        </div>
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
                                    <td class="nowrap-cell"><?= esc(InstallmentModel::labelForPeriod((string) $row['period'])) ?></td>
                                    <td class="mono-cell nowrap-cell text-right"><?= esc($formatMoney($row['gross_amount'])) ?></td>
                                    <td class="mono-cell nowrap-cell text-right">
                                        <?= esc($formatMoney($row['commission_amount'])) ?>
                                        <span class="cell-note"><?= esc($formatPercentage($row['commission_percentage'])) ?></span>
                                    </td>
                                    <td class="mono-cell nowrap-cell text-right"><strong><?= esc($formatMoney($row['net_amount'])) ?></strong></td>
                                    <td>
                                        <span class="badge-pill badge-settlement-<?= esc($status) ?>"><?= esc(SettlementModel::labelForStatus($status)) ?></span>
                                        <?php if (! $isPending): ?>
                                            <span class="cell-note">El <?= esc($formatDate($row['transferred_at'])) ?> · op. <?= esc((string) $row['operation_number']) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="nowrap-cell text-right">
                                        <a
                                            href="<?= esc(site_url('admin/liquidaciones/' . $settlementId)) ?>"
                                            class="btn <?= $isPending ? 'btn-primary' : 'btn-secondary' ?> btn-sm"
                                            title="<?= $isPending ? 'Registrar la transferencia' : 'Ver el detalle' ?> de la liquidación #<?= esc((string) $settlementId) ?>"
                                        ><?= $isPending ? 'Registrar transferencia' : 'Ver detalle' ?></a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <?php if ($totals['count'] > 0): ?>
                            <tfoot>
                                <tr class="table-total-row">
                                    <td colspan="4">
                                        Total de lo filtrado (<?= esc($plural((int) $totals['count'], 'liquidación', 'liquidaciones')) ?>)
                                    </td>
                                    <td class="mono-cell nowrap-cell text-right" id="total-gross"><?= esc($formatMoney($totals['gross'])) ?></td>
                                    <td class="mono-cell nowrap-cell text-right" id="total-commission"><?= esc($formatMoney($totals['commission'])) ?></td>
                                    <td class="mono-cell nowrap-cell text-right" id="total-net"><?= esc($formatMoney($totals['net'])) ?></td>
                                    <td colspan="2"></td>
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
