<?php
/** @var \Systopic\System\Panels\Root\Admin\User\Panel $this  the section */
include dirname(__DIR__) . '/context.inc.php';
?>
<div class="profileGrid" data-account-area="security">
    <?php
    $approval = $me ? \Systopic\System\Auth\Approval::link() : null;
    if ($approval) {
        $localApproval = \Systopic\System\Auth\LocalApprovals::enabled();
        $offer = '';
        if ($localApproval && \Systopic\System\Auth\Passkeys::available()) {
            $loginKeys = \Systopic\System\Queries\Passkeys\Passkeys::ofUser($this->scope, (int) $me->id, \Systopic\System\Auth\Passkeys::project());
            $offer = \Systopic\System\Auth\LocalApprovals::loginOffer((int) $me->id, $loginKeys);
        }
        include __DIR__.'/approvals.tpl.php';
        echo '<div>';
    }
    if ($me) {
        echo \Systopic\System\Auth\Passkeys::render($me, 'widget');
        include dirname(__DIR__).'/password.tpl.php';
    }
    if ($approval) echo '</div>';
    ?>
</div>
