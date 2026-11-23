<?php
/** @var \Systopic\System\Panels\Root\Admin\User\Panel $this  the section */
include dirname(__DIR__) . '/context.inc.php';
?>
<div class="profileGrid" data-account-area="devices">
	<section class="widget">
		<header>
			<h2><i class="cmsIcon cmsIcon-phone-laptop"></i>Connected devices</h2>
		</header>
		<main>
			<div data-device-feedback="self"><?= \message::flush('devices') ?></div>
			<?php if (!$codesOn) { ?>
				<p class="tagsHint">Device codes are disabled. You can still sign in with your password or a passkey.</p>
			<?php } else { ?>
				<p class="tagsHint">Devices with access to your account. Sign out any you no longer use.</p>
                <div data-own-devices><?php include dirname(__DIR__) . '/ownDevices.tpl.php'; ?></div>
			<?php } ?>
		</main>
		<?php if ($codesOn) { ?>
			<footer class="deviceActionsFooter">
				<?php if (count($ownDevices) > count($devicesShown)) { ?>
					<button type="button" class="cmsBoxMore" data-open-box=".deviceListBox">Show all devices (<?= count($ownDevices) ?>)</button>
				<?php } ?>
				<?php if (count($ownDevices) > 1) { ?>
					<button type="button" class="button" data-on_click="userConfirm" data-action="revokeOtherDevices" data-confirm="Sign out all your other devices?"><i class="cmsIcon cmsIcon-right-from-bracket"></i> Sign out other devices</button>
				<?php } ?>
			</footer>
		<?php } ?>
	</section>
    <?php if ($codesOn && $me) { ?>
        <section class="widget accountConnectDevice">
            <header><h2><i class="cmsIcon cmsIcon-plus"></i>Connect a device</h2></header>
            <main><p class="tagsHint">Use a code to sign in to your account on another phone, tablet or computer.</p></main>
            <footer><?php $pick('self', '', $accountsOf['self']); ?></footer>
        </section>
    <?php } ?>
</div>
