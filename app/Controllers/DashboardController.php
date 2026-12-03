<?php

namespace App\Controllers;

use App\Libraries\LateFeeCalculator;
use App\Models\ContractModel;
use App\Models\InstallmentModel;
use App\Models\OwnerPayoutAccountModel;
use App\Models\PaymentModel;
use App\Models\PropertyModel;
use App\Models\SettlementModel;

/**
 * Provides the executive and role-specific dashboards and the tenant account page.
 */
class DashboardController extends BaseController
{
    /**
     * Executive dashboard for administrators (/admin/dashboard).
     */
    public function adminDashboard(): string
    {
        $today = InstallmentModel::today();
        $panelContext = $this->panelContext('Panel de control', 'Dashboard', 'dashboard');
        $paymentModel = model(PaymentModel::class);
        $installmentModel = model(InstallmentModel::class);
        $propertyCounts = model(PropertyModel::class)->getStatusCounts();
        $activeProperties = $propertyCounts['total'];
        $rentedProperties = $propertyCounts[PropertyModel::STATUS_RENTED];
        $occupation = $activeProperties > 0
            ? (int) round(($rentedProperties * 100) / $activeProperties)
            : 0;

        $collected = $paymentModel->approvedCollectedInMonth($today);
        $collectionHistory = $paymentModel->approvedCollectionsByMonth($today);
        $morosity = $installmentModel->executiveMorositySummary($today);
        $pendingSettlement = model(SettlementModel::class)->pendingBalance();
        $expiringContracts = model(ContractModel::class)->findExpiringSoon();

        return view('dashboard/executive', array_merge($panelContext, [
            'occupation' => [
                'percentage' => $occupation,
                'rented' => $rentedProperties,
                'active' => $activeProperties,
            ],
            'collected' => $collected,
            'collectionHistory' => $collectionHistory,
            'morosity' => $morosity,
            'pendingSettlement' => $pendingSettlement,
            'pendingPayments' => $paymentModel->findPendingValidationQueue(3),
            'overdueInstallments' => $installmentModel->findOverdueForDashboard(5, $today),
            'monthLabel' => InstallmentModel::MONTH_NAMES[(int) substr($today, 5, 2)]
                . ' ' . substr($today, 0, 4),
            'today' => $today,
            'expiringContracts' => $expiringContracts,
            'expiringContractBaseUrl' => 'admin/contratos',
            'isOwnerExpiringView' => false,
        ]));
    }

    /**
     * Landing panel for 'owner' role (/propietario/dashboard).
     */
    public function ownerDashboard(): string
    {
        $ownerId = (int) session()->get('user_id');
        $today = InstallmentModel::today();
        $panelContext = $this->panelContext('Dashboard del propietario', 'Dashboard', 'propietario-dashboard');
        $propertyModel = model(PropertyModel::class);
        $settlementModel = model(SettlementModel::class);
        $ownerName = trim((string) $panelContext['userName']);
        $ownerFirstName = $ownerName !== '' ? explode(' ', $ownerName)[0] : 'Propietario';

        return view('dashboard/owner', array_merge($panelContext, [
            'ownerFirstName' => $ownerFirstName,
            'today' => $today,
            'propertyCounts' => $propertyModel->getOwnerDashboardStatusCounts($ownerId),
            'ownerProperties' => $propertyModel->findForOwnerDashboard($ownerId),
            'transferredLastYear' => $settlementModel->transferredSummaryForOwner($ownerId, $today),
            'pendingTransfers' => $settlementModel->pendingBalance($ownerId),
            'recentSettlements' => $settlementModel->findRecentForOwner($ownerId),
            'expiringContracts' => model(ContractModel::class)->findExpiringSoon($ownerId, $today),
            'expiringContractBaseUrl' => 'propietario/contratos',
            'isOwnerExpiringView' => true,
            // HU-35 Scenario 4: remind the owner to load the account where the settlements are transferred.
            'payoutAccountMissing' => model(OwnerPayoutAccountModel::class)->findForOwner($ownerId) === null,
        ]));
    }

    /** Tenant account statement (HU-15). */
    public function tenantAccountStatus(): string
    {
        $today = InstallmentModel::today();
        $model = model(InstallmentModel::class);
        $model->refreshLateFees($today);

        $tenantId     = (int) session()->get('user_id');
        $installments = $model->findTenantAccount($tenantId);
        $payments     = model(PaymentModel::class)->findTenantAccountDetails(
            array_map(static fn (array $row): int => (int) $row['id'], $installments)
        );
        $byStatus            = array_fill_keys(array_keys(InstallmentModel::STATUS_LABELS), []);
        $dueSoonInstallments = [];

        foreach ($installments as $installment) {
            $installment['days_late']   = LateFeeCalculator::daysLate((string) $installment['due_date'], $today);
            $installment['days_to_due'] = LateFeeCalculator::daysUntilDue((string) $installment['due_date'], $today);
            $installment['total']       = InstallmentModel::sumAmounts([
                $installment['base_amount'],
                $installment['late_fee'],
            ]);
            $installment['payment']     = $payments[(int) $installment['id']] ?? null;
            $installment['is_due_soon'] = InstallmentModel::isDueSoon($installment, $today);

            if ($installment['is_due_soon']) {
                $dueSoonInstallments[] = $installment;
            }

            $byStatus[(string) $installment['status']][] = $installment;
        }

        // Show soonest due dates first in the HU-23 alert banner.
        usort(
            $dueSoonInstallments,
            static fn (array $a, array $b): int => strcmp((string) $a['due_date'], (string) $b['due_date'])
                ?: ((int) $a['id'] <=> (int) $b['id'])
        );

        return view('dashboard/tenant_account_status', array_merge(
            $this->panelContext('Estado de cuenta', 'Estado de cuenta', 'inquilino-estado-cuenta'),
            [
                // Contracts in force, so the account statement can link to each contract file (HU-34 Scenario 5).
                'activeContracts'     => model(ContractModel::class)->findForTenant($tenantId, ContractModel::STATUS_IN_FORCE),
                'dueSoonInstallments' => $dueSoonInstallments,
                'byStatus'            => $byStatus,
                'totalCount'          => count($installments),
                'statusOrder'         => [
                    InstallmentModel::STATUS_PENDING,
                    InstallmentModel::STATUS_OVERDUE,
                    InstallmentModel::STATUS_UNDER_REVIEW,
                    InstallmentModel::STATUS_PAID,
                ],
            ]
        ));
    }

    /**
     * @param array<string, mixed> $extraData
     */
    private function renderPanel(
        string $pageTitle,
        string $breadcrumb,
        string $activeMenu,
        string $heading,
        string $subtitle,
        string $allowedNote,
        array $extraData = []
    ): string {
        return view('dashboard/panel_placeholder', array_merge(
            $this->panelContext($pageTitle, $breadcrumb, $activeMenu),
            [
                'heading'     => $heading,
                'subtitle'    => $subtitle,
                'allowedNote' => $allowedNote,
            ],
            $extraData
        ));
    }
}
