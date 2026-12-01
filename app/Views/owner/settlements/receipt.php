<?php
/**
 * Printable receipt of a transferred settlement (screen PRO-04b, HU-21 Scenario 2). A standalone page meant for
 * printing or saving as PDF from the browser: plain white sheet, no textures nor gradients.
 *
 * @var array<string, mixed>       $settlement   See SettlementModel::findDetail()
 * @var list<array<string, mixed>> $installments See SettlementModel::findSettledInstallments()
 * @var string                     $issuedOn     Today's date ("YYYY-MM-DD")
 */
use App\Models\ContractModel;
use App\Models\InstallmentModel;
use App\Models\PropertyModel;
use App\Models\SettlementModel;

$formatMoney = static function (mixed $amount): string {
    $value = (float) $amount;

    return '$ ' . number_format($value, 2, ',', '.');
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
$receiptCode  = sprintf('LQ-%06d', $settlementId);
$periodLabel  = InstallmentModel::labelForPeriod((string) $settlement['period']);
$ownerName    = trim((string) $settlement['owner_first_name'] . ' ' . (string) $settlement['owner_last_name']);
$tenantName   = trim((string) $settlement['tenant_first_name'] . ' ' . (string) $settlement['tenant_last_name']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recibo de liquidación <?= esc($receiptCode) ?> - InmoGestión 2026</title>
    <link rel="stylesheet" href="<?= esc(base_url('css/tokens.css')) ?>">
    <link rel="stylesheet" href="<?= esc(base_url('css/receipt.css')) ?>">
    <script src="<?= esc(base_url('js/receipt.js')) ?>" defer></script>
</head>
<body class="receipt-page">
    <nav class="receipt-toolbar no-print" aria-label="Acciones del recibo">
        <a href="<?= esc(site_url('propietario/liquidaciones')) ?>" class="receipt-back">← Volver a mis liquidaciones</a>
        <button type="button" class="receipt-print-btn" id="btn-print-receipt">Imprimir o guardar como PDF</button>
    </nav>

    <main class="receipt-sheet" id="settlement-receipt" data-settlement-id="<?= esc((string) $settlementId) ?>">
        <header class="receipt-header">
            <div>
                <p class="receipt-brand">InmoGestión</p>
                <p class="receipt-muted">Administración de alquileres</p>
            </div>
            <div class="receipt-header-right">
                <span class="receipt-status"><?= esc(SettlementModel::labelForStatus((string) $settlement['status'])) ?></span>
                <p class="receipt-code">Recibo <?= esc($receiptCode) ?></p>
                <p class="receipt-muted">Emitido el <?= esc($formatDate($issuedOn)) ?></p>
            </div>
        </header>

        <h1 class="receipt-title">Comprobante de liquidación · <?= esc($periodLabel) ?></h1>

        <section class="receipt-columns" aria-label="Datos de la liquidación">
            <dl class="receipt-data">
                <dt>Propietario</dt>
                <dd id="receipt-owner"><?= esc($ownerName) ?> · DNI <?= esc((string) $settlement['owner_document_number']) ?></dd>
                <dt>Inmueble</dt>
                <dd id="receipt-property">
                    <?= esc((string) $settlement['property_address']) ?>, <?= esc((string) $settlement['property_city']) ?>
                    · <?= esc(PropertyModel::labelForType((string) $settlement['property_type'])) ?>
                </dd>
                <dt>Contrato</dt>
                <dd>#<?= esc((string) $settlement['contract_id']) ?> · <?= esc(ContractModel::labelForStatus((string) $settlement['contract_status'])) ?></dd>
                <dt>Inquilino</dt>
                <dd><?= esc($tenantName) ?></dd>
            </dl>
            <dl class="receipt-data">
                <dt>Período liquidado</dt>
                <dd><?= esc($periodLabel) ?></dd>
                <dt>Fecha de acreditación</dt>
                <dd id="receipt-transferred-at"><?= esc($formatDate($settlement['transferred_at'])) ?></dd>
                <dt>N.º de operación</dt>
                <dd id="receipt-operation" class="receipt-mono"><?= esc((string) $settlement['operation_number']) ?></dd>
                <dt>Liquidación</dt>
                <dd>#<?= esc((string) $settlementId) ?> · generada el <?= esc($formatDate($settlement['created_at'])) ?></dd>
            </dl>
        </section>

        <table class="receipt-table" id="receipt-breakdown">
            <thead>
                <tr>
                    <th scope="col">Concepto</th>
                    <th scope="col">Detalle</th>
                    <th scope="col" class="receipt-amount">Importe</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($installments as $installment): ?>
                    <tr>
                        <td>Alquiler cobrado · cuota <?= esc((string) $installment['number']) ?></td>
                        <td>
                            <?= esc(InstallmentModel::labelForPeriod((string) $installment['period'])) ?>
                            · cobrada el <?= esc($formatDate($installment['last_paid_on'])) ?>
                        </td>
                        <td class="receipt-amount"><?= esc($formatMoney($installment['collected_amount'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                <tr class="receipt-subtotal">
                    <td>Bruto cobrado</td>
                    <td></td>
                    <td class="receipt-amount" id="receipt-gross"><?= esc($formatMoney($settlement['gross_amount'])) ?></td>
                </tr>
                <tr>
                    <td>Comisión de administración</td>
                    <td><?= esc($formatPercentage($settlement['commission_percentage'])) ?> sobre <?= esc($formatMoney($settlement['gross_amount'])) ?></td>
                    <td class="receipt-amount" id="receipt-commission">− <?= esc($formatMoney($settlement['commission_amount'])) ?></td>
                </tr>
            </tbody>
            <tfoot>
                <tr class="receipt-total">
                    <td colspan="2">Neto transferido al propietario</td>
                    <td class="receipt-amount" id="receipt-net"><?= esc($formatMoney($settlement['net_amount'])) ?></td>
                </tr>
            </tfoot>
        </table>

        <footer class="receipt-footer">
            <p>Comprobante generado por InmoGestión a partir de los datos registrados por la administración.</p>
            <p>El neto es lo cobrado en el período menos la comisión pactada en el contrato, redondeada al centavo.</p>
        </footer>
    </main>
</body>
</html>
