<?php
/**
 * Owner summary dashboard (HU-26).
 *
 * @var string $ownerFirstName
 * @var array{total: int, available: int, rented: int, other: int} $propertyCounts
 * @var list<array<string, mixed>> $ownerProperties
 * @var array{count: int, amount: string} $transferredLastYear
 * @var array{count: int, amount: string} $pendingTransfers
 * @var list<array<string, mixed>> $recentSettlements
 * @var string $today
 */
use App\Models\InstallmentModel;
use App\Models\PropertyModel;
use App\Models\SettlementModel;

$formatMoney = static function (string $amount): string {
    $value = (float) $amount;

    return '$ ' . number_format($value, fmod($value, 1.0) === 0.0 ? 0 : 2, ',', '.');
};
$formatDate = static function (?string $date): string {
    if ($date === null || $date === '') {
        return '—';
    }

    $timestamp = strtotime($date);

    return $timestamp === false ? $date : date('d/m/Y', $timestamp);
};
$rentedPercentage = $propertyCounts['total'] > 0
    ? (int) round(($propertyCounts['rented'] * 100) / $propertyCounts['total'])
    : 0;
$availablePercentage = $propertyCounts['total'] > 0
    ? (int) round(($propertyCounts['available'] * 100) / $propertyCounts['total'])
    : 0;

$this->extend('layouts/panel');
?>
<?php $this->section('content') ?>
            <?= $this->include('partials/payout_account_missing_alert') ?>
            <?= $this->include('partials/expiring_contracts_alert') ?>

            <section class="owner-dashboard" aria-labelledby="owner-dashboard-heading">
                <div class="page-header">
                    <div>
                        <h1 id="owner-dashboard-heading" class="panel-title">Hola, <?= esc($ownerFirstName) ?></h1>
                        <p class="panel-subtitle">Resumen de tus propiedades y liquidaciones.</p>
                    </div>
                    <span class="badge-pill badge-neutral">Actualizado al <?= esc(date('d/m/Y', strtotime($today))) ?></span>
                </div>

                <div class="kpi-grid owner-dashboard-kpis" role="group" aria-label="Resumen de tu actividad">
                    <article class="kpi-card" id="owner-kpi-properties">
                        <div>
                            <span class="kpi-label">Inmuebles registrados</span>
                            <strong class="kpi-value"><?= esc((string) $propertyCounts['total']) ?></strong>
                            <span class="kpi-note kpi-note-primary">
                                <?= esc((string) $propertyCounts['other']) ?> con otros estados
                            </span>
                        </div>
                    </article>

                    <article class="kpi-card owner-kpi-property-status" id="owner-kpi-occupancy">
                        <div>
                            <span class="kpi-label">Alquilados / disponibles</span>
                            <div class="owner-property-status-counts">
                                <span><strong><?= esc((string) $propertyCounts['rented']) ?></strong> alquilados</span>
                                <span><strong><?= esc((string) $propertyCounts['available']) ?></strong> disponibles</span>
                            </div>
                            <div class="owner-property-status-bar"
                                 role="img"
                                 aria-label="<?= esc((string) $propertyCounts['rented']) ?> alquilados y <?= esc((string) $propertyCounts['available']) ?> disponibles">
                                <span class="owner-property-status-rented" aria-hidden="true" style="width: <?= esc((string) $rentedPercentage) ?>%"></span>
                                <span class="owner-property-status-available" aria-hidden="true" style="width: <?= esc((string) $availablePercentage) ?>%"></span>
                            </div>
                        </div>
                    </article>

                    <article class="kpi-card" id="owner-kpi-transferred">
                        <div>
                            <span class="kpi-label">Acreditado en los últimos 12 meses</span>
                            <strong class="kpi-value"><?= esc($formatMoney((string) $transferredLastYear['amount'])) ?></strong>
                            <span class="kpi-note kpi-note-success">
                                <?= esc((string) $transferredLastYear['count']) ?>
                                <?= (int) $transferredLastYear['count'] === 1 ? 'liquidación transferida' : 'liquidaciones transferidas' ?>
                            </span>
                        </div>
                    </article>

                    <article class="kpi-card" id="owner-kpi-pending">
                        <div>
                            <span class="kpi-label">Pendiente de transferir</span>
                            <strong class="kpi-value"><?= esc($formatMoney((string) $pendingTransfers['amount'])) ?></strong>
                            <span class="kpi-note kpi-note-info">
                                <?= esc((string) $pendingTransfers['count']) ?>
                                <?= (int) $pendingTransfers['count'] === 1 ? 'liquidación en proceso' : 'liquidaciones en proceso' ?>
                            </span>
                        </div>
                    </article>
                </div>

                <section class="panel-card owner-dashboard-section" id="owner-properties" aria-labelledby="owner-properties-heading">
                    <div class="section-header owner-dashboard-section-header">
                        <div>
                            <h2 id="owner-properties-heading" class="section-title">Mis inmuebles</h2>
                            <p class="section-subtitle">Tus propiedades activas y su situación actual.</p>
                        </div>
                        <a class="link-button" href="<?= esc(site_url('propietario/inmuebles')) ?>">Ver todos</a>
                    </div>

                    <?php if ($ownerProperties === []): ?>
                        <div class="empty-state" id="owner-properties-empty">
                            <p class="empty-state-title">Todavía no tenés inmuebles registrados</p>
                            <p>Cuando agregues una propiedad, vas a poder consultar acá su estado.</p>
                        </div>
                    <?php else: ?>
                        <ul class="owner-property-list">
                            <?php foreach ($ownerProperties as $property): ?>
                                <?php
                                    $approvalStatus = (string) $property['approval_status'];
                                    $propertyStatus = (string) $property['status'];
                                    $propertyLabel = $approvalStatus !== PropertyModel::APPROVAL_APPROVED
                                        ? PropertyModel::labelForApproval($approvalStatus, true)
                                        : PropertyModel::labelForStatus($propertyStatus);
                                    $propertyBadgeClass = match ($approvalStatus) {
                                        PropertyModel::APPROVAL_PENDING => 'badge-role-employee',
                                        PropertyModel::APPROVAL_REJECTED => 'badge-danger',
                                        default => match ($propertyStatus) {
                                            PropertyModel::STATUS_RENTED => 'badge-role-owner',
                                            PropertyModel::STATUS_AVAILABLE => 'badge-status-active',
                                            PropertyModel::STATUS_MAINTENANCE => 'badge-notification-warning',
                                            default => 'badge-neutral',
                                        },
                                    };
                                    $tenantName = trim(
                                        (string) ($property['tenant_first_name'] ?? '') . ' ' . (string) ($property['tenant_last_name'] ?? '')
                                    );
                                    $propertyDetail = PropertyModel::labelForType((string) $property['type']);
                                    if ($property['rooms'] !== null && $property['rooms'] !== '') {
                                        $propertyDetail .= ' · ' . (string) $property['rooms'] . ' ambientes';
                                    }
                                ?>
                                <li class="owner-property-item">
                                    <div class="owner-property-copy">
                                        <div class="owner-property-title-row">
                                            <strong class="cell-title"><?= esc((string) $property['address']) ?></strong>
                                            <span class="badge-pill <?= esc($propertyBadgeClass) ?>"><?= esc($propertyLabel) ?></span>
                                        </div>
                                        <span class="cell-sub">
                                            <?= esc((string) $property['city']) ?> · <?= esc($propertyDetail) ?>
                                        </span>
                                        <?php if ($tenantName !== ''): ?>
                                            <span class="cell-sub">Inquilino: <?= esc($tenantName) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (! empty($property['contract_id'])): ?>
                                        <a class="link-button" href="<?= esc(site_url('propietario/contratos/' . (int) $property['contract_id'])) ?>">
                                            Ver contrato
                                        </a>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>

                <section class="panel-card table-card owner-dashboard-section" id="owner-recent-settlements" aria-labelledby="owner-recent-settlements-heading">
                    <div class="section-header owner-dashboard-section-header">
                        <div>
                            <h2 id="owner-recent-settlements-heading" class="section-title">Últimas liquidaciones</h2>
                            <p class="section-subtitle">Los períodos más recientes de tus propiedades.</p>
                        </div>
                        <a class="link-button" href="<?= esc(site_url('propietario/liquidaciones')) ?>">Ver todas</a>
                    </div>

                    <div class="table-responsive">
                        <table class="data-table" id="owner-recent-settlements-table">
                            <thead>
                                <tr>
                                    <th scope="col">Período</th>
                                    <th scope="col">Inmueble</th>
                                    <th scope="col">Neto</th>
                                    <th scope="col">Estado</th>
                                    <th scope="col">Acreditación</th>
                                    <th scope="col"><span class="sr-only">Recibo</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($recentSettlements === []): ?>
                                    <tr>
                                        <td colspan="6" class="empty-table-cell" id="owner-settlements-empty">
                                            Todavía no tenés liquidaciones generadas.
                                        </td>
                                    </tr>
                                <?php endif; ?>

                                <?php foreach ($recentSettlements as $settlement): ?>
                                    <?php $settlementId = (int) $settlement['settlement_id']; ?>
                                    <tr data-owner-settlement-id="<?= esc((string) $settlementId) ?>">
                                        <td><?= esc(InstallmentModel::labelForPeriod((string) $settlement['period'])) ?></td>
                                        <td>
                                            <span class="cell-title"><?= esc((string) $settlement['property_address']) ?></span>
                                            <span class="cell-sub"><?= esc((string) $settlement['property_city']) ?></span>
                                        </td>
                                        <td class="mono-cell nowrap-cell"><strong><?= esc($formatMoney((string) $settlement['net_amount'])) ?></strong></td>
                                        <td>
                                            <span class="badge-pill badge-settlement-<?= esc((string) $settlement['status']) ?>">
                                                <?= esc(SettlementModel::labelForStatus((string) $settlement['status'])) ?>
                                            </span>
                                        </td>
                                        <td class="nowrap-cell"><?= esc($formatDate($settlement['transferred_at'] !== null ? (string) $settlement['transferred_at'] : null)) ?></td>
                                        <td class="nowrap-cell">
                                            <?php if ((string) $settlement['status'] === SettlementModel::STATUS_TRANSFERRED): ?>
                                                <a class="link-button" href="<?= esc(site_url('propietario/liquidaciones/' . $settlementId . '/recibo')) ?>">
                                                    Ver recibo
                                                </a>
                                            <?php else: ?>
                                                <span class="cell-note">Al transferirse</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </section>
<?php $this->endSection() ?>
