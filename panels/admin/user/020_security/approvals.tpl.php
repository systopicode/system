<?php
use Systopic\System\Auth\DeviceName;
if ($localApproval) { ?>
<fluxo-approvals class="<?= isset($approvalRecipient) ? 'cmsBox' : 'widget' ?>" id="approvals" data-feedback="none"
    <?php if (isset($approvalRecipient)) { ?>data-recipient="<?= (int)$approvalRecipient->id ?>"<?php } ?>
    data-browser-name="<?= $e(DeviceName::from(DeviceName::requestAgent())) ?>"
    data-account="<?= $e(parse_url($approval, PHP_URL_FRAGMENT)) ?>" data-login-offer="<?= $e($offer) ?>">
    <header><h2><?php if (isset($approvalRecipient)) { ?>Trusted access<?php } else { ?><i class="cmsIcon cmsIcon-shield-check" aria-hidden="true"></i>Trusted people and devices<?php } ?></h2></header>
    <?php
    // Namespace the shared form and its label references alongside other profile widgets.
    echo str_replace([' id="', ' aria-labelledby="', ' form="', ' for="'],
        [' id="approval-', ' aria-labelledby="approval-', ' form="approval-', ' for="approval-'],
        file_get_contents(dirname(__DIR__, 4).'/approvals/page.html'));
    ?>
</fluxo-approvals>
<?php } else { ?>
<section class="widget" id="approvals">
    <header><h2><i class="cmsIcon cmsIcon-shield-check" aria-hidden="true"></i>Trusted people and devices</h2></header>
    <main><p>Review sensitive actions and manage approved browsers.</p></main>
    <footer><a class="button submit" rel="noopener noreferrer" target="_blank" href="<?= $e($approval) ?>">Manage approvals</a></footer>
</section>
<?php } ?>
