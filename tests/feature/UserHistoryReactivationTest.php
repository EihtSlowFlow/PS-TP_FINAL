<?php

use App\Controllers\UserController;
use App\Database\Seeds\RoleSeeder;
use App\Filters\AuthFilter;
use App\Filters\RoleFilter;
use App\Models\UserModel;
use CodeIgniter\Security\Exceptions\SecurityException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Automated acceptance and security tests for HU-36: Full user history and reactivation.
 *
 * @internal
 */
final class UserHistoryReactivationTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $namespace = 'App';
    protected $seed      = RoleSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();

        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];

        parent::tearDown();
    }

    public function testScenario1AdminViewsTenantHistoryFromListAndEditForActiveAndDeactivatedUsers(): void
    {
        $adminSession = $this->createAdminSession();

        $ownerId = $this->insertUserRecord(
            roleName: 'owner',
            firstName: 'Martín',
            lastName: 'Gómez',
            documentNumber: '22111333',
            email: 'martin.owner.hu36@example.com',
            plainPassword: 'Password123!'
        );

        $tenantId = $this->insertUserRecord(
            roleName: 'tenant',
            firstName: 'Sofía',
            lastName: 'Álvarez',
            documentNumber: '36444555',
            email: 'sofia.tenant.hu36@example.com',
            plainPassword: 'Password123!',
            deletedAt: '2026-11-28 15:40:00'
        );

        $propertyId    = $this->insertProperty($ownerId, 'Belgrano 420', 'Neuquén');
        $contractId    = $this->insertContract($propertyId, $tenantId, $ownerId, '2026-06-01', '2028-05-31', 420000.00);
        $installmentId = $this->insertInstallment($contractId, 1, '2026-11-01', '2026-11-10', 420000.00, 5000.00, 'paid');
        $paymentId     = $this->insertPayment($installmentId, 425000.00, '2026-11-12', 'approved', $adminSession['user_id']);
        $requestId     = $this->insertRentalRequest($propertyId, $tenantId, 'approved', $adminSession['user_id'], $contractId);

        // Listing (with include_deleted=1) and edit screen must link to history and reactivation
        $listResponse = $this->withSession($adminSession)->get('admin/usuarios?include_deleted=1');
        $listResponse->assertStatus(200);
        $listResponse->assertSee('admin/usuarios/historial/' . $tenantId);
        $listResponse->assertSee('admin/usuarios/reactivar/' . $tenantId);

        $editResponse = $this->withSession($adminSession)->get("admin/usuarios/editar/{$tenantId}");
        $editResponse->assertStatus(200);
        $editResponse->assertSee('admin/usuarios/historial/' . $tenantId);
        $editResponse->assertSee('Ver historial');
        $editResponse->assertSee('Reactivar usuario');

        // History view shows full profile, contracts, installments, payments with resolver, and rental requests
        $historyResponse = $this->withSession($adminSession)->get("admin/usuarios/historial/{$tenantId}");
        $historyResponse->assertStatus(200);
        $historyResponse->assertSee('Historial de Sofía Álvarez');
        $historyResponse->assertSee('36444555');
        $historyResponse->assertSee('sofia.tenant.hu36@example.com');
        $historyResponse->assertSee('Inquilino');
        $historyResponse->assertSee('Dado de baja');
        $historyResponse->assertSee('28/11/2026 15:40');
        $historyResponse->assertSee('Reactivar usuario');

        // Contracts block
        $historyResponse->assertSee('#CTO-' . $contractId);
        $historyResponse->assertSee('Belgrano 420');
        $historyResponse->assertSee('01/06/2026 – 31/05/2028');
        $historyResponse->assertSee('Vigente');

        // Installments block
        $historyResponse->assertSee('Noviembre 2026');
        $historyResponse->assertSee('$ 425.000');
        $historyResponse->assertSee('Pagada');

        // Payments block (includes who resolved it)
        $historyResponse->assertSee('#PAG-' . $paymentId);
        $historyResponse->assertSee('12/11/2026');
        $historyResponse->assertSee('Aprobado');
        $historyResponse->assertSee('Laura Benítez');

        // Rental requests block
        $historyResponse->assertSee('#SOL-' . $requestId);
        $historyResponse->assertSee('Aprobada');

        // Tenant without owned properties does not show owner-only properties block
        $historyResponse->assertDontSee('id="historial-inmuebles"');
    }

    public function testScenario1AdminViewsOwnerHistoryIncludingDeactivatedProperties(): void
    {
        $adminSession = $this->createAdminSession();

        $ownerId = $this->insertUserRecord(
            roleName: 'owner',
            firstName: 'Carlos',
            lastName: 'Ríos',
            documentNumber: '20987654',
            email: 'carlos.owner.hu36@example.com',
            plainPassword: 'Password123!'
        );

        $tenantId = $this->insertUserRecord(
            roleName: 'tenant',
            firstName: 'Lucía',
            lastName: 'Méndez',
            documentNumber: '37111222',
            email: 'lucia.tenant.hu36@example.com',
            plainPassword: 'Password123!'
        );

        $activePropId  = $this->insertProperty($ownerId, 'San Martín 150', 'Cipolletti');
        $deletedPropId = $this->insertProperty($ownerId, 'Roca 890', 'Cipolletti', '2026-10-15 10:00:00');
        $contractId    = $this->insertContract($activePropId, $tenantId, $ownerId, '2026-01-01', '2027-12-31', 500000.00);
        $installmentId = $this->insertInstallment($contractId, 1, '2026-10-01', '2026-10-10', 500000.00, 0.00, 'under_review');
        $this->insertPayment($installmentId, 500000.00, '2026-10-08', 'pending_validation', null);

        $response = $this->withSession($adminSession)->get("admin/usuarios/historial/{$ownerId}");
        $response->assertStatus(200);
        $response->assertSee('Historial de Carlos Ríos');
        $response->assertSee('Propietario');
        $response->assertSee('Activo');

        // Owner sees both active and logically deactivated properties
        $response->assertSee('San Martín 150');
        $response->assertSee('Roca 890');
        $response->assertSee('admin/inmuebles/editar/' . $deletedPropId);
        $response->assertSee('Dado de baja');

        // Owner sees contracts, installments, and unresolved payment indicator
        $response->assertSee('#CTO-' . $contractId);
        $response->assertSee('Octubre 2026');
        $response->assertSee('Pendiente de validación');
        $response->assertSee('Sin resolver');

        // Active user does not show reactivation button, and owner without tenant requests hides requests block
        $response->assertDontSee('Reactivar usuario');
        $response->assertDontSee('id="historial-solicitudes"');
    }

    public function testScenario1AdminViewsOperatorActivityForEmployeeRole(): void
    {
        $adminSession = $this->createAdminSession();

        $employeeId = $this->insertUserRecord(
            roleName: 'employee',
            firstName: 'Diego',
            lastName: 'Peralta',
            documentNumber: '31888777',
            email: 'diego.employee.hu36@example.com',
            plainPassword: 'Password123!'
        );

        $ownerId = $this->insertUserRecord(
            roleName: 'owner',
            firstName: 'Nora',
            lastName: 'Silva',
            documentNumber: '23456789',
            email: 'nora.owner.hu36@example.com',
            plainPassword: 'Password123!'
        );

        $tenantId = $this->insertUserRecord(
            roleName: 'tenant',
            firstName: 'Mateo',
            lastName: 'Cruz',
            documentNumber: '39123456',
            email: 'mateo.tenant.hu36@example.com',
            plainPassword: 'Password123!'
        );

        $propertyId    = $this->insertProperty($ownerId, 'Sarmiento 710', 'Neuquén', null, $employeeId);
        $contractId    = $this->insertContract($propertyId, $tenantId, $ownerId, '2026-07-01', '2028-06-30', 380000.00);
        $installmentId = $this->insertInstallment($contractId, 1, '2026-08-01', '2026-08-10', 380000.00, 0.00, 'paid');
        $paymentId     = $this->insertPayment($installmentId, 380000.00, '2026-08-05', 'approved', $employeeId);
        $requestId     = $this->insertRentalRequest($propertyId, $tenantId, 'approved', $employeeId, $contractId);

        $response = $this->withSession($adminSession)->get("admin/usuarios/historial/{$employeeId}");
        $response->assertStatus(200);
        $response->assertSee('Historial de Diego Peralta');
        $response->assertSee('Pagos resueltos por este operador');
        $response->assertSee('#PAG-' . $paymentId);
        $response->assertSee('Solicitudes de alquiler resueltas');
        $response->assertSee('#SOL-' . $requestId);
        $response->assertSee('Inmuebles revisados');
        $response->assertSee('Sarmiento 710');
    }

    public function testScenario2UserWithoutMovementsShowsEmptyStatesInsteadOfEmptyTables(): void
    {
        $adminSession = $this->createAdminSession();

        $emptyTenantId = $this->insertUserRecord(
            roleName: 'tenant',
            firstName: 'Paula',
            lastName: 'Vargas',
            documentNumber: '38222111',
            email: 'paula.empty.hu36@example.com',
            plainPassword: 'Password123!'
        );

        $tenantResponse = $this->withSession($adminSession)->get("admin/usuarios/historial/{$emptyTenantId}");
        $tenantResponse->assertStatus(200);
        $tenantResponse->assertSee('Sin contratos registrados');
        $tenantResponse->assertSee('Sin cuotas registradas');
        $tenantResponse->assertSee('Sin pagos informados');
        $tenantResponse->assertSee('Sin solicitudes de alquiler registradas');
        $tenantResponse->assertDontSeeElement('table');

        $emptyOwnerId = $this->insertUserRecord(
            roleName: 'owner',
            firstName: 'Héctor',
            lastName: 'Navarro',
            documentNumber: '24555666',
            email: 'hector.empty.hu36@example.com',
            plainPassword: 'Password123!'
        );

        $ownerResponse = $this->withSession($adminSession)->get("admin/usuarios/historial/{$emptyOwnerId}");
        $ownerResponse->assertStatus(200);
        $ownerResponse->assertSee('Sin inmuebles registrados');
        $ownerResponse->assertSee('Sin contratos registrados');
        $ownerResponse->assertSee('Sin cuotas registradas');
        $ownerResponse->assertSee('Sin pagos informados');
        $ownerResponse->assertDontSeeElement('table');

        $emptyEmployeeId = $this->insertUserRecord(
            roleName: 'employee',
            firstName: 'Valeria',
            lastName: 'Lagos',
            documentNumber: '33777888',
            email: 'valeria.empty.hu36@example.com',
            plainPassword: 'Password123!'
        );

        $employeeResponse = $this->withSession($adminSession)->get("admin/usuarios/historial/{$emptyEmployeeId}");
        $employeeResponse->assertStatus(200);
        $employeeResponse->assertSee('Sin pagos resueltos');
        $employeeResponse->assertSee('Sin solicitudes resueltas');
        $employeeResponse->assertSee('Sin inmuebles revisados');
        $employeeResponse->assertDontSeeElement('table');
    }

    public function testHistoryPaginatesBlocksOverTwentyRowsAndClampsOutOfRangePages(): void
    {
        $adminSession = $this->createAdminSession();

        $ownerId = $this->insertUserRecord(
            roleName: 'owner',
            firstName: 'Jorge',
            lastName: 'Bustos',
            documentNumber: '21333444',
            email: 'jorge.pag.hu36@example.com',
            plainPassword: 'Password123!'
        );

        $tenantId = $this->insertUserRecord(
            roleName: 'tenant',
            firstName: 'Camila',
            lastName: 'Herrera',
            documentNumber: '35666777',
            email: 'camila.pag.hu36@example.com',
            plainPassword: 'Password123!'
        );

        $propertyId = $this->insertProperty($ownerId, 'Alem 900', 'Neuquén');
        $contractId = $this->insertContract($propertyId, $tenantId, $ownerId, '2024-01-01', '2027-12-31', 300000.00);

        // Insert 23 installments (2025-01-01 to 2026-11-01) so page 1 has 20 rows and page 2 has 3 rows
        $start = new DateTimeImmutable('2025-01-01');
        for ($i = 0; $i < 23; $i++) {
            $period = $start->modify("+{$i} months");
            $this->insertInstallment(
                $contractId,
                $i + 1,
                $period->format('Y-m-d'),
                $period->modify('+9 days')->format('Y-m-d'),
                300000.00,
                0.00,
                'paid'
            );
        }

        // Page 1: shows 1–20 of 23 (newest 20: 2026-11 down to 2025-04), hides oldest 3 (Cuota #1..#3)
        $page1 = $this->withSession($adminSession)->get("admin/usuarios/historial/{$tenantId}");
        $page1->assertStatus(200);
        $page1->assertSee('1–20');
        $page1->assertSee('23');
        $page1->assertSee('installments_page=2');
        $page1->assertSee('Cuota #23');
        $page1->assertSee('Cuota #4');
        $page1->assertDontSee('Cuota #1<');
        // Contracts block has only 1 row (<= 20), so it does not render pagination controls
        $page1->assertDontSee('Paginación de contratos');

        // Page 2: shows 21–23 of 23 (oldest 3: Cuota #3, #2, #1)
        $page2 = $this->withSession($adminSession)->get("admin/usuarios/historial/{$tenantId}?installments_page=2");
        $page2->assertStatus(200);
        $page2->assertSee('21–23');
        $page2->assertSee('Cuota #3');
        $page2->assertSee('Cuota #1');
        $page2->assertDontSee('Cuota #23');

        // Out-of-bounds page clamps safely to page 2
        $clamped = $this->withSession($adminSession)->get("admin/usuarios/historial/{$tenantId}?installments_page=99");
        $clamped->assertStatus(200);
        $clamped->assertSee('21–23');
        $clamped->assertSee('Cuota #1');
    }

    public function testScenario3ReactivateRequiresConfirmationRestoresSameRecordAndAllowsLoginWithPreviousPassword(): void
    {
        $adminSession  = $this->createAdminSession();
        $plainPassword = 'ClaveAnterior2026!';
        $tenantEmail   = 'bruno.reactivado.hu36@example.com';

        $tenantId = $this->insertUserRecord(
            roleName: 'tenant',
            firstName: 'Bruno',
            lastName: 'Díaz',
            documentNumber: '34999888',
            email: $tenantEmail,
            plainPassword: $plainPassword,
            deletedAt: '2026-11-20 09:30:00'
        );

        $beforeRow   = $this->db->table('users')->where('id', $tenantId)->get()->getRow();
        $totalBefore = $this->db->table('users')->countAllResults();
        $this->assertNotNull($beforeRow);
        $originalHash = (string) $beforeRow->password_hash;

        // Without confirmed=1, server renders confirmation screen and leaves user deactivated
        foreach ([[], ['confirmed' => '0'], ['confirmed' => 'yes']] as $payload) {
            $confirmScreen = $this->postAsSessionWithCsrf(
                $adminSession,
                "admin/usuarios/reactivar/{$tenantId}",
                $payload
            );

            $confirmScreen->assertStatus(200);
            $confirmScreen->assertSee('¿Confirmás la reactivación del usuario?');
            $confirmScreen->assertSee('Bruno Díaz');
            $confirmScreen->assertSee('admin/usuarios/reactivar/' . $tenantId);
            $confirmScreen->assertSeeElement('input[name=confirmed]');
            $this->assertNotNull(
                $this->db->table('users')->where('id', $tenantId)->get()->getRow()->deleted_at,
                'User must stay soft-deleted until confirmed=1 is sent.'
            );
        }

        // Confirmed reactivation clears deleted_at on the exact same row
        $reactivated = $this->postAsSessionWithCsrf(
            $adminSession,
            "admin/usuarios/reactivar/{$tenantId}",
            ['confirmed' => '1', 'return_to' => 'history']
        );

        $reactivated->assertRedirectTo("/admin/usuarios/historial/{$tenantId}");
        $this->assertSame(UserController::USER_REACTIVATED_MESSAGE, session()->getFlashdata('success'));

        $afterRow   = $this->db->table('users')->where('id', $tenantId)->get()->getRow();
        $totalAfter = $this->db->table('users')->countAllResults();
        $this->assertNotNull($afterRow);
        $this->assertNull($afterRow->deleted_at);
        $this->assertSame($originalHash, (string) $afterRow->password_hash);
        $this->assertSame($totalBefore, $totalAfter, 'Reactivation must not create a new user row.');

        // User is selectable again in active queries
        $selectableIds = array_map(
            static fn (array $row): int => (int) $row['id'],
            model(UserModel::class)->findActiveTenantsForContract()
        );
        $this->assertContains($tenantId, $selectableIds);

        // User can log in again with their previous password
        $_SESSION      = [];
        $loginResponse = $this->postWithCsrf('auth/login', [
            'email'    => $tenantEmail,
            'password' => $plainPassword,
        ]);

        $loginResponse->assertRedirectTo('/inquilino/estado-cuenta');
        $this->assertTrue((bool) session()->get('is_logged_in'));
        $this->assertSame($tenantId, (int) session()->get('user_id'));
    }

    public function testScenario3ReactivationReturnTargetIsAllowlistedAndPreventsOpenRedirects(): void
    {
        $adminSession = $this->createAdminSession();

        $userFromIndex = $this->insertUserRecord(
            roleName: 'tenant',
            firstName: 'Uno',
            lastName: 'Lista',
            documentNumber: '36000001',
            email: 'uno.lista.hu36@example.com',
            plainPassword: 'Password123!',
            deletedAt: '2026-11-10 10:00:00'
        );

        $this->postAsSessionWithCsrf($adminSession, "admin/usuarios/reactivar/{$userFromIndex}", [
            'confirmed' => '1',
            'return_to' => 'index',
        ])->assertRedirectTo('/admin/usuarios');

        $userFromEdit = $this->insertUserRecord(
            roleName: 'tenant',
            firstName: 'Dos',
            lastName: 'Edicion',
            documentNumber: '36000002',
            email: 'dos.edicion.hu36@example.com',
            plainPassword: 'Password123!',
            deletedAt: '2026-11-10 10:00:00'
        );

        $this->postAsSessionWithCsrf($adminSession, "admin/usuarios/reactivar/{$userFromEdit}", [
            'confirmed' => '1',
            'return_to' => 'edit',
        ])->assertRedirectTo("/admin/usuarios/editar/{$userFromEdit}");

        $userUntrustedReturn = $this->insertUserRecord(
            roleName: 'tenant',
            firstName: 'Tres',
            lastName: 'Seguro',
            documentNumber: '36000003',
            email: 'tres.seguro.hu36@example.com',
            plainPassword: 'Password123!',
            deletedAt: '2026-11-10 10:00:00'
        );

        $this->postAsSessionWithCsrf($adminSession, "admin/usuarios/reactivar/{$userUntrustedReturn}", [
            'confirmed' => '1',
            'return_to' => 'https://evil.example.test/phish',
        ])->assertRedirectTo("/admin/usuarios/historial/{$userUntrustedReturn}");
    }

    public function testScenario4ReactivationRejectsActiveEmailOrDniConflictsWithoutModifyingRecord(): void
    {
        $adminSession = $this->createAdminSession();

        // Case A: Conflict on email only
        $deletedEmailConflictId = $this->insertUserRecord(
            roleName: 'tenant',
            firstName: 'Ana',
            lastName: 'Vieja',
            documentNumber: '30111222',
            email: 'duplicado.email.hu36@example.com',
            plainPassword: 'Password123!',
            deletedAt: '2026-10-01 10:00:00'
        );

        $this->insertUserRecord(
            roleName: 'tenant',
            firstName: 'Ana',
            lastName: 'Nueva',
            documentNumber: '30999888',
            email: 'duplicado.email.hu36@example.com',
            plainPassword: 'Password123!'
        );

        $emailConflictResp = $this->postAsSessionWithCsrf(
            $adminSession,
            "admin/usuarios/reactivar/{$deletedEmailConflictId}",
            ['confirmed' => '1', 'return_to' => 'history']
        );
        $emailConflictResp->assertRedirectTo("/admin/usuarios/historial/{$deletedEmailConflictId}");
        $this->assertSame(UserController::REACTIVATION_DUPLICATE_EMAIL_MESSAGE, session()->getFlashdata('error'));
        $this->assertNotNull($this->db->table('users')->where('id', $deletedEmailConflictId)->get()->getRow()->deleted_at);

        // Case B: Conflict on DNI only
        $deletedDniConflictId = $this->insertUserRecord(
            roleName: 'owner',
            firstName: 'Luis',
            lastName: 'Viejo',
            documentNumber: '25444555',
            email: 'luis.viejo.hu36@example.com',
            plainPassword: 'Password123!',
            deletedAt: '2026-10-02 10:00:00'
        );

        $this->insertUserRecord(
            roleName: 'owner',
            firstName: 'Luis',
            lastName: 'Nuevo',
            documentNumber: '25444555',
            email: 'luis.nuevo.hu36@example.com',
            plainPassword: 'Password123!'
        );

        $dniConflictResp = $this->postAsSessionWithCsrf(
            $adminSession,
            "admin/usuarios/reactivar/{$deletedDniConflictId}",
            ['confirmed' => '1', 'return_to' => 'index']
        );
        $dniConflictResp->assertRedirectTo('/admin/usuarios?include_deleted=1');
        $this->assertSame(UserController::REACTIVATION_DUPLICATE_DNI_MESSAGE, session()->getFlashdata('error'));
        $this->assertNotNull($this->db->table('users')->where('id', $deletedDniConflictId)->get()->getRow()->deleted_at);

        // Case C: Conflict on BOTH email and DNI
        $deletedBothConflictId = $this->insertUserRecord(
            roleName: 'tenant',
            firstName: 'Elena',
            lastName: 'Vieja',
            documentNumber: '28777666',
            email: 'elena.ambos.hu36@example.com',
            plainPassword: 'Password123!',
            deletedAt: '2026-10-03 10:00:00'
        );

        $this->insertUserRecord(
            roleName: 'tenant',
            firstName: 'Elena',
            lastName: 'Nueva',
            documentNumber: '28777666',
            email: 'elena.ambos.hu36@example.com',
            plainPassword: 'Password123!'
        );

        $bothConflictResp = $this->postAsSessionWithCsrf(
            $adminSession,
            "admin/usuarios/reactivar/{$deletedBothConflictId}",
            ['confirmed' => '1']
        );
        $bothConflictResp->assertRedirectTo("/admin/usuarios/historial/{$deletedBothConflictId}");
        $this->assertSame(UserController::REACTIVATION_DUPLICATE_BOTH_MESSAGE, session()->getFlashdata('error'));
        $this->assertNotNull($this->db->table('users')->where('id', $deletedBothConflictId)->get()->getRow()->deleted_at);

        // Case D: Duplicate email/DNI on another soft-deleted user does NOT block reactivation
        $this->insertUserRecord(
            roleName: 'tenant',
            firstName: 'Otra',
            lastName: 'Baja',
            documentNumber: '33111000',
            email: 'solo.baja.hu36@example.com',
            plainPassword: 'Password123!',
            deletedAt: '2026-09-01 10:00:00'
        );

        $reusableTargetId = $this->insertUserRecord(
            roleName: 'tenant',
            firstName: 'Misma',
            lastName: 'Persona',
            documentNumber: '33111000',
            email: 'solo.baja.hu36@example.com',
            plainPassword: 'Password123!',
            deletedAt: '2026-10-01 10:00:00'
        );

        $okResp = $this->postAsSessionWithCsrf(
            $adminSession,
            "admin/usuarios/reactivar/{$reusableTargetId}",
            ['confirmed' => '1']
        );
        $okResp->assertRedirectTo("/admin/usuarios/historial/{$reusableTargetId}");
        $this->assertSame(UserController::USER_REACTIVATED_MESSAGE, session()->getFlashdata('success'));
        $this->assertNull($this->db->table('users')->where('id', $reusableTargetId)->get()->getRow()->deleted_at);
    }

    public function testRejectsReactivatingAlreadyActiveOrMissingUserAndEnforcesCsrf(): void
    {
        $adminSession = $this->createAdminSession();

        $activeUserId = $this->insertUserRecord(
            roleName: 'owner',
            firstName: 'Activo',
            lastName: 'Vigente',
            documentNumber: '26888999',
            email: 'activo.vigente.hu36@example.com',
            plainPassword: 'Password123!'
        );

        // Already active user cannot be reactivated
        $alreadyActiveResp = $this->postAsSessionWithCsrf(
            $adminSession,
            "admin/usuarios/reactivar/{$activeUserId}",
            ['confirmed' => '1']
        );
        $alreadyActiveResp->assertRedirectTo("/admin/usuarios/historial/{$activeUserId}");
        $this->assertSame(UserController::USER_ALREADY_ACTIVE_MESSAGE, session()->getFlashdata('error'));

        // Missing user ID on history and reactivation redirects cleanly
        $missingHistory = $this->withSession($adminSession)->get('admin/usuarios/historial/999999');
        $missingHistory->assertRedirectTo('/admin/usuarios');
        $this->assertSame(UserController::USER_NOT_FOUND_MESSAGE, session()->getFlashdata('error'));

        $missingReactivate = $this->postAsSessionWithCsrf($adminSession, 'admin/usuarios/reactivar/999999', ['confirmed' => '1']);
        $missingReactivate->assertRedirectTo('/admin/usuarios');
        $this->assertSame(UserController::USER_NOT_FOUND_MESSAGE, session()->getFlashdata('error'));

        // POST without CSRF token is rejected by the global CSRF filter
        $deletedId = $this->insertUserRecord(
            roleName: 'tenant',
            firstName: 'Sin',
            lastName: 'Token',
            documentNumber: '36999111',
            email: 'sin.token.hu36@example.com',
            plainPassword: 'Password123!',
            deletedAt: '2026-11-01 10:00:00'
        );

        $this->expectException(SecurityException::class);
        $this->withSession($adminSession)->post("admin/usuarios/reactivar/{$deletedId}", ['confirmed' => '1']);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function nonAdminRolesProvider(): array
    {
        return [
            'employee is blocked from user history and reactivation' => ['employee', '/admin/dashboard'],
            'owner is blocked from user history and reactivation'    => ['owner', '/propietario/dashboard'],
            'tenant is blocked from user history and reactivation'   => ['tenant', '/inquilino/estado-cuenta'],
        ];
    }

    #[DataProvider('nonAdminRolesProvider')]
    public function testScenario5NonAdminRolesCannotViewHistoryOrReactivateUsers(
        string $roleName,
        string $expectedRedirect
    ): void {
        $actorId = $this->insertUserRecord(
            roleName: $roleName,
            firstName: 'Actor',
            lastName: ucfirst($roleName),
            documentNumber: (string) (41100000 + crc32($roleName) % 99999),
            email: "actor.{$roleName}.hu36@example.com",
            plainPassword: 'Password123!'
        );

        $deletedTargetId = $this->insertUserRecord(
            roleName: 'tenant',
            firstName: 'Objetivo',
            lastName: 'Baja',
            documentNumber: '38000999',
            email: 'objetivo.baja.hu36@example.com',
            plainPassword: 'Password123!',
            deletedAt: '2026-11-05 12:00:00'
        );

        $session = [
            'is_logged_in' => true,
            'user_id'      => $actorId,
            'user_email'   => "actor.{$roleName}.hu36@example.com",
            'user_name'    => 'Actor ' . ucfirst($roleName),
            'user_role'    => $roleName,
        ];

        $historyResp = $this->withSession($session)->get("admin/usuarios/historial/{$deletedTargetId}");
        $historyResp->assertRedirectTo($expectedRedirect);
        $this->assertSame(RoleFilter::FORBIDDEN_ROLE_MESSAGE, session()->getFlashdata('error'));

        $_SESSION       = [];
        $reactivateResp = $this->postAsSessionWithCsrf(
            $session,
            "admin/usuarios/reactivar/{$deletedTargetId}",
            ['confirmed' => '1']
        );
        $reactivateResp->assertRedirectTo($expectedRedirect);
        $this->assertSame(RoleFilter::FORBIDDEN_ROLE_MESSAGE, session()->getFlashdata('error'));

        // Target user remains untouched in the database
        $this->assertNotNull($this->db->table('users')->where('id', $deletedTargetId)->get()->getRow()->deleted_at);
    }

    public function testScenario5UnauthenticatedVisitorIsRedirectedToLogin(): void
    {
        $deletedId = $this->insertUserRecord(
            roleName: 'tenant',
            firstName: 'Visitante',
            lastName: 'Bloqueado',
            documentNumber: '39555444',
            email: 'visitante.hu36@example.com',
            plainPassword: 'Password123!',
            deletedAt: '2026-11-02 10:00:00'
        );

        $getHistory = $this->get("admin/usuarios/historial/{$deletedId}");
        $getHistory->assertRedirectTo('/auth/login');
        $this->assertSame(AuthFilter::AUTH_REQUIRED_MESSAGE, session()->getFlashdata('error'));

        $_SESSION       = [];
        $postReactivate = $this->postWithCsrf("admin/usuarios/reactivar/{$deletedId}", ['confirmed' => '1']);
        $postReactivate->assertRedirectTo('/auth/login');
        $this->assertSame(AuthFilter::AUTH_REQUIRED_MESSAGE, session()->getFlashdata('error'));

        $this->assertNotNull($this->db->table('users')->where('id', $deletedId)->get()->getRow()->deleted_at);
    }

    /**
     * @return array{is_logged_in: bool, user_id: int, user_email: string, user_name: string, user_role: string}
     */
    private function createAdminSession(): array
    {
        $adminId = $this->insertUserRecord(
            roleName: 'admin',
            firstName: 'Laura',
            lastName: 'Benítez',
            documentNumber: '27000999',
            email: 'admin.test.hu36@example.com',
            plainPassword: 'AdminPassword2026!'
        );

        return [
            'is_logged_in' => true,
            'user_id'      => $adminId,
            'user_email'   => 'admin.test.hu36@example.com',
            'user_name'    => 'Laura Benítez',
            'user_role'    => 'admin',
        ];
    }

    /**
     * @param array<string, mixed>  $sessionData
     * @param array<string, string> $postData
     */
    private function postAsSessionWithCsrf(array $sessionData, string $uri, array $postData)
    {
        $tokenName = csrf_token();
        $tokenHash = csrf_hash();

        return $this->withSession(array_merge($sessionData, [
            $tokenName => $tokenHash,
        ]))->post($uri, array_merge($postData, [
            $tokenName => $tokenHash,
        ]));
    }

    /**
     * @param array<string, string> $postData
     */
    private function postWithCsrf(string $uri, array $postData)
    {
        $tokenName = csrf_token();
        $tokenHash = csrf_hash();

        return $this->withSession([
            $tokenName => $tokenHash,
        ])->post($uri, array_merge($postData, [
            $tokenName => $tokenHash,
        ]));
    }

    private function insertUserRecord(
        string $roleName,
        string $firstName,
        string $lastName,
        string $documentNumber,
        string $email,
        string $plainPassword,
        ?string $deletedAt = null
    ): int {
        $role = $this->db->table('roles')->where('name', $roleName)->get()->getRow();
        $this->assertNotNull($role, "Role {$roleName} must exist");

        $now = date('Y-m-d H:i:s');

        $this->db->table('users')->insert([
            'role_id'         => $role->id,
            'first_name'      => $firstName,
            'last_name'       => $lastName,
            'document_number' => $documentNumber,
            'email'           => $email,
            'phone'           => '2994000000',
            'address'         => 'Dirección de prueba 123',
            'password_hash'   => password_hash($plainPassword, PASSWORD_BCRYPT),
            'created_at'      => $now,
            'updated_at'      => $now,
            'deleted_at'      => $deletedAt,
        ]);

        return (int) $this->db->insertID();
    }

    private function insertProperty(
        int $ownerId,
        string $address,
        string $city,
        ?string $deletedAt = null,
        ?int $reviewedBy = null
    ): int {
        $now = date('Y-m-d H:i:s');

        $this->db->table('properties')->insert([
            'owner_id'        => $ownerId,
            'address'         => $address,
            'city'            => $city,
            'type'            => 'apartment',
            'rooms'           => 2,
            'base_rent'       => 420000.00,
            'status'          => 'available',
            'approval_status' => 'approved',
            'reviewed_by'     => $reviewedBy,
            'reviewed_at'     => $reviewedBy !== null ? $now : null,
            'created_at'      => $now,
            'updated_at'      => $now,
            'deleted_at'      => $deletedAt,
        ]);

        return (int) $this->db->insertID();
    }

    private function insertContract(
        int $propertyId,
        int $tenantId,
        int $ownerId,
        string $startDate,
        string $endDate,
        float $monthlyRent,
        string $status = 'in_force'
    ): int {
        $now = date('Y-m-d H:i:s');

        $this->db->table('contracts')->insert([
            'property_id'               => $propertyId,
            'tenant_id'                 => $tenantId,
            'owner_id'                  => $ownerId,
            'start_date'                => $startDate,
            'end_date'                  => $endDate,
            'monthly_rent'              => $monthlyRent,
            'update_percentage'         => 10.00,
            'due_day'                   => 10,
            'commission_percentage'     => 8.00,
            'late_fee_daily_percentage' => 0.50,
            'status'                    => $status,
            'created_at'                => $now,
            'updated_at'                => $now,
        ]);

        return (int) $this->db->insertID();
    }

    private function insertInstallment(
        int $contractId,
        int $number,
        string $period,
        string $dueDate,
        float $baseAmount,
        float $lateFee,
        string $status
    ): int {
        $now = date('Y-m-d H:i:s');

        $this->db->table('installments')->insert([
            'contract_id' => $contractId,
            'number'      => $number,
            'period'      => $period,
            'due_date'    => $dueDate,
            'base_amount' => $baseAmount,
            'late_fee'    => $lateFee,
            'status'      => $status,
            'created_at'  => $now,
            'updated_at'  => $now,
        ]);

        return (int) $this->db->insertID();
    }

    private function insertPayment(
        int $installmentId,
        float $amount,
        string $paidOn,
        string $status,
        ?int $resolvedBy
    ): int {
        $now = date('Y-m-d H:i:s');

        $this->db->table('payments')->insert([
            'installment_id'   => $installmentId,
            'amount'           => $amount,
            'paid_on'          => $paidOn,
            'method'           => 'bank_transfer',
            'reference_number' => 'TRF-HU36-' . $installmentId,
            'status'           => $status,
            'resolved_by'      => $resolvedBy,
            'resolved_at'      => $resolvedBy !== null ? $now : null,
            'created_at'       => $now,
            'updated_at'       => $now,
        ]);

        return (int) $this->db->insertID();
    }

    private function insertRentalRequest(
        int $propertyId,
        int $tenantId,
        string $status,
        ?int $resolvedBy,
        ?int $contractId
    ): int {
        $now = date('Y-m-d H:i:s');

        $this->db->table('rental_requests')->insert([
            'property_id'        => $propertyId,
            'tenant_id'          => $tenantId,
            'desired_start_date' => '2026-06-01',
            'desired_months'     => 24,
            'contact_phone'      => '2994000000',
            'message'            => 'Solicitud de prueba HU-36',
            'status'             => $status,
            'resolved_by'        => $resolvedBy,
            'resolved_at'        => $resolvedBy !== null ? $now : null,
            'contract_id'        => $contractId,
            'created_at'         => $now,
            'updated_at'         => $now,
        ]);

        return (int) $this->db->insertID();
    }
}

