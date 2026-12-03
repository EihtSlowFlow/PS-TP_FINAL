<?php
/**
 * Read-only full operational history and reactivation view for a single user (HU-36 Scenarios 1–4).
 *
 * @var array<string, mixed> $user
 * @var string               $targetFullName
 * @var string               $targetRoleLabel
 * @var bool                 $isOperator
 * @var bool                 $showProperties
 * @var bool                 $showRentalRequests
 * @var bool                 $showContracts
 * @var bool                 $showInstallments
 * @var bool                 $showPayments
 * @var bool                 $showOperatorBlocks
 * @var array{items: list<array<string, mixed>>, total: int, perPage: int, currentPage: int, totalPages: int, from: int, to: int} $contracts
 * @var array{items: list<array<string, mixed>>, total: int, perPage: int, currentPage: int, totalPages: int, from: int, to: int} $installments
 * @var array{items: list<array<string, mixed>>, total: int, perPage: int, currentPage: int, totalPages: int, from: int, to: int} $payments
 * @var array{items: list<array<string, mixed>>, total: int, perPage: int, currentPage: int, totalPages: int, from: int, to: int} $properties
 * @var array{items: list<array<string, mixed>>, total: int, perPage: int, currentPage: int, totalPages: int, from: int, to: int} $rentalRequests
 * @var array{items: list<array<string, mixed>>, total: int, perPage: int, currentPage: int, totalPages: int, from: int, to: int} $resolvedPayments
 * @var array{items: list<array<string, mixed>>, total: int, perPage: int, currentPage: int, totalPages: int, from: int, to: int} $resolvedRequests
 * @var array{items: list<array<string, mixed>>, total: int, perPage: int, currentPage: int, totalPages: int, from: int, to: int} $reviewedProperties
 * @var array<string, int>   $currentPages
 */

use App\Models\ContractModel;
use App\Models\InstallmentModel;
use App\Models\PaymentModel;
use App\Models\PropertyModel;
use App\Models\RentalRequestModel;

$targetUserId = (int) $user['id'];
$targetRole   = (string) ($user['role_name'] ?? '');
$isDeleted    = ! empty($user['deleted_at']);

$roleBadgeClass = match ($targetRole) {
    'admin'    => 'badge-role-admin',
    'employee' => 'badge-role-employee',
    'owner'    => 'badge-role-owner',
    default    => 'badge-role-tenant',
};

$formatMoney = static function (mixed $amount): string {
    $value = (float) $amount;

    return '$ ' . number_format($value, fmod($value, 1.0) === 0.0 ? 0 : 2, ',', '.');
};

$formatDate = static fn (mixed $value): string => ! empty($value)
    ? date('d/m/Y', strtotime((string) $value))
    : '—';

$formatDateTime = static fn (mixed $value): string => ! empty($value)
    ? date('d/m/Y H:i', strtotime((string) $value))
    : '—';

$personName = static function (mixed $firstName, mixed $lastName): string {
    $full = trim(((string) ($firstName ?? '')) . ' ' . ((string) ($lastName ?? '')));

    return $full !== '' ? $full : '—';
};

$buildBlockPageUrl = static function (string $paramName, int $targetPage, string $anchor) use ($targetUserId, $currentPages): string {
    $query = [];

    foreach ($currentPages as $key => $pageNumber) {
        if ($key === $paramName) {
            if ($targetPage > 1) {
                $query[$key] = (string) $targetPage;
            }
            continue;
        }

        if ($pageNumber > 1) {
            $query[$key] = (string) $pageNumber;
        }
    }

    $baseUrl = site_url('admin/usuarios/historial/' . $targetUserId);
    $suffix  = $query !== [] ? '?' . http_build_query($query) : '';

    return $baseUrl . $suffix . '#' . $anchor;
};

$renderBlockPagination = static function (
    array $pagination,
    string $paramName,
    string $anchor,
    string $itemLabel,
    string $ariaLabel
) use ($buildBlockPageUrl): void {
    if ($pagination['total'] <= 0 || $pagination['totalPages'] <= 1) {
        return;
    }
    ?>
    <div class="pagination-footer">
        <div class="pagination-summary">
            Mostrando <strong><?= esc((string) $pagination['from']) ?>–<?= esc((string) $pagination['to']) ?></strong>
            de <strong><?= esc((string) $pagination['total']) ?></strong> <?= esc($itemLabel) ?>
        </div>

        <nav class="pagination-controls" aria-label="<?= esc($ariaLabel) ?>">
            <?php if ($pagination['currentPage'] > 1): ?>
                <a href="<?= esc($buildBlockPageUrl($paramName, $pagination['currentPage'] - 1, $anchor)) ?>" class="pagination-btn">
                    Anterior
                </a>
            <?php else: ?>
                <span class="pagination-btn is-disabled" aria-disabled="true">Anterior</span>
            <?php endif; ?>

            <?php for ($p = 1; $p <= $pagination['totalPages']; $p++): ?>
                <a
                    href="<?= esc($buildBlockPageUrl($paramName, $p, $anchor)) ?>"
                    class="pagination-page<?= $p === $pagination['currentPage'] ? ' is-current' : '' ?>"
                    <?= $p === $pagination['currentPage'] ? 'aria-current="page"' : '' ?>
                >
                    <?= esc((string) $p) ?>
                </a>
            <?php endfor; ?>

            <?php if ($pagination['currentPage'] < $pagination['totalPages']): ?>
                <a href="<?= esc($buildBlockPageUrl($paramName, $pagination['currentPage'] + 1, $anchor)) ?>" class="pagination-btn">
                    Siguiente
                </a>
            <?php else: ?>
                <span class="pagination-btn is-disabled" aria-disabled="true">Siguiente</span>
            <?php endif; ?>
        </nav>
    </div>
    <?php
};

$this->extend('layouts/panel');
?>
<?php $this->section('content') ?>
            <div class="form-back-row">
                <a href="<?= esc(site_url('admin/usuarios')) ?>" class="back-link">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="19" y1="12" x2="5" y2="12"/>
                        <polyline points="12 19 5 12 12 5"/>
                    </svg>
                    <span>Volver al listado de usuarios</span>
                </a>

                <div class="form-header-status-actions">
                    <a href="<?= esc(site_url('admin/usuarios/editar/' . $targetUserId)) ?>" class="btn btn-secondary btn-sm" id="btn-edit-user-from-history">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/>
                            <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>
                        </svg>
                        <span>Editar usuario</span>
                    </a>

                    <?php if ($isDeleted): ?>
                        <form
                            action="<?= esc(site_url('admin/usuarios/reactivar/' . $targetUserId)) ?>"
                            method="post"
                            class="inline-action-form js-reactivate-form"
                            data-user-name="<?= esc($targetFullName) ?>"
                            data-user-role="<?= esc($targetRoleLabel) ?>"
                        >
                            <?= csrf_field() ?>
                            <?php /* "0" = ask for confirmation on the server; users.js sets "1" once the modal is accepted. */ ?>
                            <input type="hidden" name="confirmed" value="0">
                            <input type="hidden" name="return_to" value="history">
                            <button type="submit" class="btn btn-success btn-sm" id="btn-reactivate-user">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                                    <circle cx="8.5" cy="7" r="4"/>
                                    <polyline points="17 11 19 13 23 9"/>
                                </svg>
                                <span>Reactivar usuario</span>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>

            <div class="section-stack">
                <section class="panel-card form-banner-card">
                    <div class="form-banner-heading">
                        <div class="page-heading-row">
                            <h1 class="panel-title">Historial de <?= esc($targetFullName) ?></h1>
                            <span class="badge-pill badge-neutral">ID #USR-<?= esc((string) $targetUserId) ?></span>
                            <span class="badge-pill <?= esc($roleBadgeClass) ?>"><?= esc($targetRoleLabel) ?></span>
                            <?php if ($isDeleted): ?>
                                <span class="badge-pill badge-status-deleted" id="user-history-status">Dado de baja</span>
                            <?php else: ?>
                                <span class="badge-pill badge-status-active" id="user-history-status">Activo</span>
                            <?php endif; ?>
                        </div>
                        <p class="panel-subtitle">Consulta de solo lectura de la ficha y los movimientos operativos registrados para esta persona.</p>
                    </div>
                </section>

                <section class="panel-card form-section-card" aria-labelledby="section-user-profile">
                    <div class="section-header">
                        <h2 id="section-user-profile" class="section-title">Ficha del usuario</h2>
                        <p class="section-subtitle">Datos identificatorios, estado en el padrón y fechas de alta y baja.</p>
                    </div>

                    <dl class="detail-meta-grid" id="user-history-profile">
                        <div class="audit-item">
                            <dt>Nombre y apellido</dt>
                            <dd><?= esc($targetFullName) ?></dd>
                        </div>
                        <div class="audit-item">
                            <dt>DNI</dt>
                            <dd class="mono-cell"><?= esc((string) ($user['document_number'] ?? '—')) ?></dd>
                        </div>
                        <div class="audit-item">
                            <dt>Correo electrónico</dt>
                            <dd><?= esc((string) ($user['email'] ?? '—')) ?></dd>
                        </div>
                        <div class="audit-item">
                            <dt>Teléfono</dt>
                            <dd class="mono-cell"><?= esc((string) (! empty($user['phone']) ? $user['phone'] : '—')) ?></dd>
                        </div>
                        <div class="audit-item">
                            <dt>Dirección legal</dt>
                            <dd><?= esc((string) (! empty($user['address']) ? $user['address'] : 'Sin dirección registrada')) ?></dd>
                        </div>
                        <div class="audit-item">
                            <dt>Rol</dt>
                            <dd><span class="badge-pill <?= esc($roleBadgeClass) ?>"><?= esc($targetRoleLabel) ?></span></dd>
                        </div>
                        <div class="audit-item">
                            <dt>Estado</dt>
                            <dd>
                                <?php if ($isDeleted): ?>
                                    <span class="badge-pill badge-status-deleted">Dado de baja</span>
                                <?php else: ?>
                                    <span class="badge-pill badge-status-active">Activo</span>
                                <?php endif; ?>
                            </dd>
                        </div>
                        <div class="audit-item">
                            <dt>Fecha de alta</dt>
                            <dd class="mono-cell"><?= esc($formatDateTime($user['created_at'] ?? null)) ?></dd>
                        </div>
                        <div class="audit-item">
                            <dt>Última modificación</dt>
                            <dd class="mono-cell"><?= esc($formatDateTime($user['updated_at'] ?? null)) ?></dd>
                        </div>
                        <div class="audit-item">
                            <dt>Fecha de baja</dt>
                            <dd class="mono-cell"><?= esc($isDeleted ? $formatDateTime($user['deleted_at']) : '—') ?></dd>
                        </div>
                    </dl>
                </section>

                <section class="kpi-grid kpi-grid-auto" aria-label="Resumen del historial">
                    <?php if ($showProperties): ?>
                        <div class="kpi-card">
                            <div>
                                <span class="kpi-label">Inmuebles</span>
                                <strong class="kpi-value"><?= esc((string) $properties['total']) ?></strong>
                                <span class="kpi-note kpi-note-info">En cartera histórica</span>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if ($showRentalRequests): ?>
                        <div class="kpi-card">
                            <div>
                                <span class="kpi-label">Solicitudes</span>
                                <strong class="kpi-value"><?= esc((string) $rentalRequests['total']) ?></strong>
                                <span class="kpi-note kpi-note-info">Solicitudes de alquiler</span>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if ($showContracts): ?>
                        <div class="kpi-card">
                            <div>
                                <span class="kpi-label">Contratos</span>
                                <strong class="kpi-value"><?= esc((string) $contracts['total']) ?></strong>
                                <span class="kpi-note kpi-note-primary">Vigentes e históricos</span>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if ($showInstallments): ?>
                        <div class="kpi-card">
                            <div>
                                <span class="kpi-label">Cuotas</span>
                                <strong class="kpi-value"><?= esc((string) $installments['total']) ?></strong>
                                <span class="kpi-note kpi-note-warning">Emitidas en sus contratos</span>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if ($showPayments): ?>
                        <div class="kpi-card">
                            <div>
                                <span class="kpi-label">Pagos informados</span>
                                <strong class="kpi-value"><?= esc((string) $payments['total']) ?></strong>
                                <span class="kpi-note kpi-note-success">Registrados y revisados</span>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if ($showOperatorBlocks): ?>
                        <div class="kpi-card">
                            <div>
                                <span class="kpi-label">Pagos resueltos</span>
                                <strong class="kpi-value"><?= esc((string) $resolvedPayments['total']) ?></strong>
                                <span class="kpi-note kpi-note-success">Aprobados o rechazados</span>
                            </div>
                        </div>
                        <div class="kpi-card">
                            <div>
                                <span class="kpi-label">Solicitudes resueltas</span>
                                <strong class="kpi-value"><?= esc((string) $resolvedRequests['total']) ?></strong>
                                <span class="kpi-note kpi-note-info">Gestionadas por este operador</span>
                            </div>
                        </div>
                        <div class="kpi-card">
                            <div>
                                <span class="kpi-label">Inmuebles revisados</span>
                                <strong class="kpi-value"><?= esc((string) $reviewedProperties['total']) ?></strong>
                                <span class="kpi-note kpi-note-primary">Publicaciones aprobadas o rechazadas</span>
                            </div>
                        </div>
                    <?php endif; ?>
                </section>

                <?php if ($showProperties): ?>
                    <section class="panel-card table-card" id="historial-inmuebles" aria-labelledby="section-history-properties">
                        <div class="table-card-heading">
                            <div class="section-header-row">
                                <div>
                                    <h2 id="section-history-properties" class="section-title">Inmuebles</h2>
                                    <p class="section-subtitle">Propiedades asociadas a este titular (incluye inmuebles dados de baja).</p>
                                </div>
                                <span class="badge-pill badge-neutral"><?= esc((string) $properties['total']) ?></span>
                            </div>
                        </div>

                        <?php if ($properties['total'] === 0): ?>
                            <div class="table-card-empty">
                                <div class="empty-state">
                                    <h3 class="empty-state-title">Sin inmuebles registrados</h3>
                                    <p>Esta persona no tiene inmuebles asociados en el sistema.</p>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Inmueble</th>
                                            <th scope="col">Tipo</th>
                                            <th scope="col" class="text-right">Alquiler base</th>
                                            <th scope="col">Estado</th>
                                            <th scope="col">Publicación</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($properties['items'] as $property): ?>
                                            <?php
                                            $propertyId     = (int) $property['id'];
                                            $propertyStatus = (string) ($property['status'] ?? '');
                                            $approvalStatus = (string) ($property['approval_status'] ?? 'approved');
                                            $propDeleted    = ! empty($property['deleted_at']);
                                            ?>
                                            <tr class="<?= $propDeleted ? 'row-deactivated' : '' ?>">
                                                <td>
                                                    <div class="cell-meta">
                                                        <a href="<?= esc(site_url('admin/inmuebles/editar/' . $propertyId)) ?>" class="cell-title link-button">
                                                            <?= esc((string) $property['address']) ?>
                                                        </a>
                                                        <span class="cell-sub"><?= esc((string) $property['city']) ?></span>
                                                    </div>
                                                </td>
                                                <td>
                                                    <?= esc(PropertyModel::labelForType((string) ($property['type'] ?? ''))) ?>
                                                    <?php if ($property['rooms'] !== null): ?>
                                                        <span class="cell-sub"><?= esc((string) $property['rooms']) ?> amb.</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="mono-cell text-right"><?= esc($formatMoney($property['base_rent'])) ?></td>
                                                <td>
                                                    <span class="badge-pill badge-property-<?= esc($propertyStatus) ?>">
                                                        <?= esc(PropertyModel::labelForStatus($propertyStatus)) ?>
                                                    </span>
                                                    <?php if ($propDeleted): ?>
                                                        <span class="badge-pill badge-status-deleted">Dado de baja</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <span class="badge-pill badge-approval-<?= esc($approvalStatus) ?>">
                                                        <?= esc(PropertyModel::labelForApproval($approvalStatus)) ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php $renderBlockPagination($properties, 'properties_page', 'historial-inmuebles', 'inmuebles', 'Paginación de inmuebles'); ?>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>

                <?php if ($showRentalRequests): ?>
                    <section class="panel-card table-card" id="historial-solicitudes" aria-labelledby="section-history-requests">
                        <div class="table-card-heading">
                            <div class="section-header-row">
                                <div>
                                    <h2 id="section-history-requests" class="section-title">Solicitudes de alquiler</h2>
                                    <p class="section-subtitle">Postulaciones enviadas por el inquilino sobre inmuebles disponibles.</p>
                                </div>
                                <span class="badge-pill badge-neutral"><?= esc((string) $rentalRequests['total']) ?></span>
                            </div>
                        </div>

                        <?php if ($rentalRequests['total'] === 0): ?>
                            <div class="table-card-empty">
                                <div class="empty-state">
                                    <h3 class="empty-state-title">Sin solicitudes de alquiler registradas</h3>
                                    <p>Esta persona todavía no envió solicitudes de alquiler.</p>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Solicitud</th>
                                            <th scope="col">Inmueble</th>
                                            <th scope="col">Inicio deseado / Plazo</th>
                                            <th scope="col">Fecha de solicitud</th>
                                            <th scope="col">Estado</th>
                                            <th scope="col">Resuelta por</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($rentalRequests['items'] as $req): ?>
                                            <?php
                                            $reqId        = (int) $req['id'];
                                            $reqStatus    = (string) ($req['status'] ?? '');
                                            $resolverName = ! empty($req['resolved_by'])
                                                ? $personName($req['resolver_first_name'] ?? '', $req['resolver_last_name'] ?? '')
                                                : '—';
                                            ?>
                                            <tr>
                                                <td class="mono-cell">
                                                    <a href="<?= esc(site_url('admin/solicitudes/' . $reqId)) ?>" class="link-button">#SOL-<?= esc((string) $reqId) ?></a>
                                                </td>
                                                <td>
                                                    <div class="cell-meta">
                                                        <span class="cell-title"><?= esc((string) ($req['property_address'] ?? 'Inmueble no disponible')) ?></span>
                                                        <span class="cell-sub"><?= esc((string) ($req['property_city'] ?? '')) ?></span>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div class="cell-meta">
                                                        <span class="mono-cell"><?= esc($formatDate($req['desired_start_date'])) ?></span>
                                                        <span class="cell-sub"><?= esc((string) $req['desired_months']) ?> meses</span>
                                                    </div>
                                                </td>
                                                <td class="mono-cell"><?= esc($formatDateTime($req['created_at'])) ?></td>
                                                <td>
                                                    <span class="badge-pill badge-rental-request-<?= esc($reqStatus) ?>">
                                                        <?= esc(RentalRequestModel::labelForStatus($reqStatus)) ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <div class="cell-meta">
                                                        <span><?= esc($resolverName) ?></span>
                                                        <?php if (! empty($req['resolved_at'])): ?>
                                                            <span class="cell-sub mono-cell"><?= esc($formatDateTime($req['resolved_at'])) ?></span>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php $renderBlockPagination($rentalRequests, 'requests_page', 'historial-solicitudes', 'solicitudes', 'Paginación de solicitudes de alquiler'); ?>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>

                <?php if ($showContracts): ?>
                    <section class="panel-card table-card" id="historial-contratos" aria-labelledby="section-history-contracts">
                        <div class="table-card-heading">
                            <div class="section-header-row">
                                <div>
                                    <h2 id="section-history-contracts" class="section-title">Contratos</h2>
                                    <p class="section-subtitle">Contratos de alquiler vigentes, finalizados o rescindidos en los que participó.</p>
                                </div>
                                <span class="badge-pill badge-neutral"><?= esc((string) $contracts['total']) ?></span>
                            </div>
                        </div>

                        <?php if ($contracts['total'] === 0): ?>
                            <div class="table-card-empty">
                                <div class="empty-state">
                                    <h3 class="empty-state-title">Sin contratos registrados</h3>
                                    <p>Esta persona no tiene contratos de alquiler asociados.</p>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Contrato</th>
                                            <th scope="col">Inmueble</th>
                                            <th scope="col">Contraparte</th>
                                            <th scope="col">Período</th>
                                            <th scope="col" class="text-right">Alquiler mensual</th>
                                            <th scope="col">Estado</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($contracts['items'] as $contract): ?>
                                            <?php
                                            $contractId     = (int) $contract['id'];
                                            $contractStatus = (string) ($contract['status'] ?? '');
                                            $asTenant       = (int) $contract['tenant_id'] === $targetUserId;
                                            $counterparty   = $asTenant
                                                ? 'Propietario: ' . $personName($contract['owner_first_name'] ?? '', $contract['owner_last_name'] ?? '')
                                                : 'Inquilino: ' . $personName($contract['tenant_first_name'] ?? '', $contract['tenant_last_name'] ?? '');
                                            ?>
                                            <tr>
                                                <td class="mono-cell">
                                                    <a href="<?= esc(site_url('admin/contratos/' . $contractId)) ?>" class="link-button">#CTO-<?= esc((string) $contractId) ?></a>
                                                </td>
                                                <td>
                                                    <div class="cell-meta">
                                                        <span class="cell-title"><?= esc((string) ($contract['property_address'] ?? 'Inmueble no disponible')) ?></span>
                                                        <span class="cell-sub">
                                                            <?= esc((string) ($contract['property_city'] ?? '')) ?>
                                                            <?php if (! empty($contract['property_deleted_at'])): ?>
                                                                · Dado de baja
                                                            <?php endif; ?>
                                                        </span>
                                                    </div>
                                                </td>
                                                <td><?= esc($counterparty) ?></td>
                                                <td class="mono-cell">
                                                    <?= esc($formatDate($contract['start_date'])) ?> – <?= esc($formatDate($contract['end_date'])) ?>
                                                </td>
                                                <td class="mono-cell text-right"><?= esc($formatMoney($contract['monthly_rent'])) ?></td>
                                                <td>
                                                    <span class="badge-pill badge-contract-<?= esc($contractStatus) ?>">
                                                        <?= esc(ContractModel::labelForStatus($contractStatus)) ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php $renderBlockPagination($contracts, 'contracts_page', 'historial-contratos', 'contratos', 'Paginación de contratos'); ?>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>

                <?php if ($showInstallments): ?>
                    <section class="panel-card table-card" id="historial-cuotas" aria-labelledby="section-history-installments">
                        <div class="table-card-heading">
                            <div class="section-header-row">
                                <div>
                                    <h2 id="section-history-installments" class="section-title">Cuotas</h2>
                                    <p class="section-subtitle">Cuotas mensuales emitidas para los contratos asociados a esta persona.</p>
                                </div>
                                <span class="badge-pill badge-neutral"><?= esc((string) $installments['total']) ?></span>
                            </div>
                        </div>

                        <?php if ($installments['total'] === 0): ?>
                            <div class="table-card-empty">
                                <div class="empty-state">
                                    <h3 class="empty-state-title">Sin cuotas registradas</h3>
                                    <p>No hay cuotas emitidas asociadas a contratos de esta persona.</p>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Cuota</th>
                                            <th scope="col">Inmueble</th>
                                            <th scope="col">Período</th>
                                            <th scope="col">Vencimiento</th>
                                            <th scope="col" class="text-right">Importe</th>
                                            <th scope="col">Estado</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($installments['items'] as $installment): ?>
                                            <?php
                                            $installmentId     = (int) $installment['id'];
                                            $installmentStatus = (string) ($installment['status'] ?? '');
                                            $baseAmount        = (float) $installment['base_amount'];
                                            $lateFee           = (float) $installment['late_fee'];
                                            $totalAmount       = $baseAmount + $lateFee;
                                            ?>
                                            <tr>
                                                <td>
                                                    <div class="cell-meta">
                                                        <a href="<?= esc(site_url('admin/cuotas/' . $installmentId)) ?>" class="cell-title link-button">
                                                            Cuota #<?= esc((string) $installment['number']) ?>
                                                        </a>
                                                        <span class="cell-sub mono-cell">#CTO-<?= esc((string) $installment['contract_id']) ?></span>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div class="cell-meta">
                                                        <span class="cell-title"><?= esc((string) ($installment['property_address'] ?? '—')) ?></span>
                                                        <span class="cell-sub"><?= esc((string) ($installment['property_city'] ?? '')) ?></span>
                                                    </div>
                                                </td>
                                                <td><?= esc(InstallmentModel::labelForPeriod((string) $installment['period'])) ?></td>
                                                <td class="mono-cell"><?= esc($formatDate($installment['due_date'])) ?></td>
                                                <td class="mono-cell text-right">
                                                    <div><?= esc($formatMoney($totalAmount)) ?></div>
                                                    <?php if ($lateFee > 0): ?>
                                                        <span class="cell-sub">Incluye mora <?= esc($formatMoney($lateFee)) ?></span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <span class="badge-pill badge-installment-<?= esc($installmentStatus) ?>">
                                                        <?= esc(InstallmentModel::labelForStatus($installmentStatus)) ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php $renderBlockPagination($installments, 'installments_page', 'historial-cuotas', 'cuotas', 'Paginación de cuotas'); ?>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>

                <?php if ($showPayments): ?>
                    <section class="panel-card table-card" id="historial-pagos" aria-labelledby="section-history-payments">
                        <div class="table-card-heading">
                            <div class="section-header-row">
                                <div>
                                    <h2 id="section-history-payments" class="section-title">Pagos informados</h2>
                                    <p class="section-subtitle">Comprobantes y pagos informados sobre las cuotas asociadas, con su resolución.</p>
                                </div>
                                <span class="badge-pill badge-neutral"><?= esc((string) $payments['total']) ?></span>
                            </div>
                        </div>

                        <?php if ($payments['total'] === 0): ?>
                            <div class="table-card-empty">
                                <div class="empty-state">
                                    <h3 class="empty-state-title">Sin pagos informados</h3>
                                    <p>No hay pagos informados asociados a los contratos de esta persona.</p>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Pago</th>
                                            <th scope="col">Cuota / Inmueble</th>
                                            <th scope="col">Fecha</th>
                                            <th scope="col" class="text-right">Importe</th>
                                            <th scope="col">Estado</th>
                                            <th scope="col">Resuelto por</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($payments['items'] as $payment): ?>
                                            <?php
                                            $paymentId     = (int) $payment['id'];
                                            $paymentStatus = (string) ($payment['status'] ?? '');
                                            $resolverName  = ! empty($payment['resolved_by'])
                                                ? $personName($payment['resolver_first_name'] ?? '', $payment['resolver_last_name'] ?? '')
                                                : 'Sin resolver';
                                            ?>
                                            <tr>
                                                <td>
                                                    <div class="cell-meta">
                                                        <a href="<?= esc(site_url('admin/pagos/' . $paymentId)) ?>" class="cell-title link-button mono-cell">
                                                            #PAG-<?= esc((string) $paymentId) ?>
                                                        </a>
                                                        <span class="cell-sub mono-cell"><?= esc((string) ($payment['reference_number'] ?? '—')) ?></span>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div class="cell-meta">
                                                        <span class="cell-title">
                                                            <?= esc(InstallmentModel::labelForPeriod((string) $payment['installment_period'])) ?>
                                                            (Cuota #<?= esc((string) $payment['installment_number']) ?>)
                                                        </span>
                                                        <span class="cell-sub"><?= esc((string) ($payment['property_address'] ?? '—')) ?></span>
                                                    </div>
                                                </td>
                                                <td class="mono-cell"><?= esc($formatDate($payment['paid_on'])) ?></td>
                                                <td class="mono-cell text-right">
                                                    <div><?= esc($formatMoney($payment['amount'])) ?></div>
                                                    <span class="cell-sub"><?= esc(PaymentModel::labelForMethod((string) ($payment['method'] ?? ''))) ?></span>
                                                </td>
                                                <td>
                                                    <span class="badge-pill badge-payment-<?= esc($paymentStatus) ?>">
                                                        <?= esc(PaymentModel::labelForStatus($paymentStatus)) ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <div class="cell-meta">
                                                        <span><?= esc($resolverName) ?></span>
                                                        <?php if (! empty($payment['resolved_at'])): ?>
                                                            <span class="cell-sub mono-cell"><?= esc($formatDateTime($payment['resolved_at'])) ?></span>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php $renderBlockPagination($payments, 'payments_page', 'historial-pagos', 'pagos informados', 'Paginación de pagos informados'); ?>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>

                <?php if ($showOperatorBlocks): ?>
                    <section class="panel-card table-card" id="historial-pagos-resueltos" aria-labelledby="section-history-resolved-payments">
                        <div class="table-card-heading">
                            <div class="section-header-row">
                                <div>
                                    <h2 id="section-history-resolved-payments" class="section-title">Pagos resueltos por este operador</h2>
                                    <p class="section-subtitle">Pagos aprobados o rechazados por esta cuenta en tareas de verificación.</p>
                                </div>
                                <span class="badge-pill badge-neutral"><?= esc((string) $resolvedPayments['total']) ?></span>
                            </div>
                        </div>

                        <?php if ($resolvedPayments['total'] === 0): ?>
                            <div class="table-card-empty">
                                <div class="empty-state">
                                    <h3 class="empty-state-title">Sin pagos resueltos</h3>
                                    <p>Este operador todavía no resolvió pagos informados.</p>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Pago</th>
                                            <th scope="col">Inquilino / Inmueble</th>
                                            <th scope="col">Período</th>
                                            <th scope="col" class="text-right">Importe</th>
                                            <th scope="col">Estado</th>
                                            <th scope="col">Resuelto el</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($resolvedPayments['items'] as $payment): ?>
                                            <?php
                                            $paymentId     = (int) $payment['id'];
                                            $paymentStatus = (string) ($payment['status'] ?? '');
                                            ?>
                                            <tr>
                                                <td class="mono-cell">
                                                    <a href="<?= esc(site_url('admin/pagos/' . $paymentId)) ?>" class="link-button">#PAG-<?= esc((string) $paymentId) ?></a>
                                                </td>
                                                <td>
                                                    <div class="cell-meta">
                                                        <span class="cell-title"><?= esc($personName($payment['tenant_first_name'] ?? '', $payment['tenant_last_name'] ?? '')) ?></span>
                                                        <span class="cell-sub"><?= esc((string) ($payment['property_address'] ?? '—')) ?></span>
                                                    </div>
                                                </td>
                                                <td><?= esc(InstallmentModel::labelForPeriod((string) $payment['installment_period'])) ?></td>
                                                <td class="mono-cell text-right"><?= esc($formatMoney($payment['amount'])) ?></td>
                                                <td>
                                                    <span class="badge-pill badge-payment-<?= esc($paymentStatus) ?>">
                                                        <?= esc(PaymentModel::labelForStatus($paymentStatus)) ?>
                                                    </span>
                                                </td>
                                                <td class="mono-cell"><?= esc($formatDateTime($payment['resolved_at'])) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php $renderBlockPagination($resolvedPayments, 'resolved_payments_page', 'historial-pagos-resueltos', 'pagos resueltos', 'Paginación de pagos resueltos'); ?>
                        <?php endif; ?>
                    </section>

                    <section class="panel-card table-card" id="historial-solicitudes-resueltas" aria-labelledby="section-history-resolved-requests">
                        <div class="table-card-heading">
                            <div class="section-header-row">
                                <div>
                                    <h2 id="section-history-resolved-requests" class="section-title">Solicitudes de alquiler resueltas</h2>
                                    <p class="section-subtitle">Solicitudes aprobadas o rechazadas por esta cuenta.</p>
                                </div>
                                <span class="badge-pill badge-neutral"><?= esc((string) $resolvedRequests['total']) ?></span>
                            </div>
                        </div>

                        <?php if ($resolvedRequests['total'] === 0): ?>
                            <div class="table-card-empty">
                                <div class="empty-state">
                                    <h3 class="empty-state-title">Sin solicitudes resueltas</h3>
                                    <p>Este operador todavía no resolvió solicitudes de alquiler.</p>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Solicitud</th>
                                            <th scope="col">Inquilino</th>
                                            <th scope="col">Inmueble</th>
                                            <th scope="col">Estado</th>
                                            <th scope="col">Resuelta el</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($resolvedRequests['items'] as $req): ?>
                                            <?php
                                            $reqId     = (int) $req['id'];
                                            $reqStatus = (string) ($req['status'] ?? '');
                                            ?>
                                            <tr>
                                                <td class="mono-cell">
                                                    <a href="<?= esc(site_url('admin/solicitudes/' . $reqId)) ?>" class="link-button">#SOL-<?= esc((string) $reqId) ?></a>
                                                </td>
                                                <td><?= esc($personName($req['tenant_first_name'] ?? '', $req['tenant_last_name'] ?? '')) ?></td>
                                                <td>
                                                    <div class="cell-meta">
                                                        <span class="cell-title"><?= esc((string) ($req['property_address'] ?? '—')) ?></span>
                                                        <span class="cell-sub"><?= esc((string) ($req['property_city'] ?? '')) ?></span>
                                                    </div>
                                                </td>
                                                <td>
                                                    <span class="badge-pill badge-rental-request-<?= esc($reqStatus) ?>">
                                                        <?= esc(RentalRequestModel::labelForStatus($reqStatus)) ?>
                                                    </span>
                                                </td>
                                                <td class="mono-cell"><?= esc($formatDateTime($req['resolved_at'])) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php $renderBlockPagination($resolvedRequests, 'resolved_requests_page', 'historial-solicitudes-resueltas', 'solicitudes resueltas', 'Paginación de solicitudes resueltas'); ?>
                        <?php endif; ?>
                    </section>

                    <section class="panel-card table-card" id="historial-inmuebles-revisados" aria-labelledby="section-history-reviewed-properties">
                        <div class="table-card-heading">
                            <div class="section-header-row">
                                <div>
                                    <h2 id="section-history-reviewed-properties" class="section-title">Inmuebles revisados</h2>
                                    <p class="section-subtitle">Publicaciones de propietarios aprobadas o rechazadas por esta cuenta.</p>
                                </div>
                                <span class="badge-pill badge-neutral"><?= esc((string) $reviewedProperties['total']) ?></span>
                            </div>
                        </div>

                        <?php if ($reviewedProperties['total'] === 0): ?>
                            <div class="table-card-empty">
                                <div class="empty-state">
                                    <h3 class="empty-state-title">Sin inmuebles revisados</h3>
                                    <p>Este operador todavía no revisó publicaciones de inmuebles.</p>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Inmueble</th>
                                            <th scope="col">Propietario</th>
                                            <th scope="col">Revisión</th>
                                            <th scope="col">Revisado el</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($reviewedProperties['items'] as $property): ?>
                                            <?php
                                            $propertyId     = (int) $property['id'];
                                            $approvalStatus = (string) ($property['approval_status'] ?? 'approved');
                                            ?>
                                            <tr>
                                                <td>
                                                    <div class="cell-meta">
                                                        <a href="<?= esc(site_url('admin/inmuebles/editar/' . $propertyId)) ?>" class="cell-title link-button">
                                                            <?= esc((string) $property['address']) ?>
                                                        </a>
                                                        <span class="cell-sub"><?= esc((string) $property['city']) ?></span>
                                                    </div>
                                                </td>
                                                <td><?= esc($personName($property['owner_first_name'] ?? '', $property['owner_last_name'] ?? '')) ?></td>
                                                <td>
                                                    <span class="badge-pill badge-approval-<?= esc($approvalStatus) ?>">
                                                        <?= esc(PropertyModel::labelForApproval($approvalStatus)) ?>
                                                    </span>
                                                </td>
                                                <td class="mono-cell"><?= esc($formatDateTime($property['reviewed_at'])) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php $renderBlockPagination($reviewedProperties, 'reviewed_properties_page', 'historial-inmuebles-revisados', 'inmuebles revisados', 'Paginación de inmuebles revisados'); ?>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
            </div>
<?php $this->endSection() ?>

<?php $this->section('modals') ?>
    <?php if ($isDeleted): ?>
        <div class="confirm-modal" id="reactivate-user-modal" role="alertdialog" aria-modal="true" aria-labelledby="reactivate-user-title" aria-describedby="reactivate-user-desc" hidden>
            <div class="confirm-modal-dialog">
                <h2 class="confirm-modal-title" id="reactivate-user-title">¿Confirmás la reactivación del usuario?</h2>
                <p class="confirm-modal-text" id="reactivate-user-desc">
                    El usuario <strong id="reactivate-user-name"><?= esc($targetFullName) ?></strong> (<span id="reactivate-user-role"><?= esc($targetRoleLabel) ?></span>)
                    volverá a estado activo: podrá iniciar sesión nuevamente con su contraseña anterior y ser seleccionado
                    en operaciones del sistema, conservando todo su historial.
                </p>
                <div class="confirm-modal-actions">
                    <button type="button" class="btn btn-secondary" id="reactivate-user-cancel">Cancelar</button>
                    <button type="button" class="btn btn-success" id="reactivate-user-confirm">Confirmar reactivación</button>
                </div>
            </div>
        </div>
    <?php endif; ?>
<?php $this->endSection() ?>

<?php $this->section('scripts') ?>
    <script src="<?= esc(base_url('js/users.js')) ?>"></script>
<?php $this->endSection() ?>

