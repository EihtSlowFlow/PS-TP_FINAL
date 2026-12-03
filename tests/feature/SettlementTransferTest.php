<?php

use App\Controllers\SettlementController;
use App\Database\Seeds\RoleSeeder;
use App\Filters\RoleFilter;
use App\Models\InstallmentModel;
use App\Models\PaymentModel;
use App\Models\SettlementModel;
use CodeIgniter\I18n\Time;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Acceptance tests for HU-20: the administrator records the bank transfer of a settlement to its owner, which closes
 * the settlement and takes its net out of the pending balance.
 *
 * @internal
 */
final class SettlementTransferTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $namespace = 'App';
    protected $seed      = RoleSeeder::class;

    private const TODAY        = '2026-11-30';
    private const GENERATED_AT = '2026-11-20 10:00:00';
    private const LIST_URL     = 'admin/liquidaciones';

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $_SESSION       = [];
        $this->sequence = 0;
        Time::setTestNow(self::TODAY . ' 10:00:00');
    }

    protected function tearDown(): void
    {
        Time::setTestNow();
        $_SESSION = [];

        parent::tearDown();
    }

    public function testRegisteringTheTransferClosesTheSettlementAndTakesItOutOfThePendingBalance(): void
    {
        [, $adminSession] = $this->createUserSession('admin');
        $settlement       = $this->createSettlement('San Martín 322', '780000.00', '8.00');

        $model = model(SettlementModel::class);
        $this->assertSame(['count' => 1, 'amount' => '717600.00'], $model->pendingBalance());

        $response = $this->postAs($adminSession, $this->transferUrl($settlement['id']), [
            'transferred_at'   => '2026-11-28',
            'operation_number' => '  0098231456 / TRF-88129  ',
        ]);

        $response->assertRedirectTo(site_url(self::LIST_URL . '/' . $settlement['id']));
        $this->assertStringContainsString('Transferencia registrada', (string) session()->getFlashdata('success'));

        $row = $this->settlementRow($settlement['id']);
        $this->assertSame(SettlementModel::STATUS_TRANSFERRED, $row['status']);
        $this->assertSame('2026-11-28', $row['transferred_at']);
        // The operation number is stored trimmed.
        $this->assertSame('0098231456 / TRF-88129', $row['operation_number']);
        $this->assertSame(self::TODAY . ' 10:00:00', $row['updated_at']);
        // The amounts are never touched.
        $this->assertSame('780000.00', $row['gross_amount']);
        $this->assertSame('62400.00', $row['commission_amount']);
        $this->assertSame('717600.00', $row['net_amount']);

        // Scenario 1: the amount no longer counts in the pending balance.
        $this->assertSame(['count' => 0, 'amount' => '0.00'], $model->pendingBalance());

        // The detail now shows the transfer, read only, and no form.
        $_SESSION = [];
        $page     = $this->withSession($adminSession)->get(self::LIST_URL . '/' . $settlement['id']);
        $page->assertStatus(200);
        $page->assertSee('Transferida');
        $page->assertSeeElement('#settlement-transfer-data');
        $page->assertSee('28/11/2026');
        $page->assertSee('0098231456 / TRF-88129');
        $page->assertDontSeeElement('#settlement-transfer-form');
    }

    public function testThePendingBalanceOnlyCountsTheSettlementsNotTransferred(): void
    {
        [, $adminSession] = $this->createUserSession('admin');
        $first            = $this->createSettlement('Mitre 845', '650000.00', '10.00');
        $second           = $this->createSettlement('Belgrano 1250', '420000.00', '10.00');
        $this->createSettlement('Moreno 560', '390000.00', '10.00', $second['owner_id']);

        $model = model(SettlementModel::class);
        $this->assertSame(['count' => 3, 'amount' => '1314000.00'], $model->pendingBalance());
        $this->assertSame(['count' => 2, 'amount' => '729000.00'], $model->pendingBalance($second['owner_id']));

        $this->postAs($adminSession, $this->transferUrl($second['id']), [
            'transferred_at'   => self::TODAY,
            'operation_number' => 'TRF-2',
        ])->assertSessionHas('success');

        $this->assertSame(['count' => 2, 'amount' => '936000.00'], $model->pendingBalance());
        $this->assertSame(['count' => 1, 'amount' => '351000.00'], $model->pendingBalance($second['owner_id']));
        $this->assertSame(['count' => 1, 'amount' => '585000.00'], $model->pendingBalance($first['owner_id']));

        // The listing shows the same balance and what was transferred.
        $_SESSION = [];
        $page     = $this->withSession($adminSession)->get(self::LIST_URL);
        $page->assertStatus(200);
        $this->assertSame('$ 936.000', $this->textOf($page, 'kpi-pending'));
        $this->assertSame('2 liquidaciones a transferir', $this->textOf($page, 'kpi-pending-count'));
        $this->assertSame('$ 378.000', $this->textOf($page, 'kpi-transferred'));
        $this->assertSame('$ 146.000', $this->textOf($page, 'kpi-commission'));
        $page->assertSee('Moreno 560');
        $this->assertSame(3, substr_count($page->getBody(), 'data-settlement-id='));
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: string, 2: string}>
     */
    public static function invalidTransferProvider(): array
    {
        $tooLong = str_repeat('9', SettlementModel::OPERATION_NUMBER_MAX_LENGTH + 1);

        return [
            'missing date'              => [['transferred_at' => '', 'operation_number' => 'TRF-1'], 'transferred_at', 'Ingresá la fecha'],
            'not a date'                => [['transferred_at' => 'ayer', 'operation_number' => 'TRF-1'], 'transferred_at', 'no es válida'],
            'impossible date'           => [['transferred_at' => '2026-02-30', 'operation_number' => 'TRF-1'], 'transferred_at', 'no es válida'],
            'other format'              => [['transferred_at' => '28/11/2026', 'operation_number' => 'TRF-1'], 'transferred_at', 'no es válida'],
            'future date'               => [['transferred_at' => '2026-12-01', 'operation_number' => 'TRF-1'], 'transferred_at', 'no puede ser futura'],
            'before the settlement'     => [['transferred_at' => '2026-11-19', 'operation_number' => 'TRF-1'], 'transferred_at', 'anterior a la generación de la liquidación (20/11/2026)'],
            'missing operation number'  => [['transferred_at' => '2026-11-28', 'operation_number' => ''], 'operation_number', 'Ingresá el número de operación'],
            'blank operation number'    => [['transferred_at' => '2026-11-28', 'operation_number' => "   \t "], 'operation_number', 'Ingresá el número de operación'],
            'too long operation number' => [['transferred_at' => '2026-11-28', 'operation_number' => $tooLong], 'operation_number', 'no puede superar los 100 caracteres'],
            'control characters'        => [['transferred_at' => '2026-11-28', 'operation_number' => "TRF\n1"], 'operation_number', 'caracteres no válidos'],
        ];
    }

    /**
     * Scenario 2: missing or invalid data is rejected, the errors are shown and the settlement is not touched.
     *
     * @param array<string, string> $post
     */
    #[DataProvider('invalidTransferProvider')]
    public function testIncompleteOrInvalidDataIsRejected(array $post, string $field, string $message): void
    {
        [, $adminSession] = $this->createUserSession('admin');
        $settlement       = $this->createSettlement('Lavalle 910', '500000.00', '8.00');

        $response = $this->postAs($adminSession, $this->transferUrl($settlement['id']), $post);
        $response->assertRedirectTo(site_url(self::LIST_URL . '/' . $settlement['id']));
        $this->assertSame(SettlementController::INVALID_TRANSFER_MESSAGE, session()->getFlashdata('error'));

        $errors = session()->getFlashdata('errors');
        $this->assertIsArray($errors);
        $this->assertArrayHasKey($field, $errors);
        $this->assertStringContainsString($message, $errors[$field]);

        $row = $this->settlementRow($settlement['id']);
        $this->assertSame(SettlementModel::STATUS_PENDING_TRANSFER, $row['status']);
        $this->assertNull($row['transferred_at']);
        $this->assertNull($row['operation_number']);
        $this->assertSame(self::GENERATED_AT, $row['updated_at']);
    }

    public function testBothFieldsMissingReportsBothErrorsOnTheForm(): void
    {
        [, $adminSession] = $this->createUserSession('admin');
        $settlement       = $this->createSettlement('Laprida 123', '500000.00', '8.00');

        $this->postAs($adminSession, $this->transferUrl($settlement['id']), [])->assertSessionHas('errors');
        $errors = session()->getFlashdata('errors');
        $this->assertSame(['transferred_at', 'operation_number'], array_keys($errors));

        // The page the request goes back to shows each error next to its field and keeps the form.
        $page = $this->withSession()->get(self::LIST_URL . '/' . $settlement['id']);
        $page->assertStatus(200);
        $page->assertSeeElement('#settlement-transfer-form');
        $page->assertSeeElement('#transferred_at-error');
        $page->assertSeeElement('#operation_number-error');
    }

    /**
     * Scenario 3: a settlement already transferred cannot be transferred again nor modified.
     */
    public function testATransferredSettlementCannotBeTransferredAgain(): void
    {
        [, $adminSession] = $this->createUserSession('admin');
        $settlement       = $this->createSettlement('Rivadavia 77', '500000.00', '8.00');

        $this->postAs($adminSession, $this->transferUrl($settlement['id']), [
            'transferred_at'   => '2026-11-25',
            'operation_number' => 'TRF-FIRST',
        ])->assertSessionHas('success');

        $_SESSION = [];
        $second   = $this->postAs($adminSession, $this->transferUrl($settlement['id']), [
            'transferred_at'   => self::TODAY,
            'operation_number' => 'TRF-SECOND',
        ]);
        $second->assertRedirectTo(site_url(self::LIST_URL . '/' . $settlement['id']));
        $this->assertSame(SettlementController::ALREADY_TRANSFERRED_MESSAGE, session()->getFlashdata('error'));

        // Even an incomplete second attempt is reported as "already transferred", not as a data error.
        $_SESSION = [];
        $this->postAs($adminSession, $this->transferUrl($settlement['id']), []);
        $this->assertSame(SettlementController::ALREADY_TRANSFERRED_MESSAGE, session()->getFlashdata('error'));

        $row = $this->settlementRow($settlement['id']);
        $this->assertSame(SettlementModel::STATUS_TRANSFERRED, $row['status']);
        $this->assertSame('2026-11-25', $row['transferred_at']);
        $this->assertSame('TRF-FIRST', $row['operation_number']);

        $result = model(SettlementModel::class)->registerTransfer($settlement['id'], [
            'transferred_at'   => self::TODAY,
            'operation_number' => 'TRF-MODEL',
        ], self::TODAY);
        $this->assertSame(SettlementModel::ERROR_ALREADY_TRANSFERRED, $result['error']);
        $this->assertSame('TRF-FIRST', $this->settlementRow($settlement['id'])['operation_number']);
    }

    public function testTheTransferMayBeDatedTheDayTheSettlementWasGenerated(): void
    {
        [, $adminSession] = $this->createUserSession('admin');
        $settlement       = $this->createSettlement('Junín 45', '500000.00', '8.00');

        $this->postAs($adminSession, $this->transferUrl($settlement['id']), [
            'transferred_at'   => substr(self::GENERATED_AT, 0, 10),
            'operation_number' => 'TRF-SAME-DAY',
        ])->assertSessionHas('success');

        $this->assertSame('2026-11-20', $this->settlementRow($settlement['id'])['transferred_at']);
    }

    public function testTheDetailShowsTheBreakdownTheInstallmentsAndTheForm(): void
    {
        [, $adminSession] = $this->createUserSession('admin');
        $settlement       = $this->createSettlement('San Martín 322', '780000.00', '8.00');

        $page = $this->withSession($adminSession)->get(self::LIST_URL . '/' . $settlement['id']);
        $page->assertStatus(200);
        $page->assertSee('Liquidación #' . $settlement['id']);
        $page->assertSee('Pendiente de transferencia');
        $this->assertSame('$ 780.000', $this->textOf($page, 'breakdown-gross'));
        $this->assertSame('− $ 62.400', $this->textOf($page, 'breakdown-commission'));
        $this->assertSame('$ 717.600', $this->textOf($page, 'breakdown-net'));
        $page->assertSee('8 %');
        $page->assertSee('data-installment-id="' . $settlement['installment_id'] . '"');
        $page->assertSeeElement('#settlement-transfer-form');
        $page->assertSee('max="' . self::TODAY . '"');
        $page->assertSee('min="2026-11-20"');
        $page->assertSeeInField('transferred_at', self::TODAY);
        $page->assertSee(site_url(self::LIST_URL . '/' . $settlement['id'] . '/transferencia'));
    }

    public function testAnUnknownSettlementGoesBackToTheListing(): void
    {
        [, $adminSession] = $this->createUserSession('admin');

        $this->withSession($adminSession)->get(self::LIST_URL . '/999')
            ->assertRedirectTo(site_url(self::LIST_URL));
        $this->assertSame(SettlementController::SETTLEMENT_NOT_FOUND_MESSAGE, session()->getFlashdata('error'));

        $_SESSION = [];
        $this->postAs($adminSession, $this->transferUrl(999), [
            'transferred_at'   => self::TODAY,
            'operation_number' => 'TRF-X',
        ])->assertRedirectTo(site_url(self::LIST_URL));
        $this->assertSame(SettlementController::SETTLEMENT_NOT_FOUND_MESSAGE, session()->getFlashdata('error'));
    }

    public function testTheListingFiltersByOwnerStatusAndPeriod(): void
    {
        [, $adminSession] = $this->createUserSession('admin');
        $october          = $this->createSettlement('Primero 1', '500000.00', '10.00', null, '2026-10-01');
        $november         = $this->createSettlement('Segundo 2', '300000.00', '10.00', null, '2026-11-01');
        model(SettlementModel::class)->registerTransfer($october['id'], [
            'transferred_at'   => self::TODAY,
            'operation_number' => 'TRF-OCT',
        ], self::TODAY);

        $byStatus = $this->withSession($adminSession)->get(self::LIST_URL . '?status=' . SettlementModel::STATUS_PENDING_TRANSFER);
        $byStatus->assertStatus(200);
        $byStatus->assertSee('Segundo 2');
        $byStatus->assertDontSee('Primero 1');
        $byStatus->assertSeeElement('#kpi-filter-note');

        $_SESSION = [];
        $byPeriod = $this->withSession($adminSession)->get(self::LIST_URL . '?period=2026-10');
        $byPeriod->assertSee('Primero 1');
        $byPeriod->assertDontSee('Segundo 2');
        $byPeriod->assertSee('op. TRF-OCT');

        $_SESSION = [];
        $byDocument = $this->withSession($adminSession)->get(self::LIST_URL . '?q=' . $november['owner_document']);
        $byDocument->assertSee('Segundo 2');
        $byDocument->assertDontSee('Primero 1');

        $_SESSION = [];
        $none = $this->withSession($adminSession)->get(self::LIST_URL . '?q=' . urlencode('100%'));
        $none->assertSeeElement('#settlements-empty');

        $_SESSION = [];
        $invalid = $this->withSession($adminSession)->get(self::LIST_URL . '?status=paid&period=2026-13');
        $invalid->assertStatus(200);
        $invalid->assertSee(SettlementController::INVALID_STATUS_FILTER_MESSAGE);
        $invalid->assertSee(SettlementController::INVALID_PERIOD_FILTER_MESSAGE);
        $invalid->assertSee('Primero 1');
        $invalid->assertSee('Segundo 2');
    }

    public function testTheListingWithoutSettlementsSaysSo(): void
    {
        [, $adminSession] = $this->createUserSession('admin');

        $page = $this->withSession($adminSession)->get(self::LIST_URL);
        $page->assertStatus(200);
        $page->assertSeeElement('#settlements-empty');
        $page->assertSee('Todavía no hay liquidaciones generadas.');
        $this->assertSame('$ 0', $this->textOf($page, 'kpi-pending'));
        $page->assertSee(site_url(self::LIST_URL . '/generar'));
    }

    public function testTheMenuEntryLeadsToTheListing(): void
    {
        [, $adminSession]    = $this->createUserSession('admin');
        [, $employeeSession] = $this->createUserSession('employee');

        $this->withSession($adminSession)->get('admin/dashboard')
            ->assertSee('href="' . site_url(self::LIST_URL) . '"');

        $_SESSION = [];
        $this->withSession($employeeSession)->get('admin/inmuebles')
            ->assertDontSee('href="' . site_url(self::LIST_URL) . '"');
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function forbiddenRoleProvider(): array
    {
        return [
            'employee' => ['employee', '/admin/dashboard'],
            'owner'    => ['owner', '/propietario/dashboard'],
            'tenant'   => ['tenant', '/inquilino/estado-cuenta'],
        ];
    }

    #[DataProvider('forbiddenRoleProvider')]
    public function testOtherRolesCannotSeeNorTransferSettlements(string $role, string $redirect): void
    {
        $settlement  = $this->createSettlement('Prohibido 9', '500000.00', '8.00');
        [, $session] = $this->createUserSession($role);

        foreach ([self::LIST_URL, self::LIST_URL . '/' . $settlement['id']] as $url) {
            $_SESSION = [];
            $this->withSession($session)->get($url)->assertRedirectTo($redirect);
            $this->assertSame(RoleFilter::FORBIDDEN_ROLE_MESSAGE, session()->getFlashdata('error'));
        }

        $_SESSION = [];
        $this->postAs($session, $this->transferUrl($settlement['id']), [
            'transferred_at'   => self::TODAY,
            'operation_number' => 'TRF-P',
        ])->assertRedirectTo($redirect);

        $this->assertSame(SettlementModel::STATUS_PENDING_TRANSFER, $this->settlementRow($settlement['id'])['status']);
    }

    public function testTheOwnerOfTheSettlementCannotTransferIt(): void
    {
        $settlement = $this->createSettlement('Propio 10', '500000.00', '8.00');
        $session    = [
            'is_logged_in' => true,
            'user_id'      => $settlement['owner_id'],
            'user_role'    => 'owner',
            'user_name'    => 'Owner',
            'user_email'   => 'owner@hu20.example.test',
        ];

        $this->postAs($session, $this->transferUrl($settlement['id']), [
            'transferred_at'   => self::TODAY,
            'operation_number' => 'TRF-OWN',
        ])->assertRedirectTo('/propietario/dashboard');

        $this->assertSame(SettlementModel::STATUS_PENDING_TRANSFER, $this->settlementRow($settlement['id'])['status']);
    }

    public function testAVisitorIsSentToTheLogin(): void
    {
        $settlement = $this->createSettlement('Visitante 1', '500000.00', '8.00');

        $this->withSession([])->get(self::LIST_URL)->assertRedirectTo('/auth/login');

        $_SESSION = [];
        $this->withSession([])->get(self::LIST_URL . '/' . $settlement['id'])->assertRedirectTo('/auth/login');

        $_SESSION = [];
        $this->postAs([], $this->transferUrl($settlement['id']), [
            'transferred_at'   => self::TODAY,
            'operation_number' => 'TRF-V',
        ])->assertRedirectTo('/auth/login');

        $this->assertSame(SettlementModel::STATUS_PENDING_TRANSFER, $this->settlementRow($settlement['id'])['status']);
    }

    public function testTheTransferFormRequiresTheCsrfToken(): void
    {
        [, $adminSession] = $this->createUserSession('admin');
        $settlement       = $this->createSettlement('Token 1', '500000.00', '8.00');

        try {
            $this->withSession($adminSession)->post($this->transferUrl($settlement['id']), [
                'transferred_at'   => self::TODAY,
                'operation_number' => 'TRF-CSRF',
            ]);
        } catch (Throwable) {
            // The CSRF filter rejects the request, by redirecting back or by throwing, depending on the configuration.
        }

        $this->assertSame(SettlementModel::STATUS_PENDING_TRANSFER, $this->settlementRow($settlement['id'])['status']);
    }

    private function transferUrl(int $settlementId): string
    {
        return self::LIST_URL . '/' . $settlementId . '/transferencia';
    }

    /**
     * @return array<string, mixed>
     */
    private function settlementRow(int $id): array
    {
        return $this->db->table('settlements')->where('id', $id)->get()->getRowArray();
    }

    /**
     * The text of the element with the given id, with its whitespace collapsed.
     */
    private function textOf(TestResponse $response, string $id): string
    {
        $document = new DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8" ?>' . $response->getBody());
        libxml_clear_errors();

        $element = $document->getElementById($id);
        $this->assertNotNull($element, 'Element #' . $id . ' not found.');

        return trim((string) preg_replace('/\s+/u', ' ', $element->textContent));
    }

    /**
     * @param array<string, mixed> $sessionData
     * @param array<string, mixed> $postData
     */
    private function postAs(array $sessionData, string $uri, array $postData = []): TestResponse
    {
        $tokenName = csrf_token();
        $tokenHash = csrf_hash();

        return $this->withSession(array_merge($sessionData, [$tokenName => $tokenHash]))
            ->post($uri, array_merge($postData, [$tokenName => $tokenHash]));
    }

    /**
     * @return array{0: int, 1: array<string, mixed>, 2: string}
     */
    private function createUserSession(string $roleName): array
    {
        $sequence = ++$this->sequence;
        $roleId   = (int) $this->db->table('roles')->where('name', $roleName)->get()->getRowArray()['id'];
        $email    = $roleName . $sequence . '@hu20.example.test';
        $document = (string) (42000000 + $sequence);

        $this->db->table('users')->insert([
            'role_id'         => $roleId,
            'first_name'      => ucfirst($roleName),
            'last_name'       => 'Test' . $sequence,
            'document_number' => $document,
            'email'           => $email,
            'phone'           => '379400000' . $sequence,
            'address'         => 'Dirección de prueba 123',
            'password_hash'   => password_hash('Secret123!', PASSWORD_BCRYPT),
            'created_at'      => '2026-11-01 10:00:00',
            'updated_at'      => '2026-11-01 10:00:00',
        ]);
        $userId = (int) $this->db->insertID();

        return [$userId, [
            'is_logged_in' => true,
            'user_id'      => $userId,
            'user_role'    => $roleName,
            'user_name'    => ucfirst($roleName) . ' Test' . $sequence,
            'user_email'   => $email,
        ], $document];
    }

    /**
     * Creates a contract with a collected installment and its settlement "pending transfer", generated on
     * {@see GENERATED_AT}. The settlement is inserted directly so its generation date is fixed.
     *
     * @return array{id: int, owner_id: int, owner_document: string, contract_id: int, installment_id: int}
     */
    private function createSettlement(string $address, string $gross, string $percentage, ?int $ownerId = null, string $period = '2026-10-01'): array
    {
        $ownerDocument = '';

        if ($ownerId === null) {
            [$ownerId, , $ownerDocument] = $this->createUserSession('owner');
        }

        [$tenantId] = $this->createUserSession('tenant');
        [$adminId]  = $this->createUserSession('admin');

        $this->db->table('properties')->insert([
            'owner_id'    => $ownerId,
            'address'     => $address,
            'city'        => 'Corrientes',
            'type'        => 'apartment',
            'rooms'       => 2,
            'base_rent'   => $gross,
            'description' => 'Inmueble de prueba',
            'status'      => 'rented',
            'created_at'  => '2026-11-01 10:00:00',
            'updated_at'  => '2026-11-01 10:00:00',
        ]);
        $propertyId = (int) $this->db->insertID();

        $this->db->table('contracts')->insert([
            'property_id'               => $propertyId,
            'tenant_id'                 => $tenantId,
            'owner_id'                  => $ownerId,
            'start_date'                => '2026-01-01',
            'end_date'                  => '2027-12-31',
            'monthly_rent'              => $gross,
            'update_percentage'         => '0.00',
            'due_day'                   => 10,
            'commission_percentage'     => $percentage,
            'late_fee_daily_percentage' => '0.50',
            'status'                    => 'in_force',
            'created_at'                => '2026-11-01 10:00:00',
            'updated_at'                => '2026-11-01 10:00:00',
        ]);
        $contractId = (int) $this->db->insertID();

        $this->db->table('installments')->insert([
            'contract_id' => $contractId,
            'number'      => ++$this->sequence,
            'period'      => $period,
            'due_date'    => substr($period, 0, 8) . '10',
            'base_amount' => $gross,
            'late_fee'    => '0.00',
            'status'      => InstallmentModel::STATUS_PAID,
            'created_at'  => '2026-11-01 10:00:00',
            'updated_at'  => '2026-11-01 10:00:00',
        ]);
        $installmentId = (int) $this->db->insertID();

        $this->db->table('payments')->insert([
            'installment_id'   => $installmentId,
            'amount'           => $gross,
            'paid_on'          => '2026-11-09',
            'method'           => 'bank_transfer',
            'reference_number' => 'PAY-' . $installmentId,
            'status'           => PaymentModel::STATUS_APPROVED,
            'resolved_by'      => $adminId,
            'resolved_at'      => '2026-11-10 10:00:00',
            'created_at'       => '2026-11-09 10:00:00',
            'updated_at'       => '2026-11-09 10:00:00',
        ]);

        $amounts = SettlementModel::calculate($gross, $percentage);

        $this->db->table('settlements')->insert([
            'owner_id'              => $ownerId,
            'contract_id'           => $contractId,
            'period'                => $period,
            'gross_amount'          => $amounts['gross'],
            'commission_percentage' => $percentage,
            'commission_amount'     => $amounts['commission'],
            'net_amount'            => $amounts['net'],
            'status'                => SettlementModel::STATUS_PENDING_TRANSFER,
            'created_at'            => self::GENERATED_AT,
            'updated_at'            => self::GENERATED_AT,
        ]);
        $settlementId = (int) $this->db->insertID();

        $this->db->table('settlement_installments')->insert([
            'settlement_id'  => $settlementId,
            'installment_id' => $installmentId,
            'created_at'     => self::GENERATED_AT,
            'updated_at'     => self::GENERATED_AT,
        ]);

        return [
            'id'             => $settlementId,
            'owner_id'       => $ownerId,
            'owner_document' => $ownerDocument,
            'contract_id'    => $contractId,
            'installment_id' => $installmentId,
        ];
    }
}
