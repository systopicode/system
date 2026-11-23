<?php
/** The auth panel's texts, in a lightbox. @var \Systopic\System\Panels\Root\Admin\Legal\Panel $this  legal/, or a page below it */
$pages = $this::PAGES;
$page = $this->page;
if (!isset($pages[$page])) {
	return;
}
?>
<div class="cmslightbox cms legalText">
	<section>
		<header>
			<h1><?= $pages[$page] ?></h1>
			<ul class="barmenu">
				<li><a class="ajax" href="<?= htmlspecialchars($this->legal()->parent->href, ENT_QUOTES) ?>" aria-label="Close"><i class="cmsIcon cmsIcon-xmark"></i></a></li>
			</ul>
		</header>
		<main>
			<?php // the text is the auth page's (auth/<nnn>_<page>/main.tpl.php)
			$this->render((string) (glob(dirname(__DIR__, 2) . "/auth/*_$page/main.tpl.php")[0] ?? '')); ?>
		</main>
	</section>
</div>
