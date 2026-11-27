<?php
/** @var \Systopic\System\Panels\Root\Auth\Panel $this */
$customLogo = \Systopic\System\Settings\ThemeAssets::projectHref('wordLight') !== null;
?>
<div class="authCard cms">
    <a class="logo<?= $customLogo ? ' override' : '' ?>" href="<?= htmlspecialchars((string) $this->href, ENT_QUOTES) ?>">
        <img src="<?= htmlspecialchars(\Systopic\System\Settings\ThemeAssets::href('wordLight'), ENT_QUOTES) ?>" alt="fluxo">
    </a>
	<?php
	// A page below auth/ draws itself (<page>/main.tpl.php); the login and
	// the answers to a sign-in (signedIn, passkeySetup) are views of auth/.
	$form = $this->form ?: 'login';
	if ($this->childSelected?->name === $form) {
		$this->withChildSelected('main');
	} else {
		$this->withView($form);
	}
	?>
	<?php if (!in_array((string) ($this->form ?? 'login'), ['login', 'signedIn', 'passkeySetup', 'loggedOut', 'resetPassword', 'resetCode', 'activationCode', 'setPassword', 'register'], true)) { ?>
		<p class="authFoot"><a class="button transparent authSwitch ajax" data-focus-id="auth-method-choose" href="<?= htmlspecialchars((string) $this->href, ENT_QUOTES) ?>?method=choose"><i class="cmsIcon cmsIcon-arrow-left"></i> Use another method</a></p>
	<?php } ?>
</div>
<?php include('footer.tpl.php'); ?>
