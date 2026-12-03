<?php
/**
 * Server-side confirmation step for reactivating a soft-deleted user (HU-36 Scenario 3).
 * Shown when the reactivation request arrives without `confirmed=1`, e.g. with JavaScript disabled.
 *
 * @var array<string, mixed> $user            Target user row (with role_name)
 * @var string               $targetRoleLabel Spanish label of the target user's role
 * @var string               $returnTo        Allowlisted redirect token (`history`, `edit`, or `index`)
 * @var string               $cancelUrl       Safe URL to return to if the administrator cancels
 */
$targetUserId   = (int) $user['id'];
$targetFullName = trim(((string) $user['first_name']) . ' ' . ((string) $user['last_name']));
$deletedAt      = ! empty($user['deleted_at'])
    ? date('d/m/Y H:i', strtotime((string) $user['deleted_at']))
    : '—';

$this->extend('layouts/panel');
?>
<?php $this->section('content') ?>
            <div class="form-back-row">
                <a href="<?= esc(site_url(ltrim($cancelUrl, '/'))) ?>" class="back-link">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="19" y1="12" x2="5" y2="12"/>
                        <polyline points="12 19 5 12 12 5"/>
                    </svg>
                    <span>Volver</span>
                </a>
            </div>

            <section class="panel-card form-section-card" aria-labelledby="reactivate-heading">
                <div class="section-header">
                    <h1 id="reactivate-heading" class="panel-title">¿Confirmás la reactivación del usuario?</h1>
                </div>

                <p class="confirm-modal-text">
                    El usuario <strong><?= esc($targetFullName) ?></strong> (<span><?= esc($targetRoleLabel) ?></span>)
                    volverá a estado activo: podrá iniciar sesión nuevamente con su contraseña anterior y ser seleccionado
                    en operaciones del sistema, conservando su registro y su historial actual sin crear una cuenta nueva.
                </p>

                <dl class="detail-meta-grid">
                    <div class="audit-item">
                        <dt>Correo electrónico</dt>
                        <dd><?= esc((string) ($user['email'] ?? '—')) ?></dd>
                    </div>
                    <div class="audit-item">
                        <dt>DNI</dt>
                        <dd class="mono-cell"><?= esc((string) ($user['document_number'] ?? '—')) ?></dd>
                    </div>
                    <div class="audit-item">
                        <dt>Fecha de baja</dt>
                        <dd class="mono-cell"><?= esc($deletedAt) ?></dd>
                    </div>
                </dl>

                <form action="<?= esc(site_url('admin/usuarios/reactivar/' . $targetUserId)) ?>" method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="confirmed" value="1">
                    <input type="hidden" name="return_to" value="<?= esc($returnTo) ?>">
                    <div class="confirm-modal-actions">
                        <a href="<?= esc(site_url(ltrim($cancelUrl, '/'))) ?>" class="btn btn-secondary">Cancelar</a>
                        <button type="submit" class="btn btn-success" id="btn-confirm-reactivation">Confirmar reactivación</button>
                    </div>
                </form>
            </section>
<?php $this->endSection() ?>

