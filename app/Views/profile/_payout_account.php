<?php
/**
 * "Datos de cobro" section of the owner's profile (HU-35): the bank account where the agency transfers the
 * settlements. Saving it asks for the current password because it redirects money.
 *
 * @var array<string, mixed>|null $payoutAccount The saved account, or null when the owner has not loaded it
 */
use App\Models\OwnerPayoutAccountModel;

$errors = session()->getFlashdata('errors');
if (! is_array($errors)) {
    $errors = [];
}

$account = is_array($payoutAccount ?? null) ? $payoutAccount : null;

$fieldValue = static function (string $field) use ($account): string {
    return (string) old($field, (string) ($account[$field] ?? ''), false);
};

$fieldAttributes = static function (string $field, string $help) use ($errors): string {
    $invalid     = isset($errors[$field]);
    $describedBy = $help . ($invalid ? ' ' . $field . '-error' : '');

    return 'class="form-control' . ($invalid ? ' is-invalid' : '') . '"'
        . ' aria-invalid="' . ($invalid ? 'true' : 'false') . '"'
        . ' aria-describedby="' . esc($describedBy, 'attr') . '"';
};

$fieldError = static function (string $field) use ($errors): string {
    if (! isset($errors[$field])) {
        return '';
    }

    return '<p id="' . esc($field, 'attr') . '-error" class="field-error" role="alert">' . esc((string) $errors[$field]) . '</p>';
};
?>
            <section class="panel-card profile-card" id="datos-cobro" aria-labelledby="payout-title">
                <header class="profile-card-header">
                    <div>
                        <h2 id="payout-title" class="section-title">Datos de cobro</h2>
                        <p class="section-subtitle">La cuenta bancaria donde la inmobiliaria te transfiere las liquidaciones de tus alquileres.</p>
                    </div>
                    <?php if ($account !== null): ?>
                        <span class="profile-card-tag profile-card-tag-secure" id="payout-status">Cuenta cargada</span>
                    <?php else: ?>
                        <span class="profile-card-tag profile-card-tag-warning" id="payout-status">Sin cuenta de cobro</span>
                    <?php endif; ?>
                </header>

                <form action="<?= esc(site_url('perfil/datos-cobro')) ?>" method="post" class="profile-form" id="payout-account-form" autocomplete="off">
                    <?= csrf_field() ?>

                    <?php if ($account !== null): ?>
                        <dl class="payout-summary" id="payout-summary">
                            <div>
                                <dt>Banco</dt>
                                <dd><?= esc((string) $account['bank_name']) ?></dd>
                            </div>
                            <div>
                                <dt>Titular</dt>
                                <dd><?= esc((string) $account['account_holder']) ?></dd>
                            </div>
                            <div>
                                <dt>CBU</dt>
                                <dd class="mono-cell"><?= esc(OwnerPayoutAccountModel::formatCbu((string) $account['cbu'])) ?></dd>
                            </div>
                            <div>
                                <dt>Alias</dt>
                                <dd class="mono-cell"><?= esc((string) ($account['alias'] ?? '') !== '' ? (string) $account['alias'] : '—') ?></dd>
                            </div>
                        </dl>
                    <?php else: ?>
                        <div class="profile-warning-notice" role="note" id="payout-missing-notice">
                            <strong>Todavía no cargaste tu cuenta de cobro.</strong>
                            <span>Completala para que la inmobiliaria sepa a qué cuenta transferirte las liquidaciones.</span>
                        </div>
                    <?php endif; ?>

                    <div class="profile-details-grid">
                        <div class="form-field">
                            <label for="bank_name" class="form-label">Banco <span class="required-mark" aria-hidden="true">*</span></label>
                            <input type="text" id="bank_name" name="bank_name" required
                                   maxlength="<?= esc((string) OwnerPayoutAccountModel::BANK_NAME_MAX_LENGTH) ?>"
                                   value="<?= esc($fieldValue('bank_name')) ?>"
                                   placeholder="Ej.: Banco de la Nación Argentina"
                                   <?= $fieldAttributes('bank_name', 'bank_name-help') ?>>
                            <span id="bank_name-help" class="field-help">El banco o la billetera donde está la cuenta.</span>
                            <?= $fieldError('bank_name') ?>
                        </div>

                        <div class="form-field">
                            <label for="account_holder" class="form-label">Titular <span class="required-mark" aria-hidden="true">*</span></label>
                            <input type="text" id="account_holder" name="account_holder" required
                                   maxlength="<?= esc((string) OwnerPayoutAccountModel::HOLDER_MAX_LENGTH) ?>"
                                   value="<?= esc($fieldValue('account_holder')) ?>"
                                   <?= $fieldAttributes('account_holder', 'account_holder-help') ?>>
                            <span id="account_holder-help" class="field-help">Tal como figura en el banco.</span>
                            <?= $fieldError('account_holder') ?>
                        </div>

                        <div class="form-field">
                            <label for="cbu" class="form-label">CBU <span class="required-mark" aria-hidden="true">*</span></label>
                            <input type="text" id="cbu" name="cbu" required inputmode="numeric"
                                   maxlength="30"
                                   value="<?= esc($fieldValue('cbu')) ?>"
                                   placeholder="22 dígitos"
                                   <?= $fieldAttributes('cbu', 'cbu-help') ?>>
                            <span id="cbu-help" class="field-help">Exactamente <?= esc((string) OwnerPayoutAccountModel::CBU_LENGTH) ?> dígitos. Podés pegarlo con espacios o guiones.</span>
                            <?= $fieldError('cbu') ?>
                        </div>

                        <div class="form-field">
                            <label for="alias" class="form-label">Alias <span class="profile-editable-label">Opcional</span></label>
                            <input type="text" id="alias" name="alias"
                                   maxlength="<?= esc((string) OwnerPayoutAccountModel::ALIAS_MAX_LENGTH) ?>"
                                   value="<?= esc($fieldValue('alias')) ?>"
                                   placeholder="Ej.: CASA.SOL.RIO"
                                   <?= $fieldAttributes('alias', 'alias-help') ?>>
                            <span id="alias-help" class="field-help">De <?= esc((string) OwnerPayoutAccountModel::ALIAS_MIN_LENGTH) ?> a <?= esc((string) OwnerPayoutAccountModel::ALIAS_MAX_LENGTH) ?> caracteres: letras, números, puntos o guiones.</span>
                            <?= $fieldError('alias') ?>
                        </div>

                        <div class="form-field profile-field-full profile-current-password">
                            <label for="payout_current_password" class="form-label">Contraseña actual <span class="required-mark" aria-hidden="true">*</span></label>
                            <input type="password" id="payout_current_password" name="payout_current_password" required
                                   maxlength="255" autocomplete="current-password"
                                   <?= $fieldAttributes('payout_current_password', 'payout_current_password-help') ?>>
                            <span id="payout_current_password-help" class="field-help">Cambiar la cuenta redirige tu dinero: confirmá que sos vos con tu contraseña.</span>
                            <?= $fieldError('payout_current_password') ?>
                        </div>
                    </div>

                    <footer class="profile-card-actions">
                        <p>Solo vos y la administración ven estos datos. No aparecen en el catálogo ni en ningún listado público.</p>
                        <button type="submit" class="btn btn-primary" id="btn-save-payout"><?= $account !== null ? 'Actualizar datos de cobro' : 'Guardar datos de cobro' ?></button>
                    </footer>
                </form>
            </section>
