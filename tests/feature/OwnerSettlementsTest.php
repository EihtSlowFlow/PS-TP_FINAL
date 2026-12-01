<?php

use App\Controllers\SettlementController;
use App\Database\Seeds\RoleSeeder;
use App\Filters\RoleFilter;
use App\Models\SettlementModel;
use CodeIgniter\I18n\Time;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Libraries\SettlementFixtures;

/**
 * Acceptance tests for HU-21: the owner consults their own settlements, with the breakdown of gross, commission and
 * net, and prints the receipt of the transferred ones; they never see another owner's.
 *
 * @internal
 */
final class OwnerSettlementsTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;
    use SettlementFixtures;

    protected $namespace = 'App';
    protected $seed      = RoleSeeder::class;

    private const LIST_URL = 'propietario/liquidaciones';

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

    /**
     * Scenario 1: the listing shows period, property, gross, commission (percentage and amount), net, transfer date,
     * operation number and status, only of the owner's settlements, with the credited and pending totals.
     */
    public function testTheOwnerSeesTheBreakdownOfTheirOwnSettlements(): void
    {
        [$ownerId, $session] = $this->makeSettlementUser('owner');
        [$otherOwnerId]      = $this->makeSettlementUser('owner');

        $transferred = $this->makeSettlement($ownerId, 'Belgrano 1250', '420000.00', '10.00', '2026-09-01', '0051878', '2026-10-12');
        $pending     = $this->makeSettlement($ownerId, 'San Martín 322', '780000.00', '8.50', '2026-10-01');
        $foreign     = $this->makeSettlement($otherOwnerId, 'Ajeno 999', '999000.00', '10.00');

        $page = $this->withSession($session)->get(self::LIST_URL);
        $page->assertStatus(200);
        $page->assertSee('Liquidaciones');
        $page->assertSee('Belgrano 1250');
        $page->assertSee('San Martín 322');
        $page->assertDontSee('Ajeno 999');
        $this->assertSame(2, substr_count($page->getBody(), 'data-settlement-id='));
        $page->assertDontSee('data-settlement-id="' . $foreign['id'] . '"');

        $transferredRow = $this->rowText($page, $transferred['id']);
        $this->assertStringContainsString('Septiembre 2026', $transferredRow);
        $this->assertStringContainsString('$ 420.000', $transferredRow);
        $this->assertStringContainsString('− $ 42.000', $transferredRow);
        $this->assertStringContainsString('10 %', $transferredRow);
        $this->assertStringContainsString('$ 378.000', $transferredRow);
        $this->assertStringContainsString('Transferida', $transferredRow);
        $this->assertStringContainsString('12/10/2026', $transferredRow);
        $this->assertStringContainsString('0051878', $transferredRow);
        $this->assertStringContainsString('Ver recibo', $transferredRow);

        // 780 000 × 8,5 % = 66 300; the pending one has no transfer data nor receipt yet.
        $pendingRow = $this->rowText($page, $pending['id']);
        $this->assertStringContainsString('Octubre 2026', $pendingRow);
        $this->assertStringContainsString('− $ 66.300', $pendingRow);
        $this->assertStringContainsString('8,5 %', $pendingRow);
        $this->assertStringContainsString('$ 713.700', $pendingRow);
        $this->assertStringContainsString('Pendiente de transferencia', $pendingRow);
        $this->assertStringContainsString('En proceso bancario', $pendingRow);
        $this->assertStringNotContainsString('Ver recibo', $pendingRow);

        $this->assertSame('$ 378.000', $this->textOf($page, 'kpi-transferred'));
        $this->assertSame('$ 713.700', $this->textOf($page, 'kpi-pending'));
        $this->assertSame('$ 108.300', $this->textOf($page, 'kpi-commission'));
        $this->assertSame('$ 1.091.700', $this->textOf($page, 'total-net'));
        $page->assertSee(site_url(self::LIST_URL . '/' . $transferred['id'] . '/recibo'));
    }

    public function testTheOwnerFiltersByStatusPeriodAndProperty(): void
    {
        [$ownerId, $session] = $this->makeSettlementUser('owner');
        $first               = $this->makeSettlement($ownerId, 'Primero 1', '500000.00', '10.00', '2026-09-01', 'TRF-SEP');
        $second              = $this->makeSettlement($ownerId, 'Segundo 2', '300000.00', '10.00', '2026-10-01');
        $this->makeSettlement($ownerId, 'Primero 1', '500000.00', '10.00', '2026-10-01', null, '2026-11-25', $first['property_id']);

        $byStatus = $this->withSession($session)->get(self::LIST_URL . '?status=' . SettlementModel::STATUS_TRANSFERRED);
        $byStatus->assertStatus(200);
        $this->assertSame(1, substr_count($byStatus->getBody(), 'data-settlement-id='));
        $byStatus->assertSee('data-settlement-id="' . $first['id'] . '"');
        $byStatus->assertSeeElement('#kpi-filter-note');

        $_SESSION = [];
        $byPeriod = $this->withSession($session)->get(self::LIST_URL . '?period=2026-10');
        $this->assertSame(2, substr_count($byPeriod->getBody(), 'data-settlement-id='));
        $byPeriod->assertDontSee('data-settlement-id="' . $first['id'] . '"');

        $_SESSION   = [];
        $byProperty = $this->withSession($session)->get(self::LIST_URL . '?property=' . $first['property_id']);
        $this->assertSame(2, substr_count($byProperty->getBody(), 'data-settlement-id='));
        $byProperty->assertDontSee('data-settlement-id="' . $second['id'] . '"');

        $_SESSION = [];
        $none     = $this->withSession($session)->get(self::LIST_URL . '?property=' . $first['property_id'] . '&status=' . SettlementModel::STATUS_TRANSFERRED . '&period=2026-10');
        $none->assertSeeElement('#settlements-empty');
        $none->assertSee('No se encontraron liquidaciones con los filtros seleccionados.');
    }

    public function testInvalidFiltersAndAnotherOwnersPropertyAreIgnoredWithAMessage(): void
    {
        [$ownerId, $session] = $this->makeSettlementUser('owner');
        [$otherOwnerId]      = $this->makeSettlementUser('owner');
        $mine                = $this->makeSettlement($ownerId, 'Mío 1', '500000.00', '10.00');
        $foreign             = $this->makeSettlement($otherOwnerId, 'Ajeno 2', '500000.00', '10.00');

        $page = $this->withSession($session)->get(self::LIST_URL . '?status=paid&period=2026-13&property=' . $foreign['property_id']);
        $page->assertStatus(200);
        $page->assertSee(SettlementController::INVALID_STATUS_FILTER_MESSAGE);
        $page->assertSee(SettlementController::INVALID_PERIOD_FILTER_MESSAGE);
        $page->assertSee(SettlementController::INVALID_PROPERTY_FILTER_MESSAGE);
        // The other owner's property is not even offered, and the listing keeps showing only the owner's settlements.
        $page->assertDontSee('Ajeno 2');
        $page->assertSee('data-settlement-id="' . $mine['id'] . '"');
        $this->assertSame(1, substr_count($page->getBody(), 'data-settlement-id='));
    }

    public function testAnOwnerWithoutSettlementsSeesAnEmptyListing(): void
    {
        [, $session] = $this->makeSettlementUser('owner');

        $page = $this->withSession($session)->get(self::LIST_URL);
        $page->assertStatus(200);
        $page->assertSeeElement('#settlements-empty');
        $page->assertSee('Todavía no tenés liquidaciones generadas.');
        $this->assertSame('$ 0', $this->textOf($page, 'kpi-transferred'));
        // HU-35: without a payout account the owner is reminded to load it.
        $page->assertSeeElement('#payout-account-missing-alert');
        $page->assertDontSeeElement('#owner-payout-account');
    }

    public function testTheListingShowsTheMaskedPayoutAccount(): void
    {
        [$ownerId, $session] = $this->makeSettlementUser('owner');
        $this->makePayoutAccount($ownerId);

        $page = $this->withSession($session)->get(self::LIST_URL);
        $page->assertSeeElement('#owner-payout-account');
        $page->assertSee('Banco Galicia');
        $page->assertSee('•••• 1042');
        $page->assertDontSee('0070182230004018291042');
        $page->assertDontSeeElement('#payout-account-missing-alert');
    }

    /**
     * Scenario 2: the receipt of a transferred settlement can be printed or saved as PDF.
     */
    public function testTheReceiptOfATransferredSettlementIsPrintable(): void
    {
        [$ownerId, $session] = $this->makeSettlementUser('owner', 'Ricardo', 'Sosa');
        $settlement          = $this->makeSettlement($ownerId, 'Belgrano 1250', '420000.00', '10.00', '2026-09-01', '0051878', '2026-10-12');

        $page = $this->withSession($session)->get(self::LIST_URL . '/' . $settlement['id'] . '/recibo');
        $page->assertStatus(200);
        $page->assertSeeElement('#settlement-receipt');
        $page->assertSeeElement('#btn-print-receipt');
        $page->assertSee(sprintf('LQ-%06d', $settlement['id']));
        $page->assertSee('Septiembre 2026');
        $this->assertStringContainsString('Ricardo Sosa', $this->textOf($page, 'receipt-owner'));
        $this->assertStringContainsString('Belgrano 1250', $this->textOf($page, 'receipt-property'));
        $this->assertSame('12/10/2026', $this->textOf($page, 'receipt-transferred-at'));
        $this->assertSame('0051878', $this->textOf($page, 'receipt-operation'));
        $this->assertSame('$ 420.000,00', $this->textOf($page, 'receipt-gross'));
        $this->assertSame('− $ 42.000,00', $this->textOf($page, 'receipt-commission'));
        $this->assertSame('$ 378.000,00', $this->textOf($page, 'receipt-net'));
        $page->assertSee('10 %');
        $page->assertSee('Emitido el 30/11/2026');
        $page->assertSee(base_url('js/receipt.js'));
    }

    /**
     * The receipt is only issued for transferred settlements.
     */
    public function testAPendingSettlementHasNoReceipt(): void
    {
        [$ownerId, $session] = $this->makeSettlementUser('owner');
        $settlement          = $this->makeSettlement($ownerId, 'Pendiente 1', '500000.00', '10.00');

        $this->withSession($session)->get(self::LIST_URL . '/' . $settlement['id'] . '/recibo')
            ->assertRedirectTo(site_url(self::LIST_URL));
        $this->assertSame(SettlementController::RECEIPT_NOT_AVAILABLE_MESSAGE, session()->getFlashdata('error'));
    }

    /**
     * Scenario 3: another owner's settlement is answered like one that does not exist.
     */
    public function testAnotherOwnersReceiptIsDenied(): void
    {
        [, $session]    = $this->makeSettlementUser('owner');
        [$otherOwnerId] = $this->makeSettlementUser('owner');
        $foreign        = $this->makeSettlement($otherOwnerId, 'Ajeno 9', '500000.00', '10.00', '2026-09-01', 'TRF-AJENO');

        foreach ([$foreign['id'], 999999] as $id) {
            $_SESSION = [];
            $response = $this->withSession($session)->get(self::LIST_URL . '/' . $id . '/recibo');
            $response->assertRedirectTo(site_url(self::LIST_URL));
            $this->assertSame(SettlementController::OWNER_SETTLEMENT_NOT_FOUND_MESSAGE, session()->getFlashdata('error'));
            $this->assertStringNotContainsString('TRF-AJENO', (string) $response->getBody());
        }
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function nonOwnerProvider(): array
    {
        return [
            'admin'    => ['admin', '/admin/dashboard'],
            'employee' => ['employee', '/admin/dashboard'],
            'tenant'   => ['tenant', '/inquilino/estado-cuenta'],
        ];
    }

    #[DataProvider('nonOwnerProvider')]
    public function testOnlyOwnersReachTheirSettlements(string $role, string $redirect): void
    {
        [$ownerId]   = $this->makeSettlementUser('owner');
        [, $session] = $this->makeSettlementUser($role);
        $settlement  = $this->makeSettlement($ownerId, 'Rol 1', '500000.00', '10.00', '2026-09-01', 'TRF-ROL');

        foreach ([self::LIST_URL, self::LIST_URL . '/' . $settlement['id'] . '/recibo'] as $url) {
            $_SESSION = [];
            $this->withSession($session)->get($url)->assertRedirectTo($redirect);
            $this->assertSame(RoleFilter::FORBIDDEN_ROLE_MESSAGE, session()->getFlashdata('error'));
        }
    }

    public function testAVisitorIsSentToTheLogin(): void
    {
        $this->withSession([])->get(self::LIST_URL)->assertRedirectTo('/auth/login');
    }

    public function testTheOwnerMenuLeadsToTheListing(): void
    {
        [, $session] = $this->makeSettlementUser('owner');

        $page = $this->withSession($session)->get('propietario/dashboard');
        $page->assertSee('href="' . site_url(self::LIST_URL) . '"');
    }

    /**
     * The text of the row of a settlement, with its whitespace collapsed.
     */
    private function rowText(TestResponse $response, int $settlementId): string
    {
        $xpath = $this->xpath($response);
        $nodes = $xpath->query('//tr[@data-settlement-id="' . $settlementId . '"]');
        $this->assertNotFalse($nodes);
        $this->assertSame(1, $nodes->length, 'Row of settlement #' . $settlementId . ' not found.');

        return trim((string) preg_replace('/\s+/u', ' ', $nodes->item(0)->textContent));
    }

    /**
     * The text of the element with the given id, with its whitespace collapsed.
     */
    private function textOf(TestResponse $response, string $id): string
    {
        $element = $this->xpath($response)->document->getElementById($id);
        $this->assertNotNull($element, 'Element #' . $id . ' not found.');

        return trim((string) preg_replace('/\s+/u', ' ', $element->textContent));
    }

    private function xpath(TestResponse $response): DOMXPath
    {
        $document = new DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8" ?>' . $response->getBody());
        libxml_clear_errors();

        return new DOMXPath($document);
    }
}
