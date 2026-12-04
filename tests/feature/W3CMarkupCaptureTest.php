<?php

use App\Database\Seeds\RoleSeeder;
use App\Controllers\InstallmentController;
use App\Models\InstallmentModel;
use App\Models\PaymentModel;
use App\Models\PasswordResetModel;
use CodeIgniter\I18n\Time;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\Libraries\PropertyReviewFixtures;
use Tests\Support\Libraries\SettlementFixtures;

/**
 * Temporary local harness for capturing rendered application pages for Nu Html Checker.
 *
 * @internal
 */
final class W3CMarkupCaptureTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait {
        call as private callWithoutMarkupCapture;
    }
    use PropertyReviewFixtures;
    use SettlementFixtures;

    protected $namespace = 'App';
    protected $seed      = RoleSeeder::class;

    private int $capturedPages = 0;
    private string $captureDirectory;

    protected function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
        Time::setTestNow('2026-12-01 10:00:00');

        $this->captureDirectory = (string) getenv('W3C_CAPTURE_DIR');
        // Opt-in harness: it only runs when W3C_CAPTURE_DIR is set, so the regular suite stays green without it.
        if ($this->captureDirectory === '') {
            $this->markTestSkipped('Set W3C_CAPTURE_DIR to a temporary output directory to capture pages for the W3C checker.');
        }
    }

    protected function tearDown(): void
    {
        Time::setTestNow();
        $_SESSION = [];
        parent::tearDown();
    }

    public function call(string $method, string $path, ?array $params = null)
    {
        $response = $this->callWithoutMarkupCapture($method, $path, $params);
        $body     = (string) $response->response()->getBody();
        $status   = $response->response()->getStatusCode();

        if ($status === 200 && stripos($body, '<!doctype html') !== false) {
            if (! is_dir($this->captureDirectory) && ! mkdir($this->captureDirectory, 0777, true) && ! is_dir($this->captureDirectory)) {
                throw new RuntimeException('Could not create the W3C capture directory.');
            }

            $route = trim((string) parse_url($path, PHP_URL_PATH), '/');
            $slug  = preg_replace('/[^a-z0-9-]+/i', '-', $route) ?: 'home';
            $name  = $slug . '-' . substr(hash('sha256', $body), 0, 10) . '.html';

            if (file_put_contents($this->captureDirectory . DIRECTORY_SEPARATOR . $name, $body) === false) {
                throw new RuntimeException('Could not write a rendered page for W3C validation.');
            }

            $this->capturedPages++;
        }

        file_put_contents(
            $this->captureDirectory . DIRECTORY_SEPARATOR . 'routes.txt',
            $status . "\t" . $path . PHP_EOL,
            FILE_APPEND
        );

        return $response;
    }

    public function testCaptureRenderedPagesAcrossApplicationRoles(): void
    {
        [$adminId, $adminSession]       = $this->makeSettlementUser('admin');
        [, $employeeSession]            = $this->makeSettlementUser('employee');
        [$ownerId, $ownerSession]       = $this->makeSettlementUser('owner');
        $settlement                     = $this->makeSettlement($ownerId, 'Calle W3C 10', '150000.00', '10.00', '2026-10-01', 'W3C-TRANSFER');
        $tenantId                       = $settlement['tenant_id'];
        $tenant                         = $this->db->table('users')->where('id', $tenantId)->get()->getRowArray();
        $tenantSession                  = [
            'is_logged_in' => true,
            'user_id'      => $tenantId,
            'user_role'    => 'tenant',
            'user_name'    => trim($tenant['first_name'] . ' ' . $tenant['last_name']),
            'user_email'   => $tenant['email'],
        ];
        $availablePropertyId = $this->makeProperty($ownerId, ['address' => 'Calle W3C 20']);
        $pendingPropertyId   = $this->makePendingProperty($ownerId, ['address' => 'Calle W3C 30']);

        $this->db->table('installments')->insert([
            'contract_id' => $settlement['contract_id'],
            'number'      => 2,
            'period'      => '2026-12-01',
            'due_date'    => '2026-12-10',
            'base_amount' => '150000.00',
            'late_fee'    => '0.00',
            'status'      => InstallmentModel::STATUS_PENDING,
            'created_at'  => '2026-11-01 10:00:00',
            'updated_at'  => '2026-11-01 10:00:00',
        ]);
        $pendingInstallmentId = (int) $this->db->insertID();

        $this->db->table('payments')->insert([
            'installment_id'   => $pendingInstallmentId,
            'amount'           => '150000.00',
            'paid_on'          => '2026-12-01',
            'method'           => PaymentModel::METHOD_BANK_TRANSFER,
            'reference_number' => 'W3C-PENDING',
            'status'           => PaymentModel::STATUS_PENDING_VALIDATION,
            'created_at'       => '2026-12-01 10:00:00',
            'updated_at'       => '2026-12-01 10:00:00',
        ]);
        $pendingPaymentId = (int) $this->db->insertID();
        $this->db->table('rental_requests')->insert([
            'property_id'        => $availablePropertyId,
            'tenant_id'          => $tenantId,
            'desired_start_date' => '2026-12-01',
            'desired_months'     => 12,
            'contact_phone'      => '2994000000',
            'message'            => 'Consulta de validación.',
            'status'             => 'pending',
            'created_at'         => '2026-11-17 09:00:00',
            'updated_at'         => '2026-11-17 09:00:00',
        ]);
        $rentalRequestId = (int) $this->db->insertID();
        $resetToken      = (new PasswordResetModel())->issueFor($tenantId, 60);
        $resultSession   = array_merge($adminSession, [
            InstallmentController::REPORT_FLASH_KEY => [
                'period'        => '2026-12-01',
                'single'        => false,
                'issued_ids'    => [$pendingInstallmentId],
                'issued_count'  => 1,
                'issued_total'  => '150000.00',
                'skipped_count' => 0,
                'issued_at'     => '2026-12-01 10:00:00',
                'operator'      => 'Admin Test',
            ],
            '__ci_vars' => [InstallmentController::REPORT_FLASH_KEY => 'new'],
        ]);

        $routes = [
            ['/', []],
            ['catalogo-inmuebles', []],
            ['catalogo-inmuebles/' . $availablePropertyId, []],
            ['auth/login', []],
            ['auth/register', []],
            ['auth/recuperar-password', []],
            ['auth/restablecer-password/' . $resetToken, []],
            ['admin/dashboard', $adminSession],
            ['admin/dashboard', $employeeSession],
            ['admin/reportes/morosidad', $adminSession],
            ['admin/reportes/recaudacion', $adminSession],
            ['admin/inmuebles', $adminSession],
            ['admin/inmuebles/nuevo', $adminSession],
            ['admin/inmuebles/editar/' . $availablePropertyId, $adminSession],
            ['admin/solicitudes', $adminSession],
            ['admin/solicitudes/' . $rentalRequestId, $adminSession],
            ['admin/contratos', $adminSession],
            ['admin/contratos/nuevo', $adminSession],
            ['admin/contratos/' . $settlement['contract_id'], $adminSession],
            ['admin/cuotas', $adminSession],
            ['admin/cuotas/' . $pendingInstallmentId, $adminSession],
            ['admin/cuotas/emitir', $adminSession],
            ['admin/cuotas/emitir/resultado', $resultSession],
            ['admin/pagos', $adminSession],
            ['admin/pagos/historial', $adminSession],
            ['admin/pagos/' . $pendingPaymentId, $adminSession],
            ['admin/usuarios', $adminSession],
            ['admin/usuarios/nuevo', $adminSession],
            ['admin/usuarios/editar/' . $tenantId, $adminSession],
            ['admin/liquidaciones', $adminSession],
            ['admin/liquidaciones/generar', $adminSession],
            ['admin/liquidaciones/' . $settlement['id'], $adminSession],
            ['notificaciones', $adminSession],
            ['propietario/dashboard', $ownerSession],
            ['propietario/inmuebles', $ownerSession],
            ['propietario/inmuebles/nuevo', $ownerSession],
            ['propietario/inmuebles/editar/' . $pendingPropertyId, $ownerSession],
            ['propietario/contratos', $ownerSession],
            ['propietario/contratos/' . $settlement['contract_id'], $ownerSession],
            ['propietario/liquidaciones', $ownerSession],
            ['propietario/liquidaciones/' . $settlement['id'] . '/recibo', $ownerSession],
            ['perfil', $ownerSession],
            ['inquilino/estado-cuenta', $tenantSession],
            ['inquilino/contratos', $tenantSession],
            ['inquilino/contratos/' . $settlement['contract_id'], $tenantSession],
            ['inquilino/mis-pagos', $tenantSession],
            ['inquilino/cuotas/' . $pendingInstallmentId . '/informar-pago', $tenantSession],
            ['inquilino/solicitudes', $tenantSession],
            ['inquilino/inmuebles/' . $availablePropertyId . '/solicitar', $tenantSession],
        ];

        foreach ($routes as [$path, $session]) {
            $this->withSession($session)->get($path);
        }

        $confirmations = [
            ['admin/contratos/' . $settlement['contract_id'] . '/finalizar', $adminSession],
            ['admin/inmuebles/baja/' . $availablePropertyId, $adminSession],
            ['admin/usuarios/baja/' . $employeeSession['user_id'], $adminSession],
            ['propietario/inmuebles/baja/' . $pendingPropertyId, $ownerSession],
            ['inquilino/solicitudes/' . $rentalRequestId . '/cancelar', $tenantSession],
        ];

        foreach ($confirmations as [$path, $session]) {
            $this->postWithCsrf($session, $path);
        }

        $this->assertGreaterThan(0, $this->capturedPages, 'The harness must capture at least one rendered HTML page.');
    }
}
