<?php
/** @var \Systopic\System\Panels\Root\Admin\User\Panel $this  the section */
include dirname(__DIR__) . '/context.inc.php';
?>
<div class="profileGrid" data-account-area="profile">
	<?php if ($me) { ?>
		<section class="widget">
            <header><h2><i class="cmsIcon cmsIcon-id-card"></i>Profile</h2></header>
			<main class="accountProfileFields">
                <?php include dirname(__DIR__) . '/portrait.tpl.php'; ?>
                <div class="fieldGrid">
				<?= \message::flush('account') ?>
				<?= $field('Username', 'text', 'updateUserName', $me->name, 'off') ?>
				<?= $field('Full name', 'text', 'updateUserFullname', $me->fullname) ?>
				<?= $field('Email', 'email', 'updateUserEmail', $me->email, 'off') ?>
                </div>
			</main>
		</section>
	<?php } ?>
</div>
