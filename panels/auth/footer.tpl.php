<?php
/** @var \Systopic\System\Panels\Root\Auth\Panel $this */
$revision = $this->revision();
$gui = (string) array_key_first($this->releases);
$site = rtrim((string) http::$root, '/') . '/';
?>
<footer class="authFooter">
	<span>© <?= date('Y') ?> systopic GmbH · <a href="<?= htmlspecialchars($this->href . 'releases/', ENT_QUOTES) ?>" class="ajax" title="Release notes">GUI <?= htmlspecialchars($gui, ENT_QUOTES) ?><?php if ($revision !== '') { ?> · <?= htmlspecialchars($revision, ENT_QUOTES) ?><?php } ?></a></span>
	<nav aria-label="Help and legal information">
		<a href="<?= htmlspecialchars($this->href . 'license/', ENT_QUOTES) ?>" class="ajax"><i class="cmsIcon cmsIcon-file-contract"></i> License</a>
		<a href="<?= htmlspecialchars($this->href . 'imprint/', ENT_QUOTES) ?>" class="ajax"><i class="cmsIcon cmsIcon-building"></i> Imprint</a>
		<a href="<?= htmlspecialchars($this->href . 'privacy/', ENT_QUOTES) ?>" class="ajax"><i class="cmsIcon cmsIcon-shield-halved"></i> Privacy</a>
		<a class="cmsExternalLink" href="<?= htmlspecialchars($site, ENT_QUOTES) ?>" target="_blank" rel="noopener">Website<i class="cmsIcon cmsIcon-up-right-from-square" aria-hidden="true"></i></a>
		<a href="https://fluxo-help.1f2c.de" target="_blank" rel="noopener"><i class="cmsIcon cmsIcon-question-circle"></i> Help</a>
	</nav>
</footer>
