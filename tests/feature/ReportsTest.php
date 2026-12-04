<?php

use App\Database\Seeds\RoleSeeder;
use App\Models\InstallmentModel;
use App\Models\PaymentModel;
use App\Filters\RoleFilter;
use CodeIgniter\I18n\Time;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\Libraries\PropertyReviewFixtures;

/**
 * Acceptance tests for the administrator reports in HU-27.
 *
 * @internal
 */
final class ReportsTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;
    use PropertyReviewFixtures;

    protected $namespace = 'App';
    protected $seed      = RoleSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
        Time::setTestNow('2026-12-01 10:00:00');
    }

    protected function tearDown(): void
    {
        Time::setTestNow();
        $_SESSION = [];
        parent::tearDown();
    }

    public function testMorosityReportAppliesDueDateAndMinimumDaysFiltersWithCurrentLateFees(): void
    {
        $adminId = $this->makeUser('admin');
        $ownerId = $this->makeUser('owner');
        $tenantId = $this->makeUser('tenant', null, 'Joaquín', 'Medina');
        $propertyId = $this->makeProperty($ownerId, ['address' => 'Mitre 845']);
        $contractId = $this->makeContract($propertyId, $tenantId, $ownerId, '0.50');
        $this->makeInstallment($contractId, 1, InstallmentModel::STATUS_OVERDUE, '2026-10-10', '100000.00');
        $this->makeInstallment($contractId, 2, InstallmentModel::STATUS_OVERDUE, '2026-11-10', '50000.00');
        $session = $this->sessionOf($adminId, 'admin');

        $page = $this->withSession($session)->get(
            'admin/reportes/morosidad?from=2026-10-01&to=2026-10-31&days=30'
        );

        $page->assertStatus(200);
        $page->assertSee('Joaquín Medina');
        $page->assertSee('2994000000');
        $page->assertSee('Mitre 845');
        $page->assertSee('$ 26.000');
        $page->assertSee('$ 126.000');
        $page->assertSee('52 días');
        $page->assertDontSee('$ 50.000');
        $page->assertSee('1', '#morosity-report-summary');
    }

    public function testCollectionsReportIncludesOnlyApprovedPaymentsAndSupportsMethodFilter(): void
    {
        $adminId = $this->makeUser('admin');
        $ownerId = $this->makeUser('owner');
        $tenantId = $this->makeUser('tenant', null, 'Valentina', 'Funes');
        $propertyId = $this->makeProperty($ownerId, ['address' => 'San Martín 322']);
        $contractId = $this->makeContract($propertyId, $tenantId, $ownerId, '0.50');
        $octoberInstallment = $this->makeInstallment($contractId, 1, InstallmentModel::STATUS_PAID, '2026-10-10', '780000.00');
        $novemberInstallment = $this->makeInstallment($contractId, 2, InstallmentModel::STATUS_PAID, '2026-11-10', '780000.00');
        $this->makePayment($octoberInstallment, $adminId, PaymentModel::STATUS_APPROVED, '2026-10-14', PaymentModel::METHOD_DEPOSIT, 'OCT-001', '420000.00');
        $this->makePayment($novemberInstallment, $adminId, PaymentModel::STATUS_APPROVED, '2026-11-05', PaymentModel::METHOD_BANK_TRANSFER, 'NOV-001', '780000.00');
        $this->makePayment($novemberInstallment, $adminId, PaymentModel::STATUS_REJECTED, '2026-11-20', PaymentModel::METHOD_BANK_TRANSFER, 'NOV-REJECTED', '50000.00');
        $session = $this->sessionOf($adminId, 'admin');

        $allMethods = $this->withSession($session)->get(
            'admin/reportes/recaudacion?from=2026-10&to=2026-11'
        );

        $allMethods->assertStatus(200);
        $allMethods->assertSee('2', '#collections-report-summary');
        $allMethods->assertSee('$ 1.200.000');
        $allMethods->assertSee('$ 780.000');
        $allMethods->assertDontSee('NOV-REJECTED');

        $_SESSION = [];
        $bankTransfers = $this->withSession($session)->get(
            'admin/reportes/recaudacion?from=2026-10&to=2026-11&method=bank_transfer'
        );
        $bankTransfers->assertStatus(200);
        $bankTransfers->assertSee('1', '#collections-report-summary');
        $bankTransfers->assertSee('$ 780.000', '#collections-report-summary');
        $bankTransfers->assertDontSee('$ 420.000');
    }

    public function testInvalidFiltersAreReported(): void
    {
        $adminSession = $this->sessionOf($this->makeUser('admin'), 'admin');
        $invalid = $this->withSession($adminSession)->get(
            'admin/reportes/morosidad?from=2026-12-31&to=2026-01-01'
        );
        $invalid->assertStatus(400);
        $invalid->assertSee('no puede ser posterior');
    }

    public function testEmployeeCanAccessBothReportsAndSeesTheMenuEntry(): void
    {
        $_SESSION = [];
        $employeeSession = $this->sessionOf($this->makeUser('employee'), 'employee');

        $morosity = $this->withSession($employeeSession)->get('admin/reportes/morosidad');
        $morosity->assertStatus(200);
        $morosity->assertSee('Reportes');
        $morosity->assertSee('Reporte de morosidad');

        $_SESSION = [];
        $collections = $this->withSession($employeeSession)->get('admin/reportes/recaudacion');
        $collections->assertStatus(200);
        $collections->assertSee('Reporte de recaudación');
    }

    public function testBothPdfReportsDownloadAValidPdfDocument(): void
    {
        $session = $this->sessionOf($this->makeUser('admin'), 'admin');

        $morosityPdf = $this->withSession($session)->get('admin/reportes/morosidad/pdf');
        $morosityPdf->assertStatus(200);
        $morosityPdf->assertHeader('Content-Type', 'application/pdf');
        $morosityPdf->assertHeader('Content-Disposition', 'attachment; filename="reporte-morosidad.pdf"');
        $this->assertStringStartsWith('%PDF-', $morosityPdf->response()->getBody());

        $_SESSION = [];
        $collectionsPdf = $this->withSession($session)->get('admin/reportes/recaudacion/pdf');
        $collectionsPdf->assertStatus(200);
        $collectionsPdf->assertHeader('Content-Type', 'application/pdf');
        $collectionsPdf->assertHeader('Content-Disposition', 'attachment; filename="reporte-recaudacion.pdf"');
        $this->assertStringStartsWith('%PDF-', $collectionsPdf->response()->getBody());
    }

    public function testOwnerAndTenantCannotAccessReports(): void
    {
        foreach ([
            'owner' => '/propietario/dashboard',
            'tenant' => '/inquilino/estado-cuenta',
        ] as $role => $target) {
            $_SESSION = [];
            $session = $this->sessionOf($this->makeUser($role), $role);
            $page = $this->withSession($session)->get('admin/reportes/morosidad');
            $page->assertRedirectTo($target);
            $this->assertSame(RoleFilter::FORBIDDEN_ROLE_MESSAGE, session()->getFlashdata('error'));
        }
    }

    private function makeContract(int $propertyId, int $tenantId, int $ownerId, string $lateFeePercentage): int
    {
        $this->db->table('contracts')->insert([
            'property_id' => $propertyId,
            'tenant_id' => $tenantId,
            'owner_id' => $ownerId,
            'start_date' => '2026-01-01',
            'end_date' => '2027-12-31',
            'monthly_rent' => '780000.00',
            'update_percentage' => '0.00',
            'due_day' => 10,
            'commission_percentage' => '10.00',
            'late_fee_daily_percentage' => $lateFeePercentage,
            'status' => 'in_force',
            'created_at' => '2026-01-01 10:00:00',
            'updated_at' => '2026-01-01 10:00:00',
        ]);

        return (int) $this->db->insertID();
    }

    private function makeInstallment(int $contractId, int $number, string $status, string $dueDate, string $amount): int
    {
        $this->db->table('installments')->insert([
            'contract_id' => $contractId,
            'number' => $number,
            'period' => substr($dueDate, 0, 7) . '-01',
            'due_date' => $dueDate,
            'base_amount' => $amount,
            'late_fee' => '0.00',
            'status' => $status,
            'created_at' => '2026-10-01 10:00:00',
            'updated_at' => '2026-10-01 10:00:00',
        ]);

        return (int) $this->db->insertID();
    }

    private function makePayment(
        int $installmentId,
        int $adminId,
        string $status,
        string $paidOn,
        string $method,
        string $reference,
        string $amount
    ): void {
        $resolved = $status !== PaymentModel::STATUS_PENDING_VALIDATION;
        $this->db->table('payments')->insert([
            'installment_id' => $installmentId,
            'amount' => $amount,
            'paid_on' => $paidOn,
            'method' => $method,
            'reference_number' => $reference,
            'status' => $status,
            // chk_payments_rejection_reason: a rejected payment always carries its reason.
            'rejection_reason' => $status === PaymentModel::STATUS_REJECTED ? 'Comprobante ilegible.' : null,
            'resolved_by' => $resolved ? $adminId : null,
            'resolved_at' => $resolved ? '2026-12-01 10:00:00' : null,
            'created_at' => '2026-12-01 10:00:00',
            'updated_at' => '2026-12-01 10:00:00',
        ]);
    }
}
