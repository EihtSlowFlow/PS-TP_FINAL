<?php

use App\Database\Seeds\RoleSeeder;
use App\Filters\RoleFilter;
use CodeIgniter\I18n\Time;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\Libraries\PropertyReviewFixtures;

/**
 * Acceptance tests for HU-25: executive dashboard metrics and staff access.
 *
 * @internal
 */
final class DashboardExecutiveTest extends CIUnitTestCase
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

    public function testAdminSeesZeroedExecutiveIndicatorsWithoutData(): void
    {
        $session = $this->sessionOf($this->makeUser('admin'), 'admin');

        $page = $this->withSession($session)->get('admin/dashboard');

        $page->assertStatus(200);
        $page->assertSeeElement('#kpi-occupation');
        $page->assertSeeElement('#kpi-collected');
        $page->assertSeeElement('#kpi-morosity');
        $page->assertSeeElement('#kpi-pending-settlement');
        $page->assertSee('0%', '#kpi-occupation');
        $page->assertSee('$ 0');
        $page->assertSeeElement('#collection-history');
        $page->assertSee('Sin pagos pendientes', '#system-alerts');
        $page->assertSee('Sin cuotas vencidas', '#overdue-tenants');
    }

    public function testAdminSeesAccurateExecutiveMetricsForTheCurrentMonth(): void
    {
        $adminId = $this->makeUser('admin');
        $ownerId = $this->makeUser('owner');
        $firstTenant = $this->makeUser('tenant');
        $secondTenant = $this->makeUser('tenant');
        $rentedProperty = $this->makeProperty($ownerId, ['status' => 'rented']);
        $secondRentedProperty = $this->makeProperty($ownerId, ['status' => 'rented']);
        $this->makeProperty($ownerId, ['status' => 'available']);
        $this->makeProperty($ownerId, ['status' => 'rented', 'deleted_at' => '2026-11-01 10:00:00']);
        $firstContract = $this->makeContract($rentedProperty, $firstTenant, $ownerId, '0.50');
        $secondContract = $this->makeContract($secondRentedProperty, $secondTenant, $ownerId, '0.00');

        $overdueId = $this->makeInstallment($firstContract, 1, 'overdue', '2026-11-30', '100000.00');
        $paidId = $this->makeInstallment($secondContract, 1, 'paid', '2026-12-10', '45000.00');
        $this->makePayment($paidId, $adminId, 'approved', '2026-11-30', '12000.00', 'NOV-APPROVED');
        $this->makePayment($paidId, $adminId, 'rejected', '2026-12-01', '20000.00', 'DEC-REJECTED');
        $this->makePayment($paidId, $adminId, 'approved', '2026-12-01', '45000.00', 'DEC-APPROVED');
        $this->makePayment($paidId, $adminId, 'approved', '2026-12-01', '45000.00', 'DEC-PAID');
        $this->makeSettlement($firstContract, $ownerId, 'pending_transfer', '75000.00');
        $this->makeSettlement($secondContract, $ownerId, 'transferred', '90000.00');

        $session = $this->sessionOf($adminId, 'admin');
        $page = $this->withSession($session)->get('admin/dashboard');

        $page->assertStatus(200);
        $page->assertSee('67%', '#kpi-occupation');
        $page->assertSee('$ 90.000', '#kpi-collected');
        $page->assertSee('50%', '#kpi-morosity');
        $page->assertSee('$ 100.500', '#kpi-morosity');
        $page->assertSee('$ 75.000', '#kpi-pending-settlement');
        $page->assertSeeElement('#collection-history');
        $page->assertSee('$ 90.000', '#collection-history');
        $page->assertSee('$ 12.000', '#collection-history');
        $page->assertSeeElement('#system-alerts');
        $page->assertSeeElement('#overdue-tenants');
    }

    public function testDashboardShowsPendingPaymentAlertsAndOverdueInstallmentDetails(): void
    {
        $adminId = $this->makeUser('admin');
        $ownerId = $this->makeUser('owner');
        $tenantId = $this->makeUser('tenant');
        $propertyId = $this->makeProperty($ownerId, ['status' => 'rented']);
        $contractId = $this->makeContract($propertyId, $tenantId, $ownerId, '0.50');
        $overdueId = $this->makeInstallment($contractId, 1, 'overdue', '2026-11-28', '100000.00');
        $pendingInstallmentId = $this->makeInstallment($contractId, 2, 'pending', '2026-12-10', '80000.00');
        $this->makePayment($overdueId, $adminId, 'approved', '2026-06-30', '99000.00', 'JUN-OUTSIDE-RANGE');
        $this->makePayment($overdueId, $adminId, 'approved', '2026-07-03', '12000.00', 'JUL-APPROVED');
        $this->makePayment($overdueId, $adminId, 'approved', '2026-12-01', '45000.00', 'DEC-APPROVED');
        $pendingPaymentId = $this->makePayment(
            $pendingInstallmentId,
            null,
            'pending_validation',
            '2026-12-01',
            '80000.00',
            'DEC-PENDING'
        );

        $session = $this->sessionOf($adminId, 'admin');
        $page = $this->withSession($session)->get('admin/dashboard');

        $page->assertStatus(200);
        $page->assertSee('$ 57.000', '#collection-history');
        $page->assertDontSee('$ 99.000', '#collection-history');
        $page->assertSee('1 pago', '#system-alerts');
        // The link lives in an href attribute, which a scoped assertSee() (text content only) cannot reach.
        $page->assertSee('Revisar', '#system-alerts');
        $page->assertSee('href="' . site_url('admin/pagos/' . $pendingPaymentId) . '"');
        $page->assertSee('Inquilinos en mora', '#overdue-tenants');
        $page->assertSee('3 días', '#overdue-tenants');
        $page->assertSee('$ 101.500', '#overdue-tenants');
    }

    public function testEmployeeCanAccessButOwnerAndTenantCannotAccessExecutiveDashboard(): void
    {
        $redirects = [
            'owner' => '/propietario/dashboard',
            'tenant' => '/inquilino/estado-cuenta',
        ];

        foreach ($redirects as $role => $target) {
            $session = $this->sessionOf($this->makeUser($role), $role);
            $page = $this->withSession($session)->get('admin/dashboard');
            $page->assertRedirectTo($target);
            $this->assertSame(RoleFilter::FORBIDDEN_ROLE_MESSAGE, session()->getFlashdata('error'));
            $_SESSION = [];
        }

        $employeeSession = $this->sessionOf($this->makeUser('employee'), 'employee');
        $employeePage = $this->withSession($employeeSession)->get('admin/dashboard');
        $employeePage->assertStatus(200);
        $employeePage->assertSeeElement('#executive-kpis');
    }

    private function makeContract(int $propertyId, int $tenantId, int $ownerId, string $lateFeePercentage): int
    {
        $this->db->table('contracts')->insert([
            'property_id' => $propertyId,
            'tenant_id' => $tenantId,
            'owner_id' => $ownerId,
            'start_date' => '2026-01-01',
            'end_date' => '2027-12-31',
            'monthly_rent' => '100000.00',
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
            'created_at' => '2026-11-01 10:00:00',
            'updated_at' => '2026-11-01 10:00:00',
        ]);

        return (int) $this->db->insertID();
    }

    private function makePayment(
        int $installmentId,
        ?int $resolvedBy,
        string $status,
        string $paidOn,
        string $amount,
        string $reference
    ): int {
        $resolved = $status !== 'pending_validation';
        $this->db->table('payments')->insert([
            'installment_id' => $installmentId,
            'amount' => $amount,
            'paid_on' => $paidOn,
            'method' => 'bank_transfer',
            'reference_number' => $reference,
            'status' => $status,
            'rejection_reason' => $status === 'rejected' ? 'Comprobante inválido.' : null,
            'resolved_by' => $resolved ? $resolvedBy : null,
            'resolved_at' => $resolved ? '2026-12-01 10:00:00' : null,
            'created_at' => '2026-12-01 10:00:00',
            'updated_at' => '2026-12-01 10:00:00',
        ]);

        return (int) $this->db->insertID();
    }

    private function makeSettlement(int $contractId, int $ownerId, string $status, string $netAmount): void
    {
        $transferred = $status === 'transferred';
        $this->db->table('settlements')->insert([
            'owner_id' => $ownerId,
            'contract_id' => $contractId,
            'period' => '2026-11-01',
            'gross_amount' => $netAmount,
            'commission_percentage' => '0.00',
            'commission_amount' => '0.00',
            'net_amount' => $netAmount,
            'status' => $status,
            'transferred_at' => $transferred ? '2026-12-01' : null,
            'operation_number' => $transferred ? 'TRANSFER-001' : null,
            'created_at' => '2026-12-01 10:00:00',
            'updated_at' => '2026-12-01 10:00:00',
        ]);
    }
}
