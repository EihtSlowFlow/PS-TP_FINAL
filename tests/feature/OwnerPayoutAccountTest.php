<?php

use App\Controllers\ProfileController;
use App\Database\Seeds\RoleSeeder;
use App\Filters\AuthFilter;
use App\Filters\RoleFilter;
use App\Models\OwnerPayoutAccountModel;
use App\Models\SettlementModel;
use CodeIgniter\I18n\Time;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Libraries\SettlementFixtures;

/**
 * Acceptance tests for HU-35: the owner loads the bank account where they receive their settlements, protected by
 * their current password, and the administrator sees it (or a warning) when recording the transfer (HU-20).
 *
 * @internal
 */
final class OwnerPayoutAccountTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;
    use SettlementFixtures;

    protected $namespace = 'App';
    protected $seed      = RoleSeeder::class;

    private const URL          = 'perfil/datos-cobro';
    private const VALID_CBU    = '0110599520000001234567';
    private const VALID_ACCOUNT = [
        'bank_name'               => '  Banco de la   Nación Argentina ',
        'account_holder'          => 'Lucía  Fernández',
        'cbu'                     => '0110 5995-2000.0001 234567',
        'alias'                   => 'casa.sol-rio',
        'payout_current_password' => 'Secret123!',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $_SESSION                 = [];
        $this->settlementSequence = 0;
        Time::setTestNow('2026-11-30 10:00:00');
    }

    protected function tearDown(): void
    {
        Time::setTestNow();
        $_SESSION = [];

        parent::tearDown();
    }

    public function testTheOwnerSeesTheSectionAndAWarningWhileTheAccountIsMissing(): void
    {
        [, $session] = $this->makeSettlementUser('owner');

        $page = $this->withSession($session)->get('perfil');
        $page->assertStatus(200);
        $page->assertSeeElement('#datos-cobro');
        $page->assertSeeElement('#payout-account-form');
        $page->assertSeeElement('#payout-missing-notice');
        $page->assertSee('Sin cuenta de cobro');
        $page->assertSee(site_url(self::URL));
        $page->assertDontSeeElement('#payout-summary');
    }

    /**
     * Scenario 1: the owner loads the account; it is stored normalized and the profile shows it.
     */
    public function testTheOwnerSavesTheAccountWithTheCurrentPassword(): void
    {
        [$ownerId, $session] = $this->makeSettlementUser('owner');

        $response = $this->postWithCsrf($session, self::URL, self::VALID_ACCOUNT);
        $response->assertRedirectTo(site_url('perfil#datos-cobro'));
        $this->assertSame(ProfileController::PAYOUT_UPDATED_MESSAGE, session()->getFlashdata('success'));

        $rows = $this->db->table('owner_payout_accounts')->where('user_id', $ownerId)->get()->getResultArray();
        $this->assertCount(1, $rows);
        $this->assertSame('Banco de la Nación Argentina', $rows[0]['bank_name']);
        $this->assertSame('Lucía Fernández', $rows[0]['account_holder']);
        $this->assertSame(self::VALID_CBU, $rows[0]['cbu']);
        $this->assertSame('CASA.SOL-RIO', $rows[0]['alias']);
        $this->assertSame('2026-11-30 10:00:00', $rows[0]['created_at']);

        // The password never goes back to the session as old input.
        $old = session()->getFlashdata('_ci_old_input');
        $this->assertFalse(is_array($old) && isset($old['post']['payout_current_password']));

        $_SESSION = [];
        $page     = $this->withSession($session)->get('perfil');
        $page->assertSeeElement('#payout-summary');
        $page->assertSee('Cuenta cargada');
        $page->assertSee('01105995 20000001234567');
        $page->assertSee('CASA.SOL-RIO');
        $page->assertDontSeeElement('#payout-missing-notice');
    }

    public function testSavingAgainReplacesTheAccountAndAnEmptyAliasIsStoredAsNull(): void
    {
        [$ownerId, $session] = $this->makeSettlementUser('owner');
        $this->makePayoutAccount($ownerId);

        $this->postWithCsrf($session, self::URL, [
            'alias' => '',
            'cbu'   => '2850590940090418135201',
        ] + self::VALID_ACCOUNT)->assertSessionHas('success');

        $rows = $this->db->table('owner_payout_accounts')->where('user_id', $ownerId)->get()->getResultArray();
        $this->assertCount(1, $rows);
        $this->assertSame('2850590940090418135201', $rows[0]['cbu']);
        $this->assertNull($rows[0]['alias']);
        $this->assertSame('2026-11-01 10:00:00', $rows[0]['created_at']);
        $this->assertSame('2026-11-30 10:00:00', $rows[0]['updated_at']);
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: string, 2: string}>
     */
    public static function invalidAccountProvider(): array
    {
        return [
            'short CBU'            => [['cbu' => '011059952000000123456'], 'cbu', 'exactamente 22 dígitos'],
            'long CBU'             => [['cbu' => '01105995200000012345678'], 'cbu', 'exactamente 22 dígitos'],
            'CBU with letters'     => [['cbu' => '01105995200000012345AB'], 'cbu', 'exactamente 22 dígitos'],
            'missing CBU'          => [['cbu' => '   '], 'cbu', 'Ingresá el CBU'],
            'short alias'          => [['alias' => 'abc.d'], 'alias', 'entre 6 y 20 caracteres'],
            'long alias'           => [['alias' => str_repeat('a', 21)], 'alias', 'entre 6 y 20 caracteres'],
            'alias with spaces'    => [['alias' => 'casa sol rio'], 'alias', 'letras, números, puntos o guiones'],
            'alias with symbols'   => [['alias' => 'casa_sol!rio'], 'alias', 'letras, números, puntos o guiones'],
            'empty holder'         => [['account_holder' => '  '], 'account_holder', 'Ingresá el titular'],
            'empty bank'           => [['bank_name' => ''], 'bank_name', 'Ingresá el banco'],
            'bank too long'        => [['bank_name' => str_repeat('B', 101)], 'bank_name', 'No puede superar los 100 caracteres'],
            'holder too long'      => [['account_holder' => str_repeat('T', 151)], 'account_holder', 'No puede superar los 150 caracteres'],
            'wrong password'       => [['payout_current_password' => 'Otra123!'], 'payout_current_password', ProfileController::CURRENT_PASSWORD_ERROR],
            'missing password'     => [['payout_current_password' => ''], 'payout_current_password', 'Ingresá tu contraseña actual'],
        ];
    }

    /**
     * Scenario 2: invalid data or a wrong password is rejected with the error of each field, and the saved account is
     * not modified.
     *
     * @param array<string, string> $override
     */
    #[DataProvider('invalidAccountProvider')]
    public function testInvalidDataIsRejectedWithoutTouchingTheSavedAccount(array $override, string $field, string $message): void
    {
        [$ownerId, $session] = $this->makeSettlementUser('owner');
        $this->makePayoutAccount($ownerId);
        $before = $this->db->table('owner_payout_accounts')->where('user_id', $ownerId)->get()->getRowArray();

        $response = $this->postWithCsrf($session, self::URL, $override + self::VALID_ACCOUNT);
        $response->assertRedirectTo(site_url('perfil#datos-cobro'));
        $this->assertSame(ProfileController::PAYOUT_VALIDATION_MESSAGE, session()->getFlashdata('error'));

        $errors = session()->getFlashdata('errors');
        $this->assertIsArray($errors);
        $this->assertArrayHasKey($field, $errors);
        $this->assertStringContainsString($message, $errors[$field]);

        $this->assertSame($before, $this->db->table('owner_payout_accounts')->where('user_id', $ownerId)->get()->getRowArray());
    }

    public function testEveryInvalidFieldIsReportedAndShownNextToItsInput(): void
    {
        [$ownerId, $session] = $this->makeSettlementUser('owner');

        $this->postWithCsrf($session, self::URL, [
            'bank_name'               => '',
            'account_holder'          => '',
            'cbu'                     => '123',
            'alias'                   => 'x',
            'payout_current_password' => 'Clave-Equivocada-77',
        ]);

        $errors = session()->getFlashdata('errors');
        $this->assertSame(['bank_name', 'account_holder', 'cbu', 'alias', 'payout_current_password'], array_keys($errors));
        $this->assertSame(0, $this->db->table('owner_payout_accounts')->where('user_id', $ownerId)->countAllResults());

        $page = $this->withSession()->get('perfil');
        $page->assertStatus(200);

        foreach (array_keys($errors) as $field) {
            $page->assertSeeElement('#' . $field . '-error');
        }

        // What was typed comes back, except the password.
        $page->assertSeeInField('cbu', '123');
        $page->assertSeeElement('#payout_current_password');
        $page->assertDontSee('Clave-Equivocada-77');
    }

    /**
     * Scenario 5: a tenant has no payout section and cannot load one; the staff cannot use the owner's form either.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function nonOwnerProvider(): array
    {
        return [
            'tenant'   => ['tenant', '/inquilino/estado-cuenta'],
            'admin'    => ['admin', '/admin/dashboard'],
            'employee' => ['employee', '/admin/dashboard'],
        ];
    }

    #[DataProvider('nonOwnerProvider')]
    public function testOnlyTheOwnerCanLoadAPayoutAccount(string $role, string $redirect): void
    {
        [$userId, $session] = $this->makeSettlementUser($role);

        $this->postWithCsrf($session, self::URL, self::VALID_ACCOUNT)->assertRedirectTo($redirect);
        $this->assertSame(RoleFilter::FORBIDDEN_ROLE_MESSAGE, session()->getFlashdata('error'));
        $this->assertSame(0, $this->db->table('owner_payout_accounts')->countAllResults());

        if ($role === 'tenant') {
            $_SESSION = [];
            $page     = $this->withSession($session)->get('perfil');
            $page->assertStatus(200);
            $page->assertDontSeeElement('#datos-cobro');
            $page->assertDontSee('Datos de cobro');
        }
    }

    public function testAVisitorIsSentToTheLogin(): void
    {
        $this->postWithCsrf([], self::URL, self::VALID_ACCOUNT)->assertRedirectTo('/auth/login');
        $this->assertSame(AuthFilter::AUTH_REQUIRED_MESSAGE, session()->getFlashdata('error'));
        $this->assertSame(0, $this->db->table('owner_payout_accounts')->countAllResults());
    }

    public function testTheFormRequiresTheCsrfToken(): void
    {
        [, $session] = $this->makeSettlementUser('owner');

        try {
            $this->withSession($session)->post(self::URL, self::VALID_ACCOUNT);
        } catch (Throwable) {
            // The CSRF filter rejects the request, by redirecting back or by throwing, depending on the configuration.
        }

        $this->assertSame(0, $this->db->table('owner_payout_accounts')->countAllResults());
    }

    /**
     * Scenario 3: the administrator sees the bank, the holder, the alias and the CBU in the detail of a pending
     * settlement.
     */
    public function testTheAdministratorSeesTheAccountInThePendingSettlement(): void
    {
        [$ownerId]        = $this->makeSettlementUser('owner');
        [, $adminSession] = $this->makeSettlementUser('admin');
        $this->makePayoutAccount($ownerId);
        $settlement = $this->makeSettlement($ownerId, 'San Martín 322', '780000.00', '8.00');

        $page = $this->withSession($adminSession)->get('admin/liquidaciones/' . $settlement['id']);
        $page->assertStatus(200);
        $page->assertSeeElement('#settlement-payout-account');
        $page->assertSee('Banco Galicia');
        $page->assertSee('Ricardo Sosa');
        $page->assertSee('CASA.SOL.RIO');
        $page->assertSee('00701822 30004018291042');
        $page->assertDontSeeElement('#settlement-payout-missing');
    }

    /**
     * Scenario 4: without an account the administrator gets a warning, the transfer can still be recorded, and the
     * owner sees a notice in their panel.
     */
    public function testAMissingAccountWarnsButDoesNotBlockTheTransfer(): void
    {
        [$ownerId, $ownerSession] = $this->makeSettlementUser('owner');
        [, $adminSession]         = $this->makeSettlementUser('admin');
        $settlement               = $this->makeSettlement($ownerId, 'Lavalle 910', '500000.00', '8.00');

        $page = $this->withSession($adminSession)->get('admin/liquidaciones/' . $settlement['id']);
        $page->assertStatus(200);
        $page->assertSeeElement('#settlement-payout-missing');
        $page->assertSee('Sin cuenta de cobro cargada');
        $page->assertSeeElement('#settlement-transfer-form');

        $_SESSION = [];
        $this->postWithCsrf($adminSession, 'admin/liquidaciones/' . $settlement['id'] . '/transferencia', [
            'transferred_at'   => '2026-11-28',
            'operation_number' => 'TRF-SIN-CUENTA',
        ])->assertSessionHas('success');
        $this->assertSame(
            SettlementModel::STATUS_TRANSFERRED,
            $this->db->table('settlements')->where('id', $settlement['id'])->get()->getRowArray()['status']
        );

        $_SESSION  = [];
        $dashboard = $this->withSession($ownerSession)->get('propietario/dashboard');
        $dashboard->assertStatus(200);
        $dashboard->assertSeeElement('#payout-account-missing-alert');
        $dashboard->assertSee(site_url('perfil') . '#datos-cobro');

        $this->makePayoutAccount($ownerId);
        $_SESSION = [];
        $this->withSession($ownerSession)->get('propietario/dashboard')->assertDontSeeElement('#payout-account-missing-alert');
    }

    /**
     * Scenario 5: the tenant of the contract and the visitors never see the owner's payout data.
     */
    public function testTenantsAndVisitorsNeverSeeThePayoutData(): void
    {
        [$ownerId] = $this->makeSettlementUser('owner');
        $this->makePayoutAccount($ownerId, '0070182230004018291042', 'SECRETO.ALIAS');
        $settlement = $this->makeSettlement($ownerId, 'Belgrano 1250', '420000.00', '10.00');

        $tenantSession = [
            'is_logged_in' => true,
            'user_id'      => $settlement['tenant_id'],
            'user_role'    => 'tenant',
            'user_name'    => 'Tenant',
            'user_email'   => 'tenant@settlements.example.test',
        ];

        $pages = [
            [$tenantSession, 'inquilino/estado-cuenta'],
            [$tenantSession, 'inquilino/contratos'],
            [$tenantSession, 'inquilino/contratos/' . $settlement['contract_id']],
            [$tenantSession, 'perfil'],
            [[], '/'],
            [[], 'catalogo-inmuebles'],
        ];

        foreach ($pages as [$session, $url]) {
            $_SESSION = [];
            $body     = (string) $this->withSession($session)->get($url)->getBody();

            $this->assertStringNotContainsString('0070182230004018291042', $body, $url);
            $this->assertStringNotContainsString('00701822 30004018291042', $body, $url);
            $this->assertStringNotContainsString('SECRETO.ALIAS', $body, $url);
        }
    }

    public function testTheModelHelpersMaskAndGroupTheCbu(): void
    {
        $this->assertSame('•••• 1042', OwnerPayoutAccountModel::maskCbu('0070182230004018291042'));
        $this->assertSame('00701822 30004018291042', OwnerPayoutAccountModel::formatCbu('0070182230004018291042'));
        $this->assertSame([], OwnerPayoutAccountModel::validateAccount(OwnerPayoutAccountModel::normalize(self::VALID_ACCOUNT)));

        // Control characters never reach the controller (CodeIgniter's InvalidChars filter rejects them first), but the
        // model rejects them too, for any other caller.
        $errors = OwnerPayoutAccountModel::validateAccount([
            'bank_name'      => "Banco\x7FGalicia",
            'account_holder' => 'Ricardo Sosa',
            'cbu'            => self::VALID_CBU,
            'alias'          => '',
        ]);
        $this->assertSame(['bank_name' => 'El campo tiene caracteres no válidos.'], $errors);
    }
}
