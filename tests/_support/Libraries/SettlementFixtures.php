<?php

namespace Tests\Support\Libraries;

use App\Models\InstallmentModel;
use App\Models\PaymentModel;
use App\Models\SettlementModel;
use CodeIgniter\Test\TestResponse;

/**
 * Fixtures shared by the tests of the owner's payout account (HU-35) and of the owner's settlements (HU-21): users
 * with a role and a known password, settlements of a collected installment, payout accounts, sessions and POSTs with
 * a valid CSRF token.
 *
 * It is meant for a test class that uses `DatabaseTestTrait` and `FeatureTestTrait` and seeds the roles.
 */
trait SettlementFixtures
{
    /** Password of every user created by {@see makeSettlementUser()}. */
    private static string $fixturePassword = 'Secret123!';

    private int $settlementSequence = 0;

    /**
     * Creates a user with the given role and returns its id, its session and its document number.
     *
     * @return array{0: int, 1: array<string, mixed>, 2: string}
     */
    private function makeSettlementUser(string $roleName, string $firstName = '', string $lastName = ''): array
    {
        $sequence = ++$this->settlementSequence;
        $roleId   = (int) $this->db->table('roles')->where('name', $roleName)->get()->getRowArray()['id'];
        $email    = $roleName . $sequence . '@settlements.example.test';
        $document = (string) (43000000 + $sequence);

        $this->db->table('users')->insert([
            'role_id'         => $roleId,
            'first_name'      => $firstName !== '' ? $firstName : ucfirst($roleName),
            'last_name'       => $lastName !== '' ? $lastName : 'Test' . $sequence,
            'document_number' => $document,
            'email'           => $email,
            'phone'           => '379400000' . $sequence,
            'address'         => 'Dirección de prueba 123',
            'password_hash'   => password_hash(self::$fixturePassword, PASSWORD_BCRYPT, ['cost' => 4]),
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
     * Creates a contract of the owner with one collected installment of the period and its settlement, "pending
     * transfer" or, when an operation number is given, "transferred" on `$transferredAt`.
     *
     * @return array{id: int, owner_id: int, tenant_id: int, contract_id: int, property_id: int, installment_id: int}
     */
    private function makeSettlement(
        int $ownerId,
        string $address,
        string $gross,
        string $percentage,
        string $period = '2026-10-01',
        ?string $operationNumber = null,
        string $transferredAt = '2026-11-25',
        ?int $propertyId = null
    ): array {
        [$tenantId] = $this->makeSettlementUser('tenant');
        [$adminId]  = $this->makeSettlementUser('admin');

        if ($propertyId === null) {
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
        }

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
            // Only one contract per property may be in force; extra settlements of the same property use closed ones.
            'status'                    => $this->db->table('contracts')->where('property_id', $propertyId)->countAllResults() === 0 ? 'in_force' : 'finished',
            'created_at'                => '2026-11-01 10:00:00',
            'updated_at'                => '2026-11-01 10:00:00',
        ]);
        $contractId = (int) $this->db->insertID();

        $this->db->table('installments')->insert([
            'contract_id' => $contractId,
            'number'      => 1,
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

        $amounts     = SettlementModel::calculate($gross, $percentage);
        $transferred = $operationNumber !== null;

        $this->db->table('settlements')->insert([
            'owner_id'              => $ownerId,
            'contract_id'           => $contractId,
            'period'                => $period,
            'gross_amount'          => $amounts['gross'],
            'commission_percentage' => $percentage,
            'commission_amount'     => $amounts['commission'],
            'net_amount'            => $amounts['net'],
            'status'                => $transferred ? SettlementModel::STATUS_TRANSFERRED : SettlementModel::STATUS_PENDING_TRANSFER,
            'transferred_at'        => $transferred ? $transferredAt : null,
            'operation_number'      => $operationNumber,
            'created_at'            => '2026-11-20 10:00:00',
            'updated_at'            => '2026-11-20 10:00:00',
        ]);
        $settlementId = (int) $this->db->insertID();

        $this->db->table('settlement_installments')->insert([
            'settlement_id'  => $settlementId,
            'installment_id' => $installmentId,
            'created_at'     => '2026-11-20 10:00:00',
            'updated_at'     => '2026-11-20 10:00:00',
        ]);

        return [
            'id'             => $settlementId,
            'owner_id'       => $ownerId,
            'tenant_id'      => $tenantId,
            'contract_id'    => $contractId,
            'property_id'    => $propertyId,
            'installment_id' => $installmentId,
        ];
    }

    /**
     * Stores a payout account for the owner directly in the table.
     */
    private function makePayoutAccount(int $ownerId, string $cbu = '0070182230004018291042', ?string $alias = 'CASA.SOL.RIO'): void
    {
        $this->db->table('owner_payout_accounts')->insert([
            'user_id'        => $ownerId,
            'bank_name'      => 'Banco Galicia',
            'account_holder' => 'Ricardo Sosa',
            'cbu'            => $cbu,
            'alias'          => $alias,
            'created_at'     => '2026-11-01 10:00:00',
            'updated_at'     => '2026-11-01 10:00:00',
        ]);
    }

    /**
     * @param array<string, mixed> $sessionData
     * @param array<string, mixed> $postData
     */
    private function postWithCsrf(array $sessionData, string $uri, array $postData = []): TestResponse
    {
        $tokenName = csrf_token();
        $tokenHash = csrf_hash();

        return $this->withSession(array_merge($sessionData, [$tokenName => $tokenHash]))
            ->post($uri, array_merge($postData, [$tokenName => $tokenHash]));
    }
}
