<?php

use App\Database\Seeds\RoleSeeder;
use App\Models\SettlementModel;
use CodeIgniter\I18n\Time;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\Libraries\PropertyReviewFixtures;
use Tests\Support\Libraries\SettlementFixtures;

/**
 * Acceptance tests for HU-26: owner-scoped property and settlement summaries.
 *
 * @internal
 */
final class OwnerDashboardTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;
    use PropertyReviewFixtures;
    use SettlementFixtures;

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

    public function testOwnerDashboardShowsTheirPropertiesAndSettlementSummaryOnly(): void
    {
        [$ownerId, $ownerSession] = $this->makeSettlementUser('owner', 'Ricardo', 'Sosa');
        [$otherOwnerId] = $this->makeSettlementUser('owner', 'Marta', 'Quiroga');
        $ownerSession['user_name'] = 'Ricardo Sosa';

        $this->makeProperty($ownerId, [
            'address' => 'Disponible 10',
            'status' => 'available',
            'approval_status' => 'approved',
        ]);
        $this->makeProperty($ownerId, [
            'address' => 'Mantenimiento 20',
            'status' => 'maintenance',
            'approval_status' => 'approved',
        ]);
        $this->makePendingProperty($ownerId, ['address' => 'En revisión 30']);
        $this->makeProperty($ownerId, [
            'address' => 'Baja 40',
            'deleted_at' => '2026-11-01 10:00:00',
        ]);

        $outsidePeriod = $this->makeSettlement(
            $ownerId,
            'Transferencia antigua 50',
            '100000.00',
            '10.00',
            '2025-09-01',
            'OLD-TRANSFER',
            '2025-11-30'
        );
        $atPeriodBoundary = $this->makeSettlement(
            $ownerId,
            'Transferencia límite 60',
            '500000.00',
            '10.00',
            '2025-10-01',
            'BOUNDARY-TRANSFER',
            '2025-12-01'
        );
        $withinPeriod = $this->makeSettlement(
            $ownerId,
            'Transferencia vigente 70',
            '420000.00',
            '10.00',
            '2026-03-01',
            'CURRENT-TRANSFER',
            '2026-03-20'
        );
        $pending = $this->makeSettlement(
            $ownerId,
            'Pendiente 80',
            '780000.00',
            '8.50',
            '2026-10-01'
        );
        $foreign = $this->makeSettlement(
            $otherOwnerId,
            'Inmueble ajeno 90',
            '990000.00',
            '10.00',
            '2026-11-01',
            'FOREIGN-TRANSFER',
            '2026-11-25'
        );

        $page = $this->withSession($ownerSession)->get('propietario/dashboard');

        $page->assertStatus(200);
        $page->assertSee('Hola, Ricardo');
        $page->assertSee('Actualizado al 01/12/2026');
        $page->assertSee('7', '#owner-kpi-properties');
        $page->assertSee('4', '#owner-kpi-occupancy');
        $page->assertSee('1', '#owner-kpi-occupancy');
        $page->assertSee('$ 828.000', '#owner-kpi-transferred');
        $page->assertSee('$ 713.700', '#owner-kpi-pending');
        $page->assertSee('Transferencia vigente 70', '#owner-properties');
        $page->assertSee('Inquilino:', '#owner-properties');
        $page->assertDontSee('Baja 40', '#owner-properties');
        $page->assertDontSee('Inmueble ajeno 90', '#owner-properties');
        $page->assertSee('$ 378.000', '#owner-recent-settlements');
        $page->assertSee(site_url('propietario/liquidaciones/' . $withinPeriod['id'] . '/recibo'));
        $page->assertSee('Ver todas', '#owner-recent-settlements');
        $page->assertDontSee('OLD-TRANSFER');
        $page->assertDontSee('FOREIGN-TRANSFER');
        $page->assertSee(site_url('propietario/liquidaciones/' . $atPeriodBoundary['id'] . '/recibo'));
        $page->assertSee('data-owner-settlement-id="' . $pending['id'] . '"');
        $page->assertDontSee('data-owner-settlement-id="' . $outsidePeriod['id'] . '"');
        $page->assertDontSee('data-owner-settlement-id="' . $foreign['id'] . '"');
    }

    public function testOwnerDashboardLabelsAvailableMaintenanceAndReviewProperties(): void
    {
        [$ownerId, $ownerSession] = $this->makeSettlementUser('owner');
        $this->makeProperty($ownerId, [
            'address' => 'Disponible 10',
            'status' => 'available',
            'approval_status' => 'approved',
        ]);
        $this->makeProperty($ownerId, [
            'address' => 'Mantenimiento 20',
            'status' => 'maintenance',
            'approval_status' => 'approved',
        ]);
        $this->makePendingProperty($ownerId, ['address' => 'En revisión 30']);

        $page = $this->withSession($ownerSession)->get('propietario/dashboard');

        $page->assertStatus(200);
        $page->assertSee('Disponible', '#owner-properties');
        $page->assertSee('En mantenimiento', '#owner-properties');
        $page->assertSee('En revisión', '#owner-properties');
        $page->assertSee('1', '#owner-kpi-occupancy');
        $page->assertSee('0', '#owner-kpi-occupancy');
    }

    public function testOwnerWithoutPropertiesOrSettlementsSeesZeroIndicatorsAndHelpfulEmptyStates(): void
    {
        [, $ownerSession] = $this->makeSettlementUser('owner');

        $page = $this->withSession($ownerSession)->get('propietario/dashboard');

        $page->assertStatus(200);
        $page->assertSee('0', '#owner-kpi-properties');
        $page->assertSee('$ 0', '#owner-kpi-transferred');
        $page->assertSee('$ 0', '#owner-kpi-pending');
        $page->assertSeeElement('#owner-properties-empty');
        $page->assertSeeElement('#owner-settlements-empty');
    }
}
