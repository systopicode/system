<?php
$this->loadJS();
// Search has no page of its own. Keep the open module behind it. The footer
// texts stay over the dashboard: another module there looks like a wrong page,
// and closing it builds the dashboard again at the top.
$selected = $this->childSelected;
$behind = '';
if ($selected !== null && !$selected->inNavi && $selected->name === 'search') {
	$name = (string) ($this->state->submoduleName ?? '');
	$keep = $name !== '' ? $this->child($name) : null;
	if ($keep !== null && $keep->inNavi) {
		$behind = $name;
	}
}
$surface = function (string $view, ?callable $fn = null) use ($behind) {
	if ($behind !== '') {
		return $this->withChild($behind, $view, $fn);
	}
	return $fn === null ? $this->withChildSelected($view) : $this->withChildSelected($view, $fn);
};
$module = $behind !== '' ? $this->child($behind) : $this->childSelected;
// A direct visit to the search address has no page of its own. The dialog
// opened from the menu does not come through here: it is drawn onto the
// page that is already open.
$home = $behind !== '' ? false : !$surface('main', static fn() => null);
// A sheet only where a list stays behind a leaf. A branch (Logs) only
// unfolds its submenu. Dashboard, backup and the profile are the page.
$deep = $module;
if ($deep !== null) {
	while ($deep->childSelected !== null && $deep->childSelected->inNavi) {
		$deep = $deep->childSelected;
	}
}
$deepHasChildren = false;
if ($deep !== null && $deep !== $module) {
	for ($child = $deep->firstChild; $child !== null; $child = $child->next) {
		if ($child->inNavi) {
			$deepHasChildren = true;
			break;
		}
	}
}
$branchOnly = (string) (\http::get('branch') ?? '') === '1';
$sheet = !$branchOnly
	&& $module !== null && $module->inNavi
	&& !in_array($module->name, ['backup', 'user'], true)
	&& (
		($module->name === 'pages' && (int) ($module->state->id ?? 0) > 1)
		|| ($module->childSelected !== null && $deep !== $module && !$deepHasChildren)
	);
?>

<?php
// Search is only the dialog. The shell keeps the module that was open,
// so the pylon and the page do not switch to another one.
$shellPath = $this->path;
if ($behind !== '') {
	$remembered = $this->state->submodulePath ?? [];
	if (is_array($remembered) && $remembered !== []) {
		$shellPath = $remembered;
	}
}
?>
<body data-1p-ignore data-bwignore="true" class="cms <?= 'CMS_VERSIONDATE' ?> <?= implode(' ', $shellPath) ?> <?= 'system' ?>"<?= $sheet ? ' data-cms-window="edit"' : '' ?>>
    <a class="cmsSkipLink" href="#cms-main">Skip to content</a>
    <div class="cmsLoadState cms" role="status" aria-live="polite"><i class="cmsIcon cmsIcon-spinner cmsIcon-spin" aria-hidden="true"></i><span>Preparing your workspace…</span><button type="button" class="button transparent" onclick="location.reload()" hidden><i class="cmsIcon cmsIcon-arrows-rotate"></i>Reload</button></div>
	<header class="cmsMobileHeader cms">
		<button type="button" data-cms-window="menu" aria-label="Open navigation" aria-expanded="false"><i class="cmsIcon cmsIcon-bars"></i></button>
		<a class="cmsMobileDashboardBrand" href="<?= http::$root ?>admin/" aria-label="Dashboard"><img src="<?= htmlspecialchars(\Systopic\System\Settings\ThemeAssets::href('wordDark'), ENT_QUOTES) ?>" alt="fluxo"></a>
		<strong data-cms-module><?= htmlspecialchars((string) ($module?->label ?? ''), ENT_QUOTES, 'UTF-8') ?></strong>
		<?= \Systopic\System\Sys\WebApp::stageBadge() ?>
		<a class="ajax cmsSearchLink" href="<?= http::$root ?>admin/search/" aria-label="Search"><i class="cmsIcon cmsIcon-magnifying-glass"></i></a>
		<button type="button" class="cmsMobileMenuClose" data-cms-window="menu" aria-label="Close navigation"><i class="cmsIcon cmsIcon-xmark"></i></button>
	</header>
	<main role="presentation"<?= DEBUG() ? ' data-debug' : '' ?>>
		<div class="main cms">
			<header>
				<a class="cmsBrand" href="<?= http::$root ?>admin/" title="fluxo">
					<img class="brandMark" src="<?= htmlspecialchars(\Systopic\System\Settings\ThemeAssets::href('signet'), ENT_QUOTES) ?>" alt="fluxo">
					<img class="brandFull" src="<?= htmlspecialchars(\Systopic\System\Settings\ThemeAssets::href('wordDark'), ENT_QUOTES) ?>" alt="fluxo">
				</a>
			</header>
			<nav aria-label="Main navigation">
				<ul>
					<?php $this->withView('menu'); ?>
				</ul>
				<div class="bottomMenu">
					<?php $hotkey = \Systopic\System\Sys\Search::hotkey(); ?>
					<a class="cmsHelp cmsSearchLink ajax" href="<?= http::$root ?>admin/search/" title="Search (<?= $hotkey ?>)">
						<i class="cmsIcon cmsIcon-duotone cmsIcon-magnifying-glass"></i><span>Search</span><kbd class="cmsKeys"><?= $hotkey ?></kbd>
					</a>
					<a class="cmsHelp" target="_blank" rel="noopener" href="https://fluxo-help.1f2c.de" title="Help">
						<i class="cmsIcon cmsIcon-duotone cmsIcon-circle-question"></i><span>Help</span>
					</a>
					<?php $this->withChild('user', 'signetmenu'); ?>
					<?= \Systopic\System\Sys\WebApp::stageBadge() ?>
				</div>
			</nav>
		</div>
		<?php $surface('pylon'); ?>
		<div class="content" id="cms-main" role="main" tabindex="-1"<?= $sheet ? ' data-cms-sheet="1"' : '' ?>>
			<header class="cms">
				<?php $surface('controls'); ?>
				<?php $this->withView('preview'); ?>
			</header>
			<?php
			echo message::flush(['template']);
			echo '<div class=flexRow>';
			echo '	<div class=flexColumn>';

			if ($home) {
				$this->withView('home');
			} elseif ($behind === '') {
				$surface('main');
			}

			if ($behind === '') {
				$surface('footer');
			}

			echo '</div>';
			if ($behind === '') {
				$surface('sidebar');
			}
			echo '</div>';
			?>
		</div>
	</main>
	<footer class="cmsStatusbar cms">
		<span class="cmsJobs" hidden></span>
        <span class="cmsSaveState" role="status" aria-live="polite" hidden></span>
		<?php if ($behind === '') { $surface('status'); } ?>
		<?= \Systopic\System\Sys\WebApp::stageBadge() ?>
	</footer>
	<?php
	$this->withSelected('lightbox');
	echo str_replace("class='cms message'", "class='cms message cmsActionMessages'", message::flush());
	?>
	<button type="button" class="cmsMobileBackdrop" data-cms-close aria-label="Close window" tabindex="-1"></button>
	<script>
		(function () {
			var root = document.body;
			var mobile = matchMedia('(max-width: 1024px)');
			<?php include __DIR__ . '/mobile.js'; ?>

			var storedDevice = null;
			try { storedDevice = localStorage.getItem(mobile.matches ? 'cmsDeviceMobile' : 'cmsDevice'); } catch (e) {}
			root.setAttribute('data-cms-device', storedDevice || (mobile.matches ? 'fit' : 'desktop'));

			var tabScrollLeft = null;
			var closedSections = [];
			try { closedSections = JSON.parse(localStorage.getItem('cmsSidebarClosed') || '[]'); } catch (e) {}
			if (!Array.isArray(closedSections)) closedSections = [];

			function syncTabs(nav) {
				var list = nav.querySelector('ul');
				if (!list) return;
				var prev = nav.querySelector('.tabScroll.prev');
				var next = nav.querySelector('.tabScroll.next');
				if (!prev || !next) return;
				var maxScroll = list.scrollWidth - list.clientWidth;
				prev.hidden = list.scrollLeft <= 1;
				next.hidden = list.scrollLeft >= maxScroll - 1;
			}

			function initTabs() {
				// a width the site does not define (another project, a changed css) shows desktop
				if (document.querySelector('.cmsPreview')) {
					var wanted = null;
					try { wanted = localStorage.getItem(mobile.matches ? 'cmsDeviceMobile' : 'cmsDevice'); } catch (e) {}
					var devices = document.querySelector('.deviceSwitch');
					var device = wanted && devices && devices.querySelector('[data-cms-device="' + wanted + '"]') ? wanted : (mobile.matches && devices?.querySelector('[data-cms-device="fit"]') ? 'fit' : 'desktop');
					// called for every mutation (the observer below): a write each time restyles the page
					root.getAttribute('data-cms-device') !== device && root.setAttribute('data-cms-device', device);
				}
				document.querySelectorAll('aside.cms nav.sidebarTabs:not([data-ready])').forEach(function (nav) {
					nav.setAttribute('data-ready', '');
					var list = nav.querySelector('ul');
					if (!list) return;
					if (tabScrollLeft !== null) list.scrollLeft = tabScrollLeft;
					var selected = list.querySelector('a.selected');
					if (selected) {
						var left = selected.offsetLeft - list.offsetLeft;
						if (left < list.scrollLeft || left + selected.offsetWidth > list.scrollLeft + list.clientWidth) {
							list.scrollLeft = left - (list.clientWidth - selected.offsetWidth) / 2;
						}
					}
					syncTabs(nav);
					list.addEventListener('scroll', function () {
						tabScrollLeft = list.scrollLeft;
						syncTabs(nav);
					}, {passive: true});
					if (window.ResizeObserver) new ResizeObserver(function () { syncTabs(nav); }).observe(list);
				});
				document.querySelectorAll('aside.cms details.sidebarSection:not([data-ready])').forEach(function (section) {
					section.setAttribute('data-ready', '');
					// a fold of the pages sidebar is a panel: the server drew it open or closed
					if (section.hasAttribute('data-toggle-href')) {
						section.setAttribute('data-drawn-open', section.open ? '1' : '');
						return;
					}
					section.open = closedSections.indexOf(section.getAttribute('data-section')) === -1;
				});
				document.querySelectorAll('ul.tree span.label[contenteditable="plaintext-only"]:not([data-ready])').forEach(function (label) {
					label.setAttribute('data-ready', '');
					label.focus({preventScroll: true});
					var range = document.createRange();
					range.selectNodeContents(label);
					var selection = window.getSelection();
					selection.removeAllRanges();
					selection.addRange(range);
				});
			}

			document.addEventListener('toggle', function (event) {
				var section = event.target;
				if (!section.matches || !section.matches('aside.cms details.sidebarSection[data-ready]')) return;
				var name = section.getAttribute('data-section');
				// the pages sidebar keeps it in the fold's panel state (sidebar/toggleSection)
				var toggleHref = section.getAttribute('data-toggle-href');
				if (toggleHref) {
					// drawn open fires toggle too: only a change is sent
					var open = section.open ? '1' : '';
					if (section.getAttribute('data-drawn-open') === open) return;
					section.setAttribute('data-drawn-open', open);
					var call = new sys.core.server.call({method: 'put', form: {group: section.getAttribute('data-group') || '', section: name, open: section.open ? '1' : ''}});
					call.background = true;
					call.send(toggleHref);
					return;
				}
				var index = closedSections.indexOf(name);
				if (section.open) {
					if (index !== -1) closedSections.splice(index, 1);
				} else if (index === -1) {
					closedSections.push(name);
				}
				try { localStorage.setItem('cmsSidebarClosed', JSON.stringify(closedSections)); } catch (e) {}
			}, true);

            // Keep the value before a short label edit. Rich text editors use their own undo.
            var labelBeforeEdit = new WeakMap();
            document.addEventListener('focusin', function (event) {
                var field = event.target.closest && event.target.closest('[contenteditable="plaintext-only"][data-on_blur="updateLabel"]');
                if (field) labelBeforeEdit.set(field, field.innerHTML);
            }, true);
            document.addEventListener('keydown', function (event) {
                var field = event.target.closest && event.target.closest('[contenteditable="plaintext-only"][data-on_blur="updateLabel"]');
                if (event.key === 'Escape' && field) {
                    event.preventDefault();
                    event.stopImmediatePropagation();
                    if (labelBeforeEdit.has(field)) field.innerHTML = labelBeforeEdit.get(field);
                    if (field.closest('ul.tree')) field.dataset.editFinishing = '';
                    field.cmsEditCancelled = true;
                    field.blur();
                    field.setAttribute('contenteditable', 'false');
                    if (field.closest('ul.tree')) sys.core.server.sendCall({}, 'cancelEditLabel');
                    return;
                }
                if (event.key !== 'Enter' || event.shiftKey || event.isComposing || event.keyCode === 229) return;
				if (!field) return;
				event.preventDefault();
                if (field.closest('ul.tree')) field.dataset.editFinishing = '';
                // Snapshot and dispatch the value before ending edit mode. A native
                // blur caused by ending it is suppressed, so Enter saves exactly once.
                field.cmsPencilCommitting = true;
                sys.processEvent({
                    type: 'blur', target: field, currentTarget: field,
                    settled: true, pencilCommit: true,
                    preventDefault() {}, stopPropagation() {}
                });
                field.blur();
                if (field.classList.contains('pageTitle')) field.setAttribute('contenteditable', 'false');
                queueMicrotask(() => { delete field.cmsPencilCommitting; });
			}, true);

			document.addEventListener('focusout', function (event) {
				var title = event.target.closest && event.target.closest('.pageTitle');
				if (title) {
					clearInlineTitleSelection(title);
					title.setAttribute('contenteditable', 'false');
				}
				var back = event.relatedTarget && event.relatedTarget.closest && event.relatedTarget.closest('[data-page-title-edit]');
				if (back) back.blur();
			}, true);

			document.addEventListener('pointerdown', function (event) {
				var button = event.target.closest('[data-page-title-edit], .tagGroupRename[data-rename-url]');
				if (button?.parentElement.querySelector('h1')?.isContentEditable) event.preventDefault();
			}, true);

			document.addEventListener('click', function (event) {
				var titleEdit = event.target.closest('[data-page-title-edit]');
				if (titleEdit) {
					var title = titleEdit.parentNode.querySelector('.pageTitle');
					if (title?.isContentEditable) { title.blur(); return; }
					if (title) {
						title.setAttribute('contenteditable', 'plaintext-only');
						title.focus();
					}
					// The pencil stays focused after the title is done, and
					// keeps its ring. Leave it only when the title has the caret.
					requestAnimationFrame(function () {
						if (document.activeElement === title) titleEdit.blur();
					});
					return;
				}
				var scrollButton = event.target.closest('[data-tab-scroll]');
				if (scrollButton) {
					var list = scrollButton.parentNode.querySelector('ul');
					if (list) list.scrollBy({left: list.clientWidth * 0.6 * Number(scrollButton.getAttribute('data-tab-scroll')), behavior: 'smooth'});
					return;
				}
				var deviceButton = event.target.closest('[data-cms-device]');
				if (deviceButton && deviceButton !== root) {
					var device = deviceButton.getAttribute('data-cms-device');
					root.setAttribute('data-cms-device', device);
					try { localStorage.setItem(mobile.matches ? 'cmsDeviceMobile' : 'cmsDevice', device); } catch (e) {}
				}
			});

			var host = document.querySelector('main');
			if (host && window.MutationObserver) {
				new MutationObserver(initTabs).observe(host, {childList: true, subtree: true});
			}
			initTabs();
		}());
	</script>
</body>