<?php
/**
 * Detail of one settlement and record of its transfer to the owner (screen ADM-14b, HU-20).
 *
 * @var array<string, mixed>       $settlement   See SettlementModel::findDetail()
 * @var list<array<string, mixed>> $installments See SettlementModel::findSettledInstallments()
 * @var string                     $today        Today's date ("YYYY-MM-DD")
 * @var array<string, string>      $errors       Errors of the transfer form, per field
 */
use App\Models\ContractModel;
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

$settlementId = (int) $settlement['id'];
$status       = (string) $settlement['status'];
$isPending    = $status === SettlementModel::STATUS_PENDING_TRANSFER;
$periodLabel  = InstallmentModel::labelForPeriod((string) $settlement['period']);
$ownerName    = trim((string) $settlement['owner_first_name'] . ' ' . (string) $settlement['owner_last_name']);
$tenantName   = trim((string) $settlement['tenant_first_name'] . ' ' . (string) $settlement['tenant_last_name']);
$generatedOn  = ! empty($settlement['created_at']) ? substr((string) $settlement['created_at'], 0, 10) : null;
// HU-35: where to transfer. A missing account is only a warning; it does not block the transfer.
$hasPayoutAccount = ! empty($settlement['payout_cbu']);

$this->extend('layouts/panel');
?>
<?php $this->section('content') ?>
            <div class="form-back-row">
                <a href="<?= esc(site_url('admin/liquidaciones')) ?>" class="back-link">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="19" y1="12" x2="5" y2="12"/>
                        <polyline points="12 19 5 12 12 5"/>
                    </svg>
                    <span>Volver al listado de liquidaciones</span>
                </a>
            </div>

            <section class="panel-card form-banner-card">
                <div class="form-banner-heading">
                    <div class="page-heading-row">
                        <h1 class="panel-title">Liquidación #<?= esc((string) $settlementId) ?></h1>
                        <span class="badge-pill badge-settlement-<?= esc($status) ?>" id="settlement-status"><?= esc(SettlementModel::labelForStatus($status)) ?></span>
                    </div>
                    <p class="panel-subtitle">
                        <?= esc($periodLabel) ?> · <?= esc($ownerName) ?> ·
                        <?= esc((string) $settlement['property_address']) ?>, <?= esc((string) $settlement['property_city']) ?>
                        · Generada el <?= esc($formatDate($settlement['created_at'])) ?>.
                    </p>
                </div>
            </section>

            <div class="form-layout has-sidebar">
                <div class="form-main">
                    <section class="panel-card form-section-card" aria-labelledby="section-breakdown">
                        <div class="section-header">
                            <h2 id="section-breakdown" class="section-title">Desglose de la liquidación</h2>
                            <p class="section-subtitle">Lo cobrado del período, menos la comisión pactada en el contrato al generar la liquidación.</p>
                        </div>

                        <dl class="breakdown-list" id="settlement-breakdown">
                            <div class="breakdown-row">
                                <dt>
                                    Bruto cobrado
                                    <span class="breakdown-hint">Pagos aprobados de las cuotas del período.</span>
                                </dt>
                                <dd id="breakdown-gross"><?= esc($formatMoney($settlement['gross_amount'])) ?></dd>
                            </div>
                            <div class="breakdown-row">
                                <dt>
                                    Comisión de la inmobiliaria
                                    <span class="breakdown-hint"><?= esc($formatPercentage($settlement['commission_percentage'])) ?> sobre el bruto, redondeada al centavo.</span>
                                </dt>
                                <dd id="breakdown-commission" class="text-danger">− <?= esc($formatMoney($settlement['commission_amount'])) ?></dd>
                            </div>
                            <div class="breakdown-row breakdown-total">
                                <dt><?= $isPending ? 'Neto a transferir' : 'Neto transferido' ?></dt>
                                <dd id="breakdown-net"><?= esc($formatMoney($settlement['net_amount'])) ?></dd>
                            </div>
                        </dl>
                    </section>

                    <section class="panel-card table-card" aria-labelledby="section-installments">
                        <div class="table-card-heading">
                            <h2 id="section-installments" class="section-title">Cuotas liquidadas</h2>
                            <p class="section-subtitle">Las cuotas cobradas que incluye esta liquidación.</p>
                        </div>

                        <div class="table-responsive">
                            <table class="data-table" id="settled-installments-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Cuota</th>
                                        <th scope="col">Período</th>
                                        <th scope="col">Vencimiento</th>
                                        <th scope="col">Cobrada el</th>
                                        <th scope="col" class="text-right">Cobrado</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($installments as $installment): ?>
                                        <tr data-installment-id="<?= esc((string) $installment['id']) ?>">
                                            <td class="nowrap-cell">
                                                <a href="<?= esc(site_url('admin/cuotas/' . (int) $installment['id'])) ?>">Cuota <?= esc((string) $installment['number']) ?></a>
                                            </td>
                                            <td class="nowrap-cell"><?= esc(InstallmentModel::labelForPeriod((string) $installment['period'])) ?></td>
                                            <td class="mono-cell nowrap-cell"><?= esc($formatDate($installment['due_date'])) ?></td>
                                            <td class="mono-cell nowrap-cell"><?= esc($formatDate($installment['last_paid_on'])) ?></td>
                                            <td class="mono-cell nowrap-cell text-right"><?= esc($formatMoney($installment['collected_amount'])) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <section class="panel-card form-section-card" aria-labelledby="section-parties">
                        <div class="section-header">
                            <h2 id="section-parties" class="section-title">Contrato y partes</h2>
                            <p class="section-subtitle">A quién se le transfiere y de qué contrato sale el importe.</p>
                        </div>

                        <dl class="audit-list">
                            <div class="audit-item">
                                <dt>Propietario</dt>
                                <dd>
                                    <?= esc($ownerName) ?> · DNI <?= esc((string) $settlement['owner_document_number']) ?>
                                    <?php if (! empty($settlement['owner_deleted_at'])): ?>
                                        <span class="badge-pill badge-danger">Dado de baja</span>
                                    <?php endif; ?>
                                </dd>
                            </div>
                            <div class="audit-item">
                                <dt>Contacto del propietario</dt>
                                <dd><?= esc((string) $settlement['owner_email']) ?> · <?= esc((string) ($settlement['owner_phone'] ?? '—')) ?></dd>
                            </div>
                            <div class="audit-item">
                                <dt>Inmueble</dt>
                                <dd>
                                    <?= esc((string) $settlement['property_address']) ?>, <?= esc((string) $settlement['property_city']) ?>
                                    · <?= esc(PropertyModel::labelForType((string) $settlement['property_type'])) ?><?= $settlement['property_rooms'] !== null ? ' · ' . esc((string) $settlement['property_rooms']) . ' amb.' : '' ?>
                                </dd>
                            </div>
                            <div class="audit-item">
                                <dt>Inquilino</dt>
                                <dd><?= esc($tenantName) ?> · DNI <?= esc((string) $settlement['tenant_document_number']) ?></dd>
                            </div>
                            <div class="audit-item">
                                <dt>Contrato</dt>
                                <dd>
                                    <a href="<?= esc(site_url('admin/contratos/' . (int) $settlement['contract_id'])) ?>">#<?= esc((string) $settlement['contract_id']) ?></a>
                                    · <?= esc(ContractModel::labelForStatus((string) $settlement['contract_status'])) ?>
                                    · del <?= esc($formatDate($settlement['contract_start_date'])) ?> al <?= esc($formatDate($settlement['contract_end_date'])) ?>
                                </dd>
                            </div>
                        </dl>
                    </section>
                </div>

                <aside class="form-aside">
                    <?php if ($isPending): ?>
                        <form
                            action="<?= esc(site_url('admin/liquidaciones/' . $settlementId . '/transferencia')) ?>"
                            method="post"
                            class="panel-card form-section-card"
                            id="settlement-transfer-form"
                            data-net="<?= esc($formatMoney($settlement['net_amount'])) ?>"
                            data-owner="<?= esc($ownerName) ?>"
                            novalidate
                        >
                            <?= csrf_field() ?>

                            <div class="section-header">
                                <h2 class="section-title">Registrar transferencia</h2>
                                <p class="section-subtitle">
                                    Cargá los datos de la transferencia bancaria hecha a <strong><?= esc($ownerName) ?></strong> para cerrar la liquidación.
                                </p>
                            </div>

                            <?php if ($hasPayoutAccount): ?>
                                <dl class="payout-summary payout-summary-compact" id="settlement-payout-account" aria-label="Cuenta de cobro del propietario">
                                    <div>
                                        <dt>Banco</dt>
                                        <dd><?= esc((string) $settlement['payout_bank_name']) ?></dd>
                                    </div>
                                    <div>
                                        <dt>Titular</dt>
                                        <dd><?= esc((string) $settlement['payout_account_holder']) ?></dd>
                                    </div>
                                    <div>
                                        <dt>Alias</dt>
                                        <dd class="mono-cell"><?= esc((string) ($settlement['payout_alias'] ?? '') !== '' ? (string) $settlement['payout_alias'] : '—') ?></dd>
                                    </div>
                                    <div>
                                        <dt>CBU</dt>
                                        <dd class="mono-cell"><?= esc(OwnerPayoutAccountModel::formatCbu((string) $settlement['payout_cbu'])) ?></dd>
                                    </div>
                                </dl>
                            <?php else: ?>
                                <div class="profile-warning-notice" role="note" id="settlement-payout-missing">
                                    <strong>Sin cuenta de cobro cargada</strong>
                                    <span>El propietario todavía no cargó su cuenta bancaria en «Mi perfil». Podés registrar la transferencia igual si la acordaron por otro medio.</span>
                                </div>
                            <?php endif; ?>

                            <div class="form-field">
                                <label for="transferred_at" class="form-label">Fecha de la transferencia <span class="required-mark" aria-hidden="true">*</span></label>
                                <input type="date"
                                       id="transferred_at"
                                       name="transferred_at"
                                       required
                                       max="<?= esc($today) ?>"
                                       <?= $generatedOn !== null && $generatedOn <= $today ? 'min="' . esc($generatedOn) . '"' : '' ?>
                                       value="<?= esc((string) old('transferred_at', $today, false)) ?>"
                                       class="form-control<?= isset($errors['transferred_at']) ? ' is-invalid' : '' ?>"
                                       aria-invalid="<?= isset($errors['transferred_at']) ? 'true' : 'false' ?>"
                                       aria-describedby="transferred_at-help">
                                <span class="field-help" id="transferred_at-help">No puede ser futura (hoy es <?= esc($formatDate($today)) ?>) ni anterior a la generación de la liquidación.</span>
                                <?php if (isset($errors['transferred_at'])): ?>
                                    <p class="field-error" role="alert" id="transferred_at-error"><?= esc($errors['transferred_at']) ?></p>
                                <?php endif; ?>
                            </div>

                            <div class="form-field">
                                <label for="operation_number" class="form-label">Número de operación <span class="required-mark" aria-hidden="true">*</span></label>
                                <input type="text"
                                       id="operation_number"
                                       name="operation_number"
                                       required
                                       maxlength="<?= esc((string) SettlementModel::OPERATION_NUMBER_MAX_LENGTH) ?>"
                                       autocomplete="off"
                                       placeholder="Ej.: 0098231456 / TRF-88129"
                                       value="<?= esc((string) old('operation_number', '', false)) ?>"
                                       class="form-control<?= isset($errors['operation_number']) ? ' is-invalid' : '' ?>"
                                       aria-invalid="<?= isset($errors['operation_number']) ? 'true' : 'false' ?>"
                                       aria-describedby="operation_number-help">
                                <span class="field-help" id="operation_number-help">El identificador que informa el banco para la transferencia.</span>
                                <?php if (isset($errors['operation_number'])): ?>
                                    <p class="field-error" role="alert" id="operation_number-error"><?= esc($errors['operation_number']) ?></p>
                                <?php endif; ?>
                            </div>

                            <dl class="breakdown-list">
                                <div class="breakdown-row breakdown-total">
                                    <dt>Monto a transferir</dt>
                                    <dd><?= esc($formatMoney($settlement['net_amount'])) ?></dd>
                                </div>
                            </dl>

                            <p class="field-help">
                                La liquidación pasará a «<?= esc(SettlementModel::labelForStatus(SettlementModel::STATUS_TRANSFERRED)) ?>»,
                                dejará de contarse en el saldo pendiente y ya no se podrá modificar.
                            </p>

                            <div class="form-actions">
                                <button type="submit" class="btn btn-primary" id="btn-confirm-transfer">Confirmar transferencia</button>
                            </div>
                        </form>
                    <?php else: ?>
                        <section class="panel-card form-section-card" aria-labelledby="section-transfer" id="settlement-transfer-data">
                            <div class="section-header">
                                <h2 id="section-transfer" class="section-title">Transferencia registrada</h2>
                                <p class="section-subtitle">La liquidación está cerrada: no se puede registrar otra transferencia ni modificarla.</p>
                            </div>

                            <dl class="audit-list">
                                <div class="audit-item">
                                    <dt>Fecha de la transferencia</dt>
                                    <dd id="transfer-date"><?= esc($formatDate($settlement['transferred_at'])) ?></dd>
                                </div>
                                <div class="audit-item">
                                    <dt>Número de operación</dt>
                                    <dd class="mono-cell" id="transfer-operation"><?= esc((string) $settlement['operation_number']) ?></dd>
                                </div>
                                <div class="audit-item">
                                    <dt>Monto transferido</dt>
                                    <dd><?= esc($formatMoney($settlement['net_amount'])) ?></dd>
                                </div>
                                <div class="audit-item">
                                    <dt>Registrada el</dt>
                                    <dd><?= esc($formatDate($settlement['updated_at'])) ?></dd>
                                </div>
                            </dl>
                        </section>
                    <?php endif; ?>
                </aside>
            </div>
<?php $this->endSection() ?>

<?php $this->section('scripts') ?>
    <script src="<?= esc(base_url('js/settlements.js')) ?>"></script>
<?php $this->endSection() ?>
