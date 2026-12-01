<?php
/**
 * Notice for an owner who has not loaded the bank account where they receive their settlements (HU-35 Scenario 4).
 * Included in the owner's dashboard (reusable by HU-26) and in their settlements listing (HU-21).
 *
 * @var bool $payoutAccountMissing
 */
if (! ($payoutAccountMissing ?? false)) {
    return;
}
?>
            <section class="panel-card due-soon-alert-card" id="payout-account-missing-alert" aria-labelledby="payout-account-missing-heading">
                <div class="due-soon-alert-heading-row">
                    <span class="badge-pill badge-notification-warning">Datos de cobro</span>
                    <h2 id="payout-account-missing-heading" class="section-title">Todavía no cargaste tu cuenta de cobro</h2>
                </div>
                <p class="panel-subtitle">
                    Cargá el banco, el titular y el CBU de la cuenta donde querés recibir tus liquidaciones.
                    <a href="<?= esc(site_url('perfil') . '#datos-cobro') ?>">Completar mis datos de cobro</a>
                </p>
            </section>
