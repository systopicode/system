<?php
/** @var \Systopic\System\Panels\Root\Admin\User\Panel $this  the section */
use Systopic\System\Auth\SignInGrant;

include dirname(__DIR__) . '/context.inc.php';
?>
<div class="profileGrid" data-account-area="pairing">
	<?php if ($codesOn && SignInGrant::mayScreens($this)) { ?>
		<section class="widget">
			<header>
				<h2><i class="cmsIcon cmsIcon-tv"></i>Pair a screen</h2>
			</header>
            <main><div data-device-feedback="screen"><?= \message::flush('devicesScreen') ?></div><p class="tagsHint">Choose the screen account to use on the display, then scan or create a code.</p><?php $accountChoices('screen', $accountsOf['screen']); ?></main>
			<?php if ($accountsOf['screen'] !== []) { ?>
				<footer>
					<?php $pick('screen', 'Screen', $accountsOf['screen']); ?>
				</footer>
			<?php } ?>
		</section>
	<?php } ?>
	<?php if ($codesOn && SignInGrant::mayPersons($this)) { ?>
		<section class="widget">
			<header>
				<h2><i class="cmsIcon cmsIcon-user-key"></i>Authorize a person</h2>
			</header>
			<main>
				<div data-device-feedback="person"><?= \message::flush('devicesPerson') ?></div>
				<p class="tagsHint">Choose the person to sign in on another device, then scan or create a code.</p>
                <?php $accountChoices('person', $accountsOf['person']); ?>
				<?php if ($accountsOf['person'] === []) { ?>
					<p class="profileEmpty">No other people are available to authorize.</p>
				<?php } ?>
			</main>
			<?php if ($accountsOf['person'] !== []) { ?>
				<footer>
					<?php $pick('person', 'User', $accountsOf['person']); ?>
				</footer>
			<?php } ?>
		</section>
	<?php } ?>
    <?php if ($codesOn && SignInGrant::mayScreens($this)) { ?>
        <section class="widget accountWide">
            <header><h2><i class="cmsIcon cmsIcon-tv"></i>Connected screens</h2></header>
            <main><div data-paired-screen-devices><?php include dirname(__DIR__) . '/pairedDevices.tpl.php'; ?></div></main>
        </section>
    <?php } ?>
</div>
