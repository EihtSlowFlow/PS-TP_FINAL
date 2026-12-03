<?php
/**
 * Administrator approved collections report (HU-27).
 *
 * @var array{from: string, to: string, method: string} $filters
 * @var string|null $filterError
 * @var string $today
 * @var array<string, mixed> $report
 * @var array<string, string> $paymentMethods
 * @var string $userName
 */
use App\Models\InstallmentModel;
use App\Models\PaymentModel;

$this->extend('layouts/panel');

$formatMoney = static function (string $amount): string {
    $value = (float) $amount;

    return '$ ' . number_format($value, fmod($value, 1.0) === 0.0 ? 0 : 2, ',', '.');
};
$formatDate = static function (string $date): string {
    $timestamp = strtotime($date);

    return $timestamp === false ? $date : date('d/m/Y', $timestamp);
};
$methodLabel = $filters['method'] !== ''
    ? PaymentModel::labelForMethod($filters['method'])
    : 'Todos';
$periodLabel = ($filters['from'] !== '' ? InstallmentModel::labelForPeriod($filters['from'] . '-01') : 'Sin inicio')
    . ' a '
    . ($filters['to'] !== '' ? InstallmentModel::labelForPeriod($filters['to'] . '-01') : 'Sin fin');
$exportUrl = site_url('admin/reportes/recaudacion/exportar') . '?' . http_build_query($filters);
$pdfUrl = site_url('admin/reportes/recaudacion/pdf') . '?' . http_build_query($filters);
?>
<?php $this->section('content') ?>
            <section id="collections-report" aria-labelledby="collections-report-heading">
                <div class="page-header no-print">
                    <div>
                        <div class="page-heading-row">
                            <h1 id="collections-report-heading" class="panel-title">Reporte de recaudación</h1>
                            <span class="badge-pill badge-neutral"><?= esc($formatDate($today)) ?></span>
                        </div>
                        <p class="panel-subtitle">Pagos aprobados por fecha de cobro, con subtotales por mes.</p>
                    </div>
                    <div class="form-actions no-print">
                        <button type="button" class="btn btn-secondary" onclick="window.print()">Imprimir</button>
                        <a href="<?= esc($pdfUrl) ?>" class="btn btn-secondary">Descargar PDF</a>
                        <a href="<?= esc($exportUrl) ?>" class="btn btn-primary">Descargar CSV (Excel)</a>
                    </div>
                </div>

                <header class="report-print-brand">
                    <div class="report-brand-lockup">
                        <span class="report-brand-icon" aria-hidden="true">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>
                                <polyline points="9 22 9 12 15 12 15 22"/>
                            </svg>
                        </span>
                        <strong>InmoGestión 2026</strong>
                    </div>
                    <h2>Reporte de recaudación</h2>
                    <p>Fecha de emisión: <?= esc($formatDate($today)) ?></p>
                    <p>Período: <?= esc($periodLabel) ?> · Medio de pago: <?= esc($methodLabel) ?></p>
                </header>

                <nav class="form-actions no-print" aria-label="Reportes disponibles">
                    <a href="<?= esc(site_url('admin/reportes/morosidad')) ?>" class="btn btn-secondary">Morosidad</a>
                    <a href="<?= esc(site_url('admin/reportes/recaudacion')) ?>" class="btn btn-secondary" aria-current="page">Recaudación</a>
                </nav>

                <section class="panel-card report-filters no-print" aria-labelledby="collections-filters-heading">
                    <div class="section-header">
                        <h2 id="collections-filters-heading" class="section-title">Filtros</h2>
                    </div>
                    <form method="get" action="<?= esc(site_url('admin/reportes/recaudacion')) ?>" class="filter-grid">
                        <div class="form-field">
                            <label for="collections-from" class="form-label">Período desde</label>
                            <input id="collections-from" name="from" type="month" class="form-control" value="<?= esc($filters['from']) ?>">
                        </div>
                        <div class="form-field">
                            <label for="collections-to" class="form-label">Período hasta</label>
                            <input id="collections-to" name="to" type="month" class="form-control" value="<?= esc($filters['to']) ?>">
                        </div>
                        <div class="form-field">
                            <label for="collections-method" class="form-label">Medio de pago</label>
                            <select id="collections-method" name="method" class="form-control">
                                <option value="">Todos</option>
                                <?php foreach ($paymentMethods as $value => $label): ?>
                                    <option value="<?= esc($value) ?>"<?= $filters['method'] === $value ? ' selected' : '' ?>><?= esc($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-actions compact-actions">
                            <button type="submit" class="btn btn-primary">Aplicar filtros</button>
                            <a href="<?= esc(site_url('admin/reportes/recaudacion')) ?>" class="btn btn-secondary">Limpiar</a>
                        </div>
                    </form>
                </section>

                <?php if ($filterError !== null): ?>
                    <section class="panel-card form-section-card" role="alert" aria-live="assertive">
                        <div class="section-header">
                            <h2 class="section-title">Revisá los filtros</h2>
                            <p class="section-subtitle"><?= esc($filterError) ?></p>
                        </div>
                    </section>
                <?php else: ?>
                    <div class="kpi-grid" id="collections-report-summary" role="group" aria-label="Resumen de recaudación">
                        <article class="kpi-card">
                            <div>
                                <span class="kpi-label">Total recaudado</span>
                                <span class="kpi-value"><?= esc($formatMoney((string) $report['total'])) ?></span>
                                <span class="kpi-note kpi-note-success">Solo pagos aprobados</span>
                            </div>
                        </article>
                        <article class="kpi-card">
                            <div>
                                <span class="kpi-label">Pagos aprobados</span>
                                <span class="kpi-value"><?= esc((string) $report['payment_count']) ?></span>
                                <span class="kpi-note kpi-note-success">Dentro del período y medio elegidos</span>
                            </div>
                        </article>
                    </div>

                    <?php if ($report['items'] === []): ?>
                        <section class="panel-card form-section-card" aria-live="polite">
                            <div class="section-header">
                                <h2 class="section-title">Sin resultados</h2>
                                <p class="section-subtitle">No hay pagos aprobados para los filtros aplicados.</p>
                            </div>
                        </section>
                    <?php else: ?>
                        <section class="panel-card" aria-labelledby="collections-results-heading">
                            <div class="section-header">
                                <div>
                                    <h2 id="collections-results-heading" class="section-title">Pagos cobrados</h2>
                                    <p class="section-subtitle">Ordenados por fecha de pago, del más reciente al más antiguo.</p>
                                </div>
                            </div>
                            <div class="table-responsive">
                                <table class="data-table" aria-label="Reporte de recaudación">
                                    <thead>
                                        <tr>
                                            <th>Fecha de pago</th>
                                            <th>Inquilino</th>
                                            <th>Inmueble</th>
                                            <th>Período abonado</th>
                                            <th>Medio</th>
                                            <th>N.º de operación</th>
                                            <th>Monto</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($report['items'] as $item): ?>
                                            <tr>
                                                <td><?= esc($formatDate((string) $item['paid_on'])) ?></td>
                                                <td><?= esc(trim($item['tenant_first_name'] . ' ' . $item['tenant_last_name'])) ?></td>
                                                <td><?= esc($item['property_address']) ?><br><span class="field-help"><?= esc($item['property_city']) ?></span></td>
                                                <td><?= esc(InstallmentModel::labelForPeriod((string) $item['period'])) ?></td>
                                                <td><?= esc(PaymentModel::labelForMethod((string) $item['method'])) ?></td>
                                                <td><?= esc((string) ($item['reference_number'] ?? '—')) ?></td>
                                                <td><strong><?= esc($formatMoney((string) $item['amount'])) ?></strong></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                    <tfoot>
                                        <tr>
                                            <th colspan="6">Total</th>
                                            <td><strong><?= esc($formatMoney((string) $report['total'])) ?></strong></td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                            <div class="section-header">
                                <h3 class="section-title">Subtotales por mes de cobro</h3>
                                <div class="form-actions">
                                    <?php foreach ($report['period_totals'] as $periodTotal): ?>
                                        <span class="badge-pill badge-neutral">
                                            <?= esc($periodTotal['label']) ?> · <?= esc($formatMoney($periodTotal['amount'])) ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </section>
                    <?php endif; ?>
                <?php endif; ?>

                <footer class="report-print-footer">
                    Generado por <?= esc($userName) ?> · InmoGestión 2026
                </footer>
            </section>
<?php $this->endSection(); ?>
