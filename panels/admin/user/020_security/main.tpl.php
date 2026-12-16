<?php
/** @var \Systopic\System\Panels\Root\Admin\User\Panel $this  the section */
include dirname(__DIR__) . '/context.inc.php';
?>
<div class="profileGrid" data-account-area="security">
    <?php if ($me && ($approval = \Systopic\System\Auth\Approval::link())) { ?>
    <?php $first = \Systopic\System\Auth\LocalApprovals::setup() !== null; ?>
    <section class="widget">
        <header><h2>Trusted people and devices</h2></header>
        <main><p><?= $first ? 'Use the private activation file from setup and a passkey to authorise your first browser.' : 'Register this browser, review actions and manage trusted people if authorised.' ?></p></main>
        <footer><a class="button" rel="noopener noreferrer" target="_blank" href="<?= $e($approval) ?>"><?= $first ? 'Set up approvals' : 'Manage approvals' ?></a></footer>
    </section>
    <?php } ?>
	<?php if ($me) { echo \Systopic\System\Auth\Passkeys::render($me, 'widget'); include dirname(__DIR__) . '/password.tpl.php'; } ?>
</div>
