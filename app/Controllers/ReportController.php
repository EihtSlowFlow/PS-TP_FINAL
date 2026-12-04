<?php

namespace App\Controllers;

use App\Models\InstallmentModel;
use App\Models\PaymentModel;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use DateTimeImmutable;
use Dompdf\Dompdf;
use Dompdf\Options;
use RuntimeException;

/**
 * Operational reports for administrators and employees (HU-27).
 */
class ReportController extends BaseController
{
    public const PDF_UNAVAILABLE_MESSAGE = 'La descarga en PDF no está disponible en este servidor. Podés usar «Imprimir» o exportar a CSV.';

    /**
     * Delinquency report with filters and print-friendly output.
     */
    public function morosity(): string
    {
        $data = $this->morosityReportData();
        if ($data['filterError'] !== null) {
            $this->response->setStatusCode(400);
        }

        return view('admin/reports/morosity', array_merge(
            $this->panelContext('Reporte de morosidad', 'Reportes / Morosidad', 'reportes'),
            $data
        ));
    }

    /**
     * Approved collections report with filters and print-friendly output.
     */
    public function collections(): string
    {
        $data = $this->collectionsReportData();
        if ($data['filterError'] !== null) {
            $this->response->setStatusCode(400);
        }

        return view('admin/reports/collections', array_merge(
            $this->panelContext('Reporte de recaudación', 'Reportes / Recaudación', 'reportes'),
            $data
        ));
    }

    /**
     * Exports the filtered delinquency report as CSV.
     */
    public function exportMorosity(): ResponseInterface
    {
        $data = $this->morosityReportData();
        if ($data['filterError'] !== null) {
            return $this->invalidFilterResponse($data['filterError']);
        }

        $rows = [];
        foreach ($data['report']['items'] as $item) {
            $rows[] = [
                trim($item['tenant_first_name'] . ' ' . $item['tenant_last_name']),
                $item['tenant_phone'],
                trim($item['property_address'] . ', ' . $item['property_city']),
                (string) $item['installment_count'],
                $item['base_total'],
                $item['late_fee_total'],
                $item['total'],
                (string) $item['max_days_late'],
            ];
        }

        $rows[] = [
            'Totales',
            '',
            '',
            (string) $data['report']['installment_count'],
            $data['report']['base_total'],
            $data['report']['late_fee_total'],
            $data['report']['total'],
            '',
        ];

        return $this->csvResponse('reporte-morosidad.csv', [
            'Inquilino',
            'Teléfono',
            'Inmueble',
            'Cuotas impagas',
            'Base',
            'Recargos',
            'Total adeudado',
            'Días de atraso máximo',
        ], $rows);
    }

    /**
     * Exports the filtered approved collections report as CSV.
     */
    public function exportCollections(): ResponseInterface
    {
        $data = $this->collectionsReportData();
        if ($data['filterError'] !== null) {
            return $this->invalidFilterResponse($data['filterError']);
        }

        $rows = [];
        foreach ($data['report']['items'] as $item) {
            $rows[] = [
                $this->formatDate((string) $item['paid_on']),
                trim($item['tenant_first_name'] . ' ' . $item['tenant_last_name']),
                trim($item['property_address'] . ', ' . $item['property_city']),
                InstallmentModel::labelForPeriod((string) $item['period']),
                PaymentModel::labelForMethod((string) $item['method']),
                (string) ($item['reference_number'] ?? ''),
                (string) $item['amount'],
            ];
        }

        $rows[] = ['Total', '', '', '', '', '', $data['report']['total']];

        return $this->csvResponse('reporte-recaudacion.csv', [
            'Fecha de pago',
            'Inquilino',
            'Inmueble',
            'Período abonado',
            'Medio de pago',
            'N.º de operación',
            'Monto',
        ], $rows);
    }

    /**
     * Downloads a print-ready PDF of the filtered delinquency report.
     */
    public function exportMorosityPdf(): ResponseInterface
    {
        $data = $this->morosityReportData();
        if ($data['filterError'] !== null) {
            return $this->invalidFilterResponse($data['filterError']);
        }

        if (! $this->pdfEngineAvailable()) {
            return $this->pdfUnavailableResponse('admin/reportes/morosidad', $data['filters']);
        }

        return $this->pdfResponse('reporte-morosidad.pdf', view('admin/reports/pdf', array_merge(
            $data,
            [
                'reportType' => 'morosity',
                'userName' => (string) session()->get('user_name', 'Usuario'),
            ]
        )));
    }

    /**
     * Downloads a print-ready PDF of the filtered approved collections report.
     */
    public function exportCollectionsPdf(): ResponseInterface
    {
        $data = $this->collectionsReportData();
        if ($data['filterError'] !== null) {
            return $this->invalidFilterResponse($data['filterError']);
        }

        if (! $this->pdfEngineAvailable()) {
            return $this->pdfUnavailableResponse('admin/reportes/recaudacion', $data['filters']);
        }

        return $this->pdfResponse('reporte-recaudacion.pdf', view('admin/reports/pdf', array_merge(
            $data,
            [
                'reportType' => 'collections',
                'userName' => (string) session()->get('user_name', 'Usuario'),
            ]
        )));
    }

    /**
     * @return array{
     *     filters: array{from: string, to: string, days: string},
     *     filterError: string|null,
     *     today: string,
     *     report: array<string, mixed>,
     *     minimumDaysOptions: array<string, string>
     * }
     */
    private function morosityReportData(): array
    {
        [$filters, $filterError] = $this->queryFilters(['from', 'to', 'days']);
        $today = InstallmentModel::today();
        $report = [
            'items' => [],
            'tenant_count' => 0,
            'installment_count' => 0,
            'base_total' => '0.00',
            'late_fee_total' => '0.00',
            'total' => '0.00',
        ];

        if ($filterError === null) {
            $filterError = $this->validateDateRange($filters['from'], $filters['to']);
        }

        if ($filterError === null && ! in_array($filters['days'], ['', '15', '30', '60'], true)) {
            $filterError = 'El filtro de días de atraso no es válido.';
        }

        if ($filterError === null) {
            $report = model(InstallmentModel::class)->findMorosityReport(
                $filters['from'] !== '' ? $filters['from'] : null,
                $filters['to'] !== '' ? $filters['to'] : null,
                (int) ($filters['days'] !== '' ? $filters['days'] : 0),
                $today
            );
        }

        return [
            'filters' => $filters,
            'filterError' => $filterError,
            'today' => $today,
            'report' => $report,
            'minimumDaysOptions' => [
                '' => 'Cualquiera',
                '15' => '+15 días',
                '30' => '+30 días',
                '60' => '+60 días',
            ],
        ];
    }

    /**
     * @return array{
     *     filters: array{from: string, to: string, method: string},
     *     filterError: string|null,
     *     today: string,
     *     report: array<string, mixed>,
     *     paymentMethods: array<string, string>
     * }
     */
    private function collectionsReportData(): array
    {
        [$filters, $filterError] = $this->queryFilters(['from', 'to', 'method']);
        $today = InstallmentModel::today();

        if ($filters['from'] === '' && $filters['to'] === '') {
            $currentMonth = substr($today, 0, 7);
            $filters['from'] = (new DateTimeImmutable($currentMonth . '-01'))
                ->modify('-1 month')
                ->format('Y-m');
            $filters['to'] = $currentMonth;
        }

        if ($filterError === null) {
            $filterError = $this->validateMonthRange($filters['from'], $filters['to']);
        }

        if (
            $filterError === null
            && $filters['method'] !== ''
            && ! array_key_exists($filters['method'], PaymentModel::METHODS)
        ) {
            $filterError = 'El medio de pago seleccionado no es válido.';
        }

        $report = [
            'items' => [],
            'payment_count' => 0,
            'total' => '0.00',
            'period_totals' => [],
        ];

        if ($filterError === null) {
            $report = model(PaymentModel::class)->findApprovedCollectionsForReport(
                $filters['from'] !== '' ? $filters['from'] : null,
                $filters['to'] !== '' ? $filters['to'] : null,
                $filters['method'] !== '' ? $filters['method'] : null
            );
        }

        return [
            'filters' => $filters,
            'filterError' => $filterError,
            'today' => $today,
            'report' => $report,
            'paymentMethods' => PaymentModel::METHODS,
        ];
    }

    /**
     * @param list<string> $names
     * @return array{0: array<string, string>, 1: string|null}
     */
    private function queryFilters(array $names): array
    {
        $filters = [];
        foreach ($names as $name) {
            $value = $this->request->getGet($name);
            if ($value !== null && ! is_string($value) && ! is_int($value)) {
                return [array_fill_keys($names, ''), 'Uno de los filtros enviados no es válido.'];
            }
            $filters[$name] = trim((string) ($value ?? ''));
        }

        return [$filters, null];
    }

    private function validateDateRange(string $from, string $to): ?string
    {
        foreach (['desde' => $from, 'hasta' => $to] as $label => $date) {
            if ($date !== '' && ! $this->isValidDate($date)) {
                return 'La fecha ' . $label . ' debe ser una fecha válida.';
            }
        }

        if ($from !== '' && $to !== '' && $from > $to) {
            return 'La fecha desde no puede ser posterior a la fecha hasta.';
        }

        return null;
    }

    private function validateMonthRange(string $from, string $to): ?string
    {
        foreach (['desde' => $from, 'hasta' => $to] as $label => $month) {
            if ($month !== '' && ! $this->isValidMonth($month)) {
                return 'El período ' . $label . ' debe ser un mes válido.';
            }
        }

        if ($from !== '' && $to !== '' && $from > $to) {
            return 'El período desde no puede ser posterior al período hasta.';
        }

        return null;
    }

    private function isValidDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }

    private function isValidMonth(string $value): bool
    {
        return preg_match('/^(?:19|20|21)[0-9]{2}-(0[1-9]|1[0-2])$/D', $value) === 1;
    }

    /**
     * @param list<string> $headers
     * @param list<list<string>> $rows
     */
    private function csvResponse(string $filename, array $headers, array $rows): ResponseInterface
    {
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new RuntimeException('Could not create the report export stream.');
        }

        foreach (array_merge([$headers], $rows) as $row) {
            $safeRow = array_map(fn (string $cell): string => $this->safeCsvCell($cell), $row);
            if (fputcsv($stream, $safeRow, ';', '"', '\\') === false) {
                fclose($stream);
                throw new RuntimeException('Could not write the report export.');
            }
        }

        rewind($stream);
        $contents = stream_get_contents($stream);
        fclose($stream);
        if ($contents === false) {
            throw new RuntimeException('Could not read the generated report export.');
        }

        return $this->response
            ->setStatusCode(200)
            ->setHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setBody("\xEF\xBB\xBF" . $contents);
    }

    /**
     * Dompdf comes from Composer (`vendor/`). Without it the PDF export must not end in an HTTP 500.
     */
    private function pdfEngineAvailable(): bool
    {
        return class_exists(Dompdf::class);
    }

    /**
     * Sends the user back to the same filtered report with an explanation, and logs the missing dependency.
     *
     * @param array<string, string> $filters
     */
    private function pdfUnavailableResponse(string $reportPath, array $filters): RedirectResponse
    {
        log_message('error', 'PDF export unavailable: dompdf/dompdf is not installed. Run "composer install".');

        $query = http_build_query(array_filter($filters, static fn (string $value): bool => $value !== ''));

        return redirect()->to(site_url($reportPath) . ($query !== '' ? '?' . $query : ''))
            ->with('error', self::PDF_UNAVAILABLE_MESSAGE);
    }

    private function pdfResponse(string $filename, string $html): ResponseInterface
    {
        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);

        $pdf = new Dompdf($options);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4', 'landscape');
        $pdf->render();
        $contents = $pdf->output();

        if (! str_starts_with($contents, '%PDF-')) {
            throw new RuntimeException('The report PDF could not be generated.');
        }

        return $this->response
            ->setStatusCode(200)
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->setHeader('Content-Length', (string) strlen($contents))
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody($contents);
    }

    private function safeCsvCell(string $value): string
    {
        return preg_match('/^[\t\r\n ]*[=+\-@]/', $value) === 1 ? "'" . $value : $value;
    }

    private function invalidFilterResponse(string $message): ResponseInterface
    {
        return $this->response
            ->setStatusCode(400)
            ->setHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->setBody($message);
    }

    private function formatDate(string $date): string
    {
        $timestamp = strtotime($date);

        return $timestamp === false ? $date : date('d/m/Y', $timestamp);
    }
}
