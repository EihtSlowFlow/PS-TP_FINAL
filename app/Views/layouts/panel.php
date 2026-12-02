<?php
/**
 * Shared layout of every authenticated panel page (sidebar, topbar, flash messages).
 *
 * Child views extend it and fill the `content` section; they may also define `modals`
 * (rendered after the page wrapper) and `scripts` (rendered right before </body>).
 *
 * @var string $pageTitle
 * @var string $breadcrumb
 * @var string $activeMenu
 * @var string $userName
 * @var string $userEmail
 * @var string $userRole
 * @var string $roleLabel
 * @var string $initials
 * @var int    $pendingPropertyCount Properties waiting for review (administration menu badge, HU-33)
 */
use App\Models\NotificationModel;

$flashError              = session()->getFlashdata('error');
$flashSuccess            = session()->getFlashdata('success');
$pendingPropertyCount    = (int) ($pendingPropertyCount ?? 0);
$pendingRequestCount     = (int) ($pendingRequestCount ?? 0);
$pendingPaymentCount     = (int) ($pendingPaymentCount ?? 0);
$unreadNotificationCount = (int) ($unreadNotificationCount ?? 0);
$recentNotifications     = is_array($recentNotifications ?? null) ? $recentNotifications : [];
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($pageTitle) ?> - InmoGestión 2026</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= esc(base_url('css/tokens.css')) ?>">
    <link rel="stylesheet" href="<?= esc(base_url('css/panel.css')) ?>">
    <script src="<?= esc(base_url('js/layout.js')) ?>"></script>
</head>
<body class="panel-page">

    <aside class="panel-sidebar" id="panel-sidebar" aria-label="Menú principal">
        <div>
            <div class="sidebar-brand">
                <div class="sidebar-brand-icon" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>
                        <polyline points="9 22 9 12 15 12 15 22"/>
                    </svg>
                </div>
                <div>
                    <span class="sidebar-brand-title">InmoGestión</span>
                    <span class="sidebar-brand-sub">Plataforma Inmobiliaria 2026</span>
                </div>
            </div>

            <nav class="sidebar-nav">
                <?php if ($userRole === 'admin' || $userRole === 'employee'): ?>
                    <a href="<?= esc(site_url('admin/dashboard')) ?>" class="sidebar-link<?= $activeMenu === 'dashboard' ? ' is-active' : '' ?>">
                        <span>Dashboard</span>
                    </a>
                    <?php if ($userRole === 'admin'): ?>
                        <a href="<?= esc(site_url('admin/usuarios')) ?>" class="sidebar-link<?= $activeMenu === 'usuarios' ? ' is-active' : '' ?>">
                            <span>Usuarios</span>
                        </a>
                    <?php endif; ?>
                    <a href="<?= esc(site_url('admin/inmuebles')) ?>" class="sidebar-link<?= $activeMenu === 'inmuebles' ? ' is-active' : '' ?>">
                        <span>Inmuebles</span>
                        <?php if ($pendingPropertyCount > 0): ?>
                            <?php /* HU-33: the queue of properties published by owners that still need review. */ ?>
                            <span class="sidebar-badge" id="pending-properties-badge" title="Inmuebles pendientes de aprobación">
                                <?= esc((string) $pendingPropertyCount) ?>
                                <span class="sr-only"><?= $pendingPropertyCount === 1 ? 'pendiente' : 'pendientes' ?> de aprobación</span>
                            </span>
                        <?php endif; ?>
                    </a>
                    <a href="<?= esc(site_url('admin/solicitudes')) ?>" class="sidebar-link<?= $activeMenu === 'solicitudes' ? ' is-active' : '' ?>">
                        <span>Solicitudes</span>
                        <?php if ($pendingRequestCount > 0): ?>
                            <?php /* HU-31: the queue of tenant rental requests waiting for review. */ ?>
                            <span class="sidebar-badge" id="pending-requests-badge" title="Solicitudes de alquiler pendientes">
                                <?= esc((string) $pendingRequestCount) ?>
                                <span class="sr-only"><?= $pendingRequestCount === 1 ? 'pendiente' : 'pendientes' ?> de revisión</span>
                            </span>
                        <?php endif; ?>
                    </a>
                    <a href="<?= esc(site_url('admin/contratos')) ?>" class="sidebar-link<?= $activeMenu === 'contratos' ? ' is-active' : '' ?>">
                        <span>Contratos</span>
                    </a>
                    <a href="<?= esc(site_url('admin/cuotas/emitir')) ?>" class="sidebar-link<?= $activeMenu === 'cuotas' ? ' is-active' : '' ?>">
                        <span>Cuotas</span>
                    </a>
                    <a href="<?= esc(site_url('admin/cuotas')) ?>" class="sidebar-link<?= $activeMenu === 'cobranzas' ? ' is-active' : '' ?>">
                        <span>Cobranzas</span>
                    </a>
                    <a href="<?= esc(site_url('admin/pagos')) ?>" class="sidebar-link<?= $activeMenu === 'pagos' ? ' is-active' : '' ?>">
                        <span>Pagos</span>
                        <?php if ($pendingPaymentCount > 0): ?>
                            <?php /* HU-17: payments reported by tenants that still need review. */ ?>
                            <span class="sidebar-badge" id="pending-payments-badge" title="Pagos pendientes de revisión">
                                <?= esc((string) $pendingPaymentCount) ?>
                                <span class="sr-only"><?= $pendingPaymentCount === 1 ? 'pendiente' : 'pendientes' ?> de revisión</span>
                            </span>
                        <?php endif; ?>
                    </a>
                    <a href="<?= esc(site_url('admin/pagos/historial')) ?>" class="sidebar-link<?= $activeMenu === 'pagos-historial' ? ' is-active' : '' ?>">
                        <span>Historial</span>
                    </a>
                    <a href="<?= esc(site_url('admin/reportes/morosidad')) ?>" class="sidebar-link<?= $activeMenu === 'reportes' ? ' is-active' : '' ?>">
                        <span>Reportes</span>
                    </a>
                    <?php if ($userRole === 'admin'): ?>
                        <?php /* HU-19: settlements move money, so only the administrator sees them. */ ?>
                        <a href="<?= esc(site_url('admin/liquidaciones')) ?>" class="sidebar-link<?= $activeMenu === 'liquidaciones' ? ' is-active' : '' ?>">
                            <span>Liquidaciones</span>
                        </a>
                    <?php endif; ?>
                <?php elseif ($userRole === 'owner'): ?>
                    <a href="<?= esc(site_url('propietario/dashboard')) ?>" class="sidebar-link<?= $activeMenu === 'propietario-dashboard' ? ' is-active' : '' ?>">
                        <span>Dashboard</span>
                    </a>
                    <a href="<?= esc(site_url('propietario/inmuebles')) ?>" class="sidebar-link<?= $activeMenu === 'propietario-inmuebles' ? ' is-active' : '' ?>">
                        <span>Mis inmuebles</span>
                    </a>
                    <a href="<?= esc(site_url('propietario/contratos')) ?>" class="sidebar-link<?= $activeMenu === 'propietario-contratos' ? ' is-active' : '' ?>">
                        <span>Mis contratos</span>
                    </a>
                    <?php /* HU-21: the owner's own settlements and receipts. */ ?>
                    <a href="<?= esc(site_url('propietario/liquidaciones')) ?>" class="sidebar-link<?= $activeMenu === 'propietario-liquidaciones' ? ' is-active' : '' ?>">
                        <span>Liquidaciones</span>
                    </a>
                    <a href="<?= esc(site_url('perfil')) ?>" class="sidebar-link<?= $activeMenu === 'perfil' ? ' is-active' : '' ?>">
                        <span>Mi perfil</span>
                    </a>
                <?php elseif ($userRole === 'tenant'): ?>
                    <a href="<?= esc(site_url('inquilino/estado-cuenta')) ?>" class="sidebar-link<?= $activeMenu === 'inquilino-estado-cuenta' ? ' is-active' : '' ?>">
                        <span>Estado de cuenta</span>
                    </a>
                    <a href="<?= esc(site_url('inquilino/contratos')) ?>" class="sidebar-link<?= $activeMenu === 'inquilino-contratos' ? ' is-active' : '' ?>">
                        <span>Mi contrato</span>
                    </a>
                    <a href="<?= esc(site_url('catalogo-inmuebles')) ?>" class="sidebar-link<?= $activeMenu === 'inquilino-buscar-inmuebles' ? ' is-active' : '' ?>">
                        <span>Buscar inmuebles</span>
                    </a>
                    <a href="<?= esc(site_url('inquilino/solicitudes')) ?>" class="sidebar-link<?= $activeMenu === 'inquilino-solicitudes' ? ' is-active' : '' ?>">
                        <span>Mis solicitudes</span>
                    </a>
                    <a href="<?= esc(site_url('inquilino/mis-pagos')) ?>" class="sidebar-link<?= $activeMenu === 'inquilino-mis-pagos' ? ' is-active' : '' ?>">
                        <span>Mis pagos</span>
                    </a>
                    <a href="<?= esc(site_url('perfil')) ?>" class="sidebar-link<?= $activeMenu === 'perfil' ? ' is-active' : '' ?>">
                        <span>Mi perfil</span>
                    </a>
                <?php endif; ?>
            </nav>
        </div>

        <div class="sidebar-user-footer">
            <div class="sidebar-user-card">
                <div class="sidebar-user-info">
                    <div class="user-avatar" aria-hidden="true"><?= esc($initials) ?></div>
                    <div>
                        <span class="sidebar-user-name"><?= esc($userName) ?></span>
                        <span class="sidebar-user-role"><?= esc($roleLabel) ?></span>
                    </div>
                </div>

                <?php /* HU-03: logout is a POST with CSRF token; available from every panel through this layout. */ ?>
                <form action="<?= esc(site_url('auth/logout')) ?>" method="post" class="logout-form">
                    <?= csrf_field() ?>
                    <button type="submit" class="action-icon-btn action-icon-btn-danger" id="btn-logout" title="Cerrar sesión" aria-label="Cerrar sesión">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
                            <polyline points="16 17 21 12 16 7"/>
                            <line x1="21" y1="12" x2="9" y2="12"/>
                        </svg>
                    </button>
                </form>
            </div>
        </div>
    </aside>

    <div class="panel-wrapper">
        <header class="panel-topbar">
            <div class="topbar-start">
                <?php /* Mobile drawer toggle: shown only below 900 px and only when public/js/layout.js is running. */ ?>
                <button type="button" class="sidebar-toggle" id="sidebar-toggle" aria-controls="panel-sidebar" aria-expanded="false" aria-label="Abrir menú">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="3" y1="6" x2="21" y2="6"/>
                        <line x1="3" y1="12" x2="21" y2="12"/>
                        <line x1="3" y1="18" x2="21" y2="18"/>
                    </svg>
                </button>
                <div class="breadcrumb">
                    <span>InmoGestión</span>
                    <span aria-hidden="true">/</span>
                    <span class="breadcrumb-current"><?= esc($breadcrumb) ?></span>
                </div>
            </div>
            <div class="topbar-meta">
                <div class="notification-bell-wrapper" id="notification-bell-wrapper">
                    <a href="<?= esc(site_url('notificaciones')) ?>"
                       class="notification-bell-btn<?= $activeMenu === 'notificaciones' ? ' is-active' : '' ?>"
                       id="notification-bell-toggle"
                       aria-expanded="false"
                       aria-controls="notification-popover"
                       aria-label="Notificaciones<?= $unreadNotificationCount > 0 ? ' (' . $unreadNotificationCount . ' sin leer)' : '' ?>"
                       title="Notificaciones">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/>
                            <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
                        </svg>
                        <?php if ($unreadNotificationCount > 0): ?>
                            <span class="notification-bell-badge" id="unread-notifications-badge">
                                <?= esc($unreadNotificationCount > 99 ? '99+' : (string) $unreadNotificationCount) ?>
                                <span class="sr-only"><?= $unreadNotificationCount === 1 ? 'notificación sin leer' : 'notificaciones sin leer' ?></span>
                            </span>
                        <?php endif; ?>
                    </a>

                    <div class="notification-popover" id="notification-popover" role="region" aria-label="Notificaciones recientes" hidden>
                        <div class="notification-popover-header">
                            <div class="notification-popover-title-row">
                                <span class="notification-popover-title">Notificaciones</span>
                                <?php if ($unreadNotificationCount > 0): ?>
                                    <span class="badge-pill badge-info"><?= esc((string) $unreadNotificationCount) ?> sin leer</span>
                                <?php endif; ?>
                            </div>
                            <?php if ($unreadNotificationCount > 0): ?>
                                <form action="<?= esc(site_url('notificaciones/leer-todas')) ?>" method="post" class="inline-action-form">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="origin" value="popover">
                                    <button type="submit" class="notification-popover-mark-all">Marcar todas</button>
                                </form>
                            <?php endif; ?>
                        </div>

                        <?php if ($recentNotifications === []): ?>
                            <div class="notification-popover-empty">
                                No tenés notificaciones registradas.
                            </div>
                        <?php else: ?>
                            <ul class="notification-popover-list">
                                <?php foreach ($recentNotifications as $item): ?>
                                    <?php
                                        $itemId      = (int) $item['id'];
                                        $itemType    = (string) $item['type'];
                                        $itemUnread  = empty($item['read_at']);
                                        $itemTone    = NotificationModel::toneForType($itemType);
                                        $itemTarget  = NotificationModel::targetPathFor($item, $userRole);
                                        $itemTime    = ! empty($item['created_at']) ? date('d/m H:i', strtotime((string) $item['created_at'])) : '';
                                    ?>
                                    <li class="notification-popover-item<?= $itemUnread ? ' is-unread' : '' ?>">
                                        <div class="notification-popover-item-head">
                                            <span class="badge-pill badge-notification-<?= esc($itemTone) ?>"><?= esc(NotificationModel::labelForType($itemType)) ?></span>
                                            <span class="notification-popover-time"><?= esc($itemTime) ?></span>
                                        </div>
                                        <p class="notification-popover-message"><?= esc((string) $item['message']) ?></p>
                                        <div class="notification-popover-item-actions">
                                            <?php if ($itemTarget !== null && $itemUnread): ?>
                                                <form action="<?= esc(site_url('notificaciones/' . $itemId . '/leer')) ?>" method="post" class="inline-action-form">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="open_target" value="1">
                                                    <button type="submit" class="link-button"><?= esc(NotificationModel::actionLabelFor($itemType)) ?></button>
                                                </form>
                                            <?php elseif ($itemTarget !== null): ?>
                                                <a href="<?= esc(site_url($itemTarget)) ?>" class="link-button"><?= esc(NotificationModel::actionLabelFor($itemType)) ?></a>
                                            <?php endif; ?>
                                            <?php if ($itemUnread): ?>
                                                <form action="<?= esc(site_url('notificaciones/' . $itemId . '/leer')) ?>" method="post" class="inline-action-form">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="origin" value="popover">
                                                    <button type="submit" class="notification-popover-mark-one">Marcar leída</button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>

                        <div class="notification-popover-footer">
                            <a href="<?= esc(site_url('notificaciones')) ?>" class="link-button">Ver todas las notificaciones</a>
                        </div>
                    </div>
                </div>

                <span class="role-badge">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                    </svg>
                    <span><?= esc($roleLabel) ?></span>
                </span>
            </div>
        </header>

        <main class="panel-content">
            <?php if (is_string($flashError) && $flashError !== ''): ?>
                <div class="panel-flash panel-flash-danger" role="alert">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="10"/>
                        <line x1="12" y1="8" x2="12" y2="12"/>
                        <line x1="12" y1="16" x2="12.01" y2="16"/>
                    </svg>
                    <span><?= esc($flashError) ?></span>
                </div>
            <?php endif; ?>

            <?php if (is_string($flashSuccess) && $flashSuccess !== ''): ?>
                <div class="panel-flash panel-flash-success" role="status">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                        <polyline points="22 4 12 14.01 9 11.01"/>
                    </svg>
                    <span><?= esc($flashSuccess) ?></span>
                </div>
            <?php endif; ?>

            <?= $this->renderSection('content') ?>
        </main>
    </div>

    <div class="sidebar-overlay" id="sidebar-overlay" hidden></div>

    <?= $this->renderSection('modals') ?>
    <?= $this->renderSection('scripts') ?>
</body>
</html>
