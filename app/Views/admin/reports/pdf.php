<?php
/**
 * Standalone HTML source rendered to PDF by Dompdf (HU-27).
 *
 * @var string $reportType
 * @var array<string, string> $filters
 * @var string|null $filterError
 * @var string $today
 * @var array<string, mixed> $report
 * @var array<string, string> $paymentMethods
 * @var string $userName
 */
use App\Models\InstallmentModel;
use App\Models\PaymentModel;

$isMorosity = $reportType === 'morosity';
$title = $isMorosity ? 'Reporte de morosidad' : 'Reporte de recaudación';
$formatMoney = static function (string $amount): string {
    $value = (float) $amount;

    return '$ ' . number_format($value, fmod($value, 1.0) === 0.0 ? 0 : 2, ',', '.');
};
$formatDate = static function (string $date): string {
    $timestamp = strtotime($date);

    return $timestamp === false ? $date : date('d/m/Y', $timestamp);
};

if ($isMorosity) {
    $filterDescription = 'Vencimiento: '
        . ($filters['from'] !== '' ? $formatDate($filters['from']) : 'sin inicio')
        . ' a '
        . ($filters['to'] !== '' ? $formatDate($filters['to']) : 'sin fin')
        . ' · Atraso: '
        . ($filters['days'] !== '' ? '+' . $filters['days'] . ' días' : 'cualquiera');
} else {
    $filterDescription = 'Período: '
        . ($filters['from'] !== '' ? InstallmentModel::labelForPeriod($filters['from'] . '-01') : 'sin inicio')
        . ' a '
        . ($filters['to'] !== '' ? InstallmentModel::labelForPeriod($filters['to'] . '-01') : 'sin fin')
        . ' · Medio de pago: '
        . ($filters['method'] !== '' ? PaymentModel::labelForMethod($filters['method']) : 'todos');
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title><?= esc($title) ?></title>
    <style>
        @page { size: A4 landscape; margin: 12mm 14mm; }
        body { color: #2B211B; font-family: "DejaVu Sans", sans-serif; font-size: 9px; }
        .brand { border-bottom: 1px solid #D7C8B8; margin-bottom: 12px; padding-bottom: 9px; }
        .brand-mark { background: #7A4B2A; color: #FFFFFF; display: inline-block; font-size: 10px; font-weight: bold; margin-right: 7px; padding: 5px 6px; }
        .brand-name { color: #3B2A20; font-size: 12px; font-weight: bold; }
        h1 { font-size: 18px; margin: 10px 0 5px; }
        .meta { color: #5D5148; line-height: 1.5; margin: 0; }
        .summary { border-collapse: separate; border-spacing: 8px 0; margin: 12px -8px; width: 100%; }
        .summary td { background: #F5EFE6; border: 1px solid #E4D9C9; padding: 8px; width: 33.33%; }
        .summary-label { color: #6B5E52; display: block; font-size: 8px; }
        .summary-value { color: #3B2A20; display: block; font-size: 14px; font-weight: bold; margin-top: 3px; }
        table.data { border-collapse: collapse; table-layout: fixed; width: 100%; }
        .data th { background: #3B2A20; color: #FFFFFF; font-size: 7px; padding: 6px 4px; text-align: left; }
        .data td { border-bottom: 1px solid #D7C8B8; font-size: 7px; padding: 5px 4px; vertical-align: top; word-wrap: break-word; }
        .data tbody tr:nth-child(even) { background: #F8F5F0; }
        .data tfoot th { background: #EEE5D9; color: #2B211B; }
        .empty { border: 1px solid #D7C8B8; margin-top: 14px; padding: 14px; text-align: center; }
        .subtotals { margin-top: 12px; }
        .subtotals td { background: #F5EFE6; border: 1px solid #E4D9C9; padding: 7px; }
        .footer { border-top: 1px solid #D7C8B8; color: #6B5E52; font-size: 8px; margin-top: 16px; padding-top: 7px; }
    </style>
</head>
<body>
    <header class="brand">
        <span class="brand-mark">IG</span><span class="brand-name">InmoGestión 2026</span>
        <h1><?= esc($title) ?></h1>
        <p class="meta">Fecha de emisión: <?= esc($formatDate($today)) ?></p>
        <p class="meta">Filtros aplicados: <?= esc($filterDescription) ?></p>
    </header>

    <?php if ($filterError !== null): ?>
        <p class="empty"><?= esc($filterError) ?></p>
    <?php elseif ($isMorosity): ?>
        <table class="summary" aria-label="Resumen de morosidad">
            <tr>
                <td><span class="summary-label">Total adeudado</span><span class="summary-value"><?= esc($formatMoney((string) $report['total'])) ?></span></td>
                <td><span class="summary-label">Inquilinos en mora</span><span class="summary-value"><?= esc((string) $report['tenant_count']) ?></span></td>
                <td><span class="summary-label">Cuotas impagas</span><span class="summary-value"><?= esc((string) $report['installment_count']) ?></span></td>
            </tr>
        </table>

        <?php if ($report['items'] === []): ?>
            <p class="empty">No hay cuotas vencidas para los filtros aplicados.</p>
        <?php else: ?>
            <table class="data" aria-label="Reporte de morosidad">
                <thead>
                    <tr>
                        <th>Inquilino</th><th>Teléfono</th><th>Inmueble</th><th>Cuotas impagas</th>
                        <th>Base</th><th>Recargos</th><th>Total adeudado</th><th>Días de atraso máximo</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($report['items'] as $item): ?>
                        <tr>
                            <td><?= esc(trim($item['tenant_first_name'] . ' ' . $item['tenant_last_name'])) ?></td>
                            <td><?= esc($item['tenant_phone'] !== '' ? $item['tenant_phone'] : 'No informado') ?></td>
                            <td><?= esc($item['property_address'] . ', ' . $item['property_city']) ?></td>
                            <td><?= esc((string) $item['installment_count']) ?></td>
                            <td><?= esc($formatMoney((string) $item['base_total'])) ?></td>
                            <td><?= esc($formatMoney((string) $item['late_fee_total'])) ?></td>
                            <td><?= esc($formatMoney((string) $item['total'])) ?></td>
                            <td><?= esc((string) $item['max_days_late']) ?> días</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="3">Totales</th><th><?= esc((string) $report['installment_count']) ?></th>
                        <th><?= esc($formatMoney((string) $report['base_total'])) ?></th>
                        <th><?= esc($formatMoney((string) $report['late_fee_total'])) ?></th>
                        <th><?= esc($formatMoney((string) $report['total'])) ?></th><th></th>
                    </tr>
                </tfoot>
            </table>
        <?php endif; ?>
    <?php else: ?>
        <table class="summary" aria-label="Resumen de recaudación">
            <tr>
                <td><span class="summary-label">Total recaudado</span><span class="summary-value"><?= esc($formatMoney((string) $report['total'])) ?></span></td>
                <td><span class="summary-label">Pagos aprobados</span><span class="summary-value"><?= esc((string) $report['payment_count']) ?></span></td>
            </tr>
        </table>

        <?php if ($report['items'] === []): ?>
            <p class="empty">No hay pagos aprobados para los filtros aplicados.</p>
        <?php else: ?>
            <table class="data" aria-label="Reporte de recaudación">
                <thead>
                    <tr>
                        <th>Fecha de pago</th><th>Inquilino</th><th>Inmueble</th><th>Período abonado</th>
                        <th>Medio</th><th>N.º de operación</th><th>Monto</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($report['items'] as $item): ?>
                        <tr>
                            <td><?= esc($formatDate((string) $item['paid_on'])) ?></td>
                            <td><?= esc(trim($item['tenant_first_name'] . ' ' . $item['tenant_last_name'])) ?></td>
                            <td><?= esc($item['property_address'] . ', ' . $item['property_city']) ?></td>
                            <td><?= esc(InstallmentModel::labelForPeriod((string) $item['period'])) ?></td>
                            <td><?= esc(PaymentModel::labelForMethod((string) $item['method'])) ?></td>
                            <td><?= esc((string) ($item['reference_number'] ?? '—')) ?></td>
                            <td><?= esc($formatMoney((string) $item['amount'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr><th colspan="6">Total</th><th><?= esc($formatMoney((string) $report['total'])) ?></th></tr>
                </tfoot>
            </table>

            <table class="subtotals" aria-label="Subtotales por mes de cobro">
                <tbody>
                    <tr>
                        <?php foreach ($report['period_totals'] as $periodTotal): ?>
                            <td><?= esc($periodTotal['label']) ?> · <?= esc($formatMoney($periodTotal['amount'])) ?></td>
                        <?php endforeach; ?>
                    </tr>
                </tbody>
            </table>
        <?php endif; ?>
    <?php endif; ?>

    <footer class="footer">Generado por <?= esc($userName) ?> · InmoGestión 2026</footer>
</body>
</html>
