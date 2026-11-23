<?php
/** @var \Systopic\System\Panels\Root\Admin\User\Panel $this  the section */
include dirname(__DIR__) . '/context.inc.php';
?>
<div class="profileGrid" data-account-area="security">
	<?php if ($me) { echo \Systopic\System\Auth\Passkeys::render($me, 'widget'); include dirname(__DIR__) . '/password.tpl.php'; } ?>
</div>
