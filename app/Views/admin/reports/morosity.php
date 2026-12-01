<?php
/**
 * Administrator delinquency report (HU-27).
 *
 * @var array{from: string, to: string, days: string} $filters
 * @var string|null $filterError
 * @var string $today
 * @var array<string, mixed> $report
 * @var array<string, string> $minimumDaysOptions
 * @var string $userName
 */
use App\Models\InstallmentModel;

$this->extend('layouts/panel');

$formatMoney = static function (string $amount): string {
    $value = (float) $amount;

    return '$ ' . number_format($value, fmod($value, 1.0) === 0.0 ? 0 : 2, ',', '.');
};
$formatDate = static function (string $date): string {
    $timestamp = strtotime($date);

    return $timestamp === false ? $date : date('d/m/Y', $timestamp);
};
$appliedFilters = [];
if ($filters['from'] !== '' || $filters['to'] !== '') {
    $appliedFilters[] = 'Vencimiento: '
        . ($filters['from'] !== '' ? $formatDate($filters['from']) : 'sin inicio')
        . ' a '
        . ($filters['to'] !== '' ? $formatDate($filters['to']) : 'sin fin');
}
if ($filters['days'] !== '') {
    $appliedFilters[] = 'Atraso mínimo: +' . $filters['days'] . ' días';
}
if ($appliedFilters === []) {
    $appliedFilters[] = 'Sin filtros';
}
$exportUrl = site_url('admin/reportes/morosidad/exportar') . '?' . http_build_query($filters);
$pdfUrl = site_url('admin/reportes/morosidad/pdf') . '?' . http_build_query($filters);
?>
<?php $this->section('content') ?>
            <section id="morosity-report" aria-labelledby="morosity-report-heading">
                <div class="page-header no-print">
                    <div>
                        <div class="page-heading-row">
                            <h1 id="morosity-report-heading" class="panel-title">Reporte de morosidad</h1>
                            <span class="badge-pill badge-neutral"><?= esc($formatDate($today)) ?></span>
                        </div>
                        <p class="panel-subtitle">Cuotas vencidas, recargos vigentes y deuda agrupada por inquilino e inmueble.</p>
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
                    <h2>Reporte de morosidad</h2>
                    <p>Fecha de emisión: <?= esc($formatDate($today)) ?></p>
                    <p>Filtros aplicados: <?= esc(implode(' · ', $appliedFilters)) ?></p>
                </header>

                <nav class="form-actions no-print" aria-label="Reportes disponibles">
                    <a href="<?= esc(site_url('admin/reportes/morosidad')) ?>" class="btn btn-secondary" aria-current="page">Morosidad</a>
                    <a href="<?= esc(site_url('admin/reportes/recaudacion')) ?>" class="btn btn-secondary">Recaudación</a>
                </nav>

                <section class="panel-card report-filters no-print" aria-labelledby="morosity-filters-heading">
                    <div class="section-header">
                        <h2 id="morosity-filters-heading" class="section-title">Filtros</h2>
                    </div>
                    <form method="get" action="<?= esc(site_url('admin/reportes/morosidad')) ?>" class="filter-grid">
                        <div class="form-field">
                            <label for="morosity-from" class="form-label">Vencimiento desde</label>
                            <input id="morosity-from" name="from" type="date" class="form-control" value="<?= esc($filters['from']) ?>">
                        </div>
                        <div class="form-field">
                            <label for="morosity-to" class="form-label">Vencimiento hasta</label>
                            <input id="morosity-to" name="to" type="date" class="form-control" value="<?= esc($filters['to']) ?>">
                        </div>
                        <div class="form-field">
                            <label for="morosity-days" class="form-label">Días de atraso</label>
                            <select id="morosity-days" name="days" class="form-control">
                                <?php foreach ($minimumDaysOptions as $value => $label): ?>
                                    <option value="<?= esc($value) ?>"<?= $filters['days'] === $value ? ' selected' : '' ?>><?= esc($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-actions compact-actions">
                            <button type="submit" class="btn btn-primary">Aplicar filtros</button>
                            <a href="<?= esc(site_url('admin/reportes/morosidad')) ?>" class="btn btn-secondary">Limpiar</a>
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
                    <div class="kpi-grid" id="morosity-report-summary" role="group" aria-label="Resumen de morosidad">
                        <article class="kpi-card">
                            <div>
                                <span class="kpi-label">Total adeudado</span>
                                <span class="kpi-value"><?= esc($formatMoney((string) $report['total'])) ?></span>
                                <span class="kpi-note kpi-note-warning">Base más recargos vigentes</span>
                            </div>
                        </article>
                        <article class="kpi-card">
                            <div>
                                <span class="kpi-label">Inquilinos en mora</span>
                                <span class="kpi-value"><?= esc((string) $report['tenant_count']) ?></span>
                                <span class="kpi-note kpi-note-warning">Con cuotas vencidas según los filtros</span>
                            </div>
                        </article>
                        <article class="kpi-card">
                            <div>
                                <span class="kpi-label">Cuotas impagas</span>
                                <span class="kpi-value"><?= esc((string) $report['installment_count']) ?></span>
                                <span class="kpi-note kpi-note-warning">Recargos actualizados al día de consulta</span>
                            </div>
                        </article>
                    </div>

                    <?php if ($report['items'] === []): ?>
                        <section class="panel-card form-section-card" aria-live="polite">
                            <div class="section-header">
                                <h2 class="section-title">Sin resultados</h2>
                                <p class="section-subtitle">No hay cuotas vencidas para los filtros aplicados.</p>
                            </div>
                        </section>
                    <?php else: ?>
                        <section class="panel-card" aria-labelledby="morosity-results-heading">
                            <div class="section-header">
                                <div>
                                    <h2 id="morosity-results-heading" class="section-title">Inquilinos con deuda</h2>
                                    <p class="section-subtitle">Los recargos corresponden al cálculo vigente al <?= esc($formatDate($today)) ?>.</p>
                                </div>
                            </div>
                            <div class="table-responsive">
                                <table class="data-table" aria-label="Reporte de morosidad">
                                    <thead>
                                        <tr>
                                            <th>Inquilino</th>
                                            <th>Teléfono</th>
                                            <th>Inmueble</th>
                                            <th>Cuotas impagas</th>
                                            <th>Base</th>
                                            <th>Recargos</th>
                                            <th>Total adeudado</th>
                                            <th>Días de atraso máximo</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($report['items'] as $item): ?>
                                            <?php $phone = trim((string) $item['tenant_phone']); ?>
                                            <tr>
                                                <td><?= esc(trim($item['tenant_first_name'] . ' ' . $item['tenant_last_name'])) ?></td>
                                                <td>
                                                    <?php if ($phone !== ''): ?>
                                                        <a href="tel:<?= esc(preg_replace('/[^0-9+]/', '', $phone) ?? '') ?>"><?= esc($phone) ?></a>
                                                    <?php else: ?>
                                                        <span class="field-help">No informado</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?= esc($item['property_address']) ?><br><span class="field-help"><?= esc($item['property_city']) ?></span></td>
                                                <td><?= esc((string) $item['installment_count']) ?></td>
                                                <td><?= esc($formatMoney((string) $item['base_total'])) ?></td>
                                                <td><?= esc($formatMoney((string) $item['late_fee_total'])) ?></td>
                                                <td><strong><?= esc($formatMoney((string) $item['total'])) ?></strong></td>
                                                <td><?= esc((string) $item['max_days_late']) ?> días</td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                    <tfoot>
                                        <tr>
                                            <th colspan="3">Totales</th>
                                            <td><?= esc((string) $report['installment_count']) ?></td>
                                            <td><?= esc($formatMoney((string) $report['base_total'])) ?></td>
                                            <td><?= esc($formatMoney((string) $report['late_fee_total'])) ?></td>
                                            <td><strong><?= esc($formatMoney((string) $report['total'])) ?></strong></td>
                                            <td>—</td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </section>
                    <?php endif; ?>
                <?php endif; ?>

                <footer class="report-print-footer">
                    Generado por <?= esc($userName) ?> · InmoGestión 2026
                </footer>
            </section>
<?php $this->endSection(); ?>
