<?php
/**
 * The account's frame: head, section menu, the phone sheet. The open section
 * (a panel below, Panel::SECTIONS) draws itself into the sheet.
 *
 * @var \Systopic\System\Panels\Root\Admin\User\Panel $this
 */

include __DIR__ . '/context.inc.php';

$section = $this->childSelected;
$area = $section?->name ?? '';
$sections = [];
foreach ($this::SECTIONS as $key => $about) {
	$child = $this->child($key);
	if ($child !== null && $child->inNavi) {
		$sections[$key] = [...$about, $child->href];
	}
}
// A phone shows the menu at the account's own address, a section slides in
// over it; going back slides it out. Not for an action: that redraws in place.
$accountDetail = $section !== null;
$accountMotion = \http::ajax() && \http::$method === 'GET' && empty($this->action) ? ($accountDetail ? 'forward' : 'back') : '';
?>
<section class="cms profile" data-account-view="<?= $accountDetail ? 'detail' : 'overview' ?>" data-account-motion="<?= $accountMotion ?>">
    <h1 class="cmsA11yStatus">Account</h1>
    <div class="accountLayout">
    <div class="accountOverview">
	<div class="accountHeader">
	<?php $this->render("actions-bar.tpl.php"); ?>
	<div class="profileHead">
        <div class="signet accountAvatar"><span><?= $e($this->initials) ?></span><?php if ($portrait !== '') { ?><img referrerpolicy="no-referrer" src="<?= $e($portrait) ?>" alt=""><?php } ?></div>
		<div>
			<h1><?= $e($me?->fullname ?: $me?->name ?: 'Profile') ?></h1>
			<?php if ($me?->email) { ?>
				<p><?= $e($me->email) ?></p>
			<?php } ?>

            <?php if ($me?->lastSignIn) { ?>
                <p><i class="cmsIcon cmsIcon-user-clock"></i>Last signed in <?= $e(\Systopic\System\Sys\LocalTime::format($me->lastSignIn, \Systopic\System\Sys\LocalTime::DATETIME)) ?></p>
            <?php } ?>
			<ul class="profileRoles">
				<?php if (\Systopic\System\Auth\Session::isSuperuser(true)) { ?>
					<li class="is-super"><i class="cmsIcon cmsIcon-user-shield"></i>Superuser</li>
				<?php } ?>
				<?php foreach (\Systopic\System\Auth\Session::current()->roles as $role) { ?>
					<li><?= $e($role->name) ?></li>
				<?php } ?>
				<?php if (!\Systopic\System\Auth\Session::isSuperuser(true) && \Systopic\System\Auth\Session::current()->roles === []) { ?>
					<li class="is-none">No role</li>
				<?php } ?>
			</ul>
		</div>
	</div>
	</div>
	<?php if ($preview !== []) { ?>
		<p class="profilePreview"><i class="cmsIcon cmsIcon-eye"></i>Viewing the System as <?= $e(implode(', ', $preview)) ?>. <button type="button" data-cms-action data-on_click="unsetFakeRoles">Stop</button></p>
	<?php } ?>
        <nav class="accountNavigation" aria-label="Account sections">
            <section class="widget accountDesktopNavigation">
                <header><h2><i class="cmsIcon cmsIcon-user"></i>Account settings</h2></header>
                <main><?php include __DIR__ . '/navigation.tpl.php'; ?></main>
            </section>
        </nav>
    </div>
        <div class="accountContent" data-account-sheet data-account-open="<?= $accountDetail ? '1' : '0' ?>" data-mobile-dialog="sheet">
            <section class="accountSectionSurface profile">
                <header class="accountSheetHeader"><h1><?= $e($sections[$area][0] ?? '') ?></h1><ul class="barmenu"><li><a class="ajax button transparent icononly" href="<?= $e($this->href . '?branch=1') ?>" aria-label="Close"><i class="cmsIcon cmsIcon-xmark"></i></a></li></ul></header>
                <main class="accountSectionBody">
                <?php $this->withChildSelected('main'); ?>
                </main>
            </section>
        </div>
    </div>
</section>
<?php if ($codesOn && count($ownDevices) > 5) { ?>
<div class="cms cmslightbox deviceListBox" data-mobile-dialog="sheet" hidden>
	<section>
		<header>
			<h1>My devices</h1>
			<ul class="barmenu">
				<li><button type="button" data-box-close aria-label="Close"><i class="cmsIcon cmsIcon-xmark"></i></button></li>
			</ul>
		</header>
		<main>
			<?php foreach ($ownDevices as $device) { $deviceRow($device); } ?>
		</main>
	</section>
</div>
<?php } ?>
<?php if ($codesOn && $me) { include __DIR__ . '/authDialogs.tpl.php'; } ?>
