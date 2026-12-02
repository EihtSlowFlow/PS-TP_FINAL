<?php
/**
 * Executive dashboard (HU-25).
 *
 * @var array<string, mixed> $occupation
 * @var array<string, mixed> $collected
 * @var array<string, mixed> $collectionHistory
 * @var array<string, mixed> $morosity
 * @var array<string, mixed> $pendingSettlement
 * @var list<array<string, mixed>> $pendingPayments
 * @var list<array<string, mixed>> $overdueInstallments
 * @var int $pendingPaymentCount
 * @var string $monthLabel
 * @var string $today
 */
$this->extend('layouts/panel');

$collectionMonths = $collectionHistory['months'] ?? [];
$pendingPayments = is_array($pendingPayments ?? null) ? $pendingPayments : [];
$overdueInstallments = is_array($overdueInstallments ?? null) ? $overdueInstallments : [];
$pendingPaymentCount = (int) ($pendingPaymentCount ?? count($pendingPayments));
$maxCollectionAmount = max(array_map(
    static fn (array $month): float => (float) $month['amount'],
    $collectionMonths
));
$formatMoney = static function (string $amount): string {
    $value = (float) $amount;

    return '$ ' . number_format($value, fmod($value, 1.0) === 0.0 ? 0 : 2, ',', '.');
};
$formatDate = static function (string $date): string {
    $timestamp = strtotime($date);
    return $timestamp === false ? $date : date('d/m/Y', $timestamp);
};
?>
<?php $this->section('content') ?>
            <?= $this->include('partials/expiring_contracts_alert') ?>

            <section class="executive-dashboard" aria-labelledby="executive-heading">
                <div class="page-header">
                    <div>
                        <div class="page-heading-row">
                            <h1 id="executive-heading" class="panel-title">Panel de control</h1>
                            <span class="badge-pill badge-neutral"><?= esc($monthLabel) ?></span>
                        </div>
                        <p class="panel-subtitle">Resumen ejecutivo al <?= esc($formatDate($today)) ?>.</p>
                    </div>
                </div>

                <div class="kpi-grid" id="executive-kpis">
                    <article class="kpi-card" id="kpi-occupation">
                        <div>
                            <span class="kpi-label">Ocupación</span>
                            <span class="kpi-value"><?= esc((string) $occupation['percentage']) ?>%</span>
                            <span class="kpi-note kpi-note-primary">
                                <?= esc((string) $occupation['rented']) ?> de <?= esc((string) $occupation['active']) ?> inmuebles activos
                            </span>
                            <progress class="kpi-progress" max="100" value="<?= esc((string) $occupation['percentage']) ?>"
                                      aria-label="Ocupación del catálogo: <?= esc((string) $occupation['percentage']) ?> por ciento"></progress>
                        </div>
                        <div class="kpi-icon kpi-icon-primary" aria-hidden="true">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="8" cy="15" r="4"/>
                                <path d="m10.9 12.1 8.6-8.6 2 2-2 2 1.5 1.5-2 2-1.5-1.5-3.8 3.8"/>
                            </svg>
                        </div>
                    </article>

                    <article class="kpi-card" id="kpi-collected">
                        <div>
                            <span class="kpi-label">Recaudado en <?= esc($monthLabel) ?></span>
                            <span class="kpi-value"><?= esc($formatMoney((string) $collected['amount'])) ?></span>
                            <span class="kpi-note kpi-note-success">
                                Cobranzas aprobadas · <?= esc((string) $collected['count']) ?> pagos
                            </span>
                        </div>
                        <div class="kpi-icon kpi-icon-success" aria-hidden="true">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="6" width="18" height="13" rx="2"/>
                                <path d="M3 10h18M16 15h2"/>
                            </svg>
                        </div>
                    </article>

                    <article class="kpi-card" id="kpi-morosity">
                        <div>
                            <span class="kpi-label">Morosidad</span>
                            <span class="kpi-value"><?= esc((string) $morosity['percentage']) ?>%</span>
                            <span class="kpi-note kpi-note-warning">
                                <?= esc((string) $morosity['overdue_tenants']) ?> de <?= esc((string) $morosity['total_tenants']) ?> inquilinos ·
                                <?= esc((string) $morosity['count']) ?> cuotas vencidas
                            </span>
                            <span class="kpi-note kpi-note-warning">
                                <?= esc($formatMoney((string) $morosity['amount'])) ?> vencido
                            </span>
                        </div>
                        <div class="kpi-icon kpi-icon-warning" aria-hidden="true">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="m10.3 3.9-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.7-3l-8-14a2 2 0 0 0-3.4 0Z"/>
                                <path d="M12 9v4m0 4h.01"/>
                            </svg>
                        </div>
                    </article>

                    <article class="kpi-card" id="kpi-pending-settlement">
                        <div>
                            <span class="kpi-label">Pendiente de liquidar</span>
                            <span class="kpi-value"><?= esc($formatMoney((string) $pendingSettlement['amount'])) ?></span>
                            <span class="kpi-note kpi-note-info">
                                A liquidar a propietarios tras comisión · <?= esc((string) $pendingSettlement['count']) ?> liquidaciones
                            </span>
                        </div>
                        <div class="kpi-icon kpi-icon-info" aria-hidden="true">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M3 7h18v13H3zM3 7l2-3h14l2 3"/>
                                <path d="M16 14h5"/>
                            </svg>
                        </div>
                    </article>
                </div>

                <div class="executive-insights-grid">
                    <section class="panel-card" id="collection-history" aria-labelledby="collection-history-heading">
                        <div class="section-header">
                            <div>
                                <h2 id="collection-history-heading" class="section-title">Evolución de la recaudación</h2>
                                <p class="section-subtitle">Cobros aprobados de los últimos seis meses</p>
                            </div>
                            <span class="badge-pill badge-neutral">Total · <?= esc($formatMoney((string) $collectionHistory['total'])) ?></span>
                        </div>

                        <div class="executive-chart-bars" role="group" aria-label="Recaudación aprobada por mes">
                            <?php foreach ($collectionMonths as $month): ?>
                                <?php
                                    $amount = (string) $month['amount'];
                                    $percentage = $maxCollectionAmount > 0
                                        ? (int) round(((float) $amount / $maxCollectionAmount) * 100)
                                        : 0;
                                    $monthFullLabel = \App\Models\InstallmentModel::labelForPeriod((string) $month['period'] . '-01');
                                ?>
                                <div class="executive-chart-column<?= $month['is_current'] ? ' is-current' : '' ?>">
                                    <span class="executive-chart-value"><?= esc($formatMoney($amount)) ?></span>
                                    <div class="executive-chart-track"
                                         role="img"
                                         aria-label="<?= esc($monthFullLabel . ': ' . $formatMoney($amount)) ?>">
                                        <span class="executive-chart-bar" aria-hidden="true" style="height: <?= esc((string) $percentage) ?>%"></span>
                                    </div>
                                    <span class="executive-chart-label" aria-hidden="true"><?= esc((string) $month['label']) ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </section>

                    <section class="panel-card" id="system-alerts" aria-labelledby="system-alerts-heading">
                        <div class="section-header">
                            <div>
                                <h2 id="system-alerts-heading" class="section-title">Alertas del sistema</h2>
                                <p class="section-subtitle">Pendientes que requieren revisión</p>
                            </div>
                            <span class="badge-pill <?= $pendingPaymentCount > 0 ? 'badge-notification-warning' : 'badge-neutral' ?>">
                                <?= esc((string) $pendingPaymentCount) ?> <?= $pendingPaymentCount === 1 ? 'pago' : 'pagos' ?>
                            </span>
                        </div>

                        <?php if ($pendingPayments !== []): ?>
                            <ul class="executive-alert-list">
                                <?php foreach ($pendingPayments as $payment): ?>
                                    <?php
                                        $tenantName = trim(
                                            (string) ($payment['tenant_first_name'] ?? '') . ' ' . (string) ($payment['tenant_last_name'] ?? '')
                                        );
                                        $propertyName = trim(
                                            (string) ($payment['property_address'] ?? '')
                                            . (! empty($payment['property_city']) ? ' · ' . (string) $payment['property_city'] : '')
                                        );
                                    ?>
                                    <li class="executive-alert-item">
                                        <div>
                                            <span class="cell-title"><?= esc($tenantName !== '' ? $tenantName : 'Inquilino') ?></span>
                                            <span class="cell-sub"><?= esc($propertyName) ?> · <?= esc($formatMoney((string) $payment['amount'])) ?></span>
                                        </div>
                                        <a class="link-button" href="<?= esc(site_url('admin/pagos/' . (int) $payment['payment_id'])) ?>">
                                            Revisar
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                            <?php if ($pendingPaymentCount > count($pendingPayments)): ?>
                                <a class="link-button executive-alert-more" href="<?= esc(site_url('admin/pagos')) ?>">
                                    Ver todos los pagos pendientes
                                </a>
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="empty-state executive-empty-state">
                                <p class="empty-state-title">Sin pagos pendientes</p>
                                <p>No hay comprobantes que requieran revisión.</p>
                            </div>
                        <?php endif; ?>
                    </section>
                </div>

                <section class="table-card" id="overdue-tenants" aria-labelledby="overdue-tenants-heading">
                    <div class="section-header">
                        <div>
                            <h2 id="overdue-tenants-heading" class="section-title">Inquilinos en mora</h2>
                            <p class="section-subtitle">
                                Cuotas vencidas ordenadas por antigüedad · <?= esc((string) $morosity['overdue_tenants']) ?>
                                <?= (int) $morosity['overdue_tenants'] === 1 ? 'inquilino' : 'inquilinos' ?> en mora
                            </p>
                        </div>
                        <span class="badge-pill badge-notification-warning">
                            <?= esc($formatMoney((string) $morosity['amount'])) ?> vencido
                        </span>
                    </div>

                    <?php if ($overdueInstallments !== []): ?>
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Inquilino</th>
                                        <th scope="col">Inmueble</th>
                                        <th scope="col">Período</th>
                                        <th scope="col">Atraso</th>
                                        <th scope="col">Saldo vencido</th>
                                        <th scope="col"><span class="sr-only">Acción</span></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($overdueInstallments as $installment): ?>
                                        <?php
                                            $tenantName = trim(
                                                (string) ($installment['tenant_first_name'] ?? '') . ' ' . (string) ($installment['tenant_last_name'] ?? '')
                                            );
                                            $propertyName = trim(
                                                (string) ($installment['property_address'] ?? '')
                                                . (! empty($installment['property_city']) ? ' · ' . (string) $installment['property_city'] : '')
                                            );
                                        ?>
                                        <tr>
                                            <td><span class="cell-title"><?= esc($tenantName !== '' ? $tenantName : 'Inquilino') ?></span></td>
                                            <td><?= esc($propertyName) ?></td>
                                            <td><?= esc(\App\Models\InstallmentModel::labelForPeriod((string) $installment['period'])) ?></td>
                                            <td><?= esc((string) $installment['days_late']) ?> días</td>
                                            <td><?= esc($formatMoney((string) $installment['total_amount'])) ?></td>
                                            <td>
                                                <a class="link-button" href="<?= esc(site_url('admin/cuotas/' . (int) $installment['installment_id'])) ?>">
                                                    Ver cuota
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <p class="empty-state-title">Sin cuotas vencidas</p>
                            <p>No hay inquilinos con cuotas vencidas para mostrar.</p>
                        </div>
                    <?php endif; ?>
                </section>
            </section>
<?php $this->endSection() ?>
