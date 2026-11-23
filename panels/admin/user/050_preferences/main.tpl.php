<?php
/** @var \Systopic\System\Panels\Root\Admin\User\Panel $this  the section */
include dirname(__DIR__) . '/context.inc.php';
?>
<div class="profileGrid" data-account-area="preferences">
	<?php if ($me) {
		$appearance = (string) ($me->appearance ?? '');
		if (!in_array($appearance, ['light', 'dark', 'system'], true)) {
			$appearance = 'system';
		}
	?>
	<section class="widget">
		<header><h2><i class="cmsIcon cmsIcon-sun"></i>Appearance</h2></header>
		<main>
			<p class="tagsHint">Choose Light or Dark, or use System to follow this device’s appearance.</p>
			<div class="appearanceChoices" role="radiogroup" aria-label="Appearance">
				<?php foreach (['light' => ['cmsIcon cmsIcon-sun', 'Light', 'Light background.'], 'dark' => ['cmsIcon cmsIcon-moon', 'Dark', 'Dark background.'], 'system' => ['cmsIcon cmsIcon-circle-half-stroke', 'System', 'Matches this device.']] as $value => $choice) { ?>
					<button type="button" role="radio" tabindex="<?= $appearance === $value ? '0' : '-1' ?>" data-on_click="updateAppearance" data-value="<?= $value ?>" aria-checked="<?= $appearance === $value ? 'true' : 'false' ?>"><i class="<?= $choice[0] ?>"></i><span><?= $choice[1] ?></span><small><?= $choice[2] ?></small></button>
				<?php } ?>
			</div>
		</main>
    </section>
    <section class="widget">
        <header><h2><i class="cmsIcon cmsIcon-arrow-rotate-left"></i>Reset layout</h2></header>
        <main>
            <?= \message::flush('layout') ?>
            <p class="tagsHint">Restore your default workspace: open panels, expanded trees, filters and sorting.</p>
        </main>
        <footer>
			<button type="button" class="button submit" data-on_click="userConfirm" data-action="resetState" data-confirm="Reset your layout, filters and sorting in all sections?"><i class="cmsIcon cmsIcon-arrow-rotate-left"></i>Reset layout</button>
		</footer>
	</section>
	<?php } ?>
</div>
