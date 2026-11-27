/* global window,sys,settings,l,p,t */
function insertHtmlAtCursor(html) {
	var range, node;
	if (window.getSelection && window.getSelection().getRangeAt) {
		range = window.getSelection().rangeCount > 0 ? window.getSelection().getRangeAt(0) : false;
		if (!range) {
			return false;
		}
        var start = range.startContainer.nodeType === 1 ? range.startContainer : range.startContainer.parentNode;
		if ($(start).closest('.editor').length > 0) {
			node = range.createContextualFragment(html);
            var last = node.lastChild;
			range.insertNode(node);
            if (last) {
                range.setStartAfter(last);
                range.collapse(true);
                var selection = window.getSelection();
                selection.removeAllRanges();
                selection.addRange(range);
            }
		} else {
			return 'nodeditor';
		}
	} else if (document.selection && document.selection.createRange) {
		document.selection.createRange().pasteHTML(html);
	} else {
		return false;
	}
	return true;
}

/** The menu commands, named as execCommand named them, done by HTMLeditor.format.js. */
function formatHTMLeditor(event) {
	switch (event.data.element) {
		case 'bold':
			return wysiwyg.toggle('STRONG');
		case 'italic':
			return wysiwyg.toggle('EM');
		case 'underline':
			return wysiwyg.toggle('U');
		case 'strikethrough':
			return wysiwyg.toggle('S');
		case 'formatBlock':
			return wysiwyg.setBlock(event.data.tag.toUpperCase());
		case 'insertUnorderedList':
			return wysiwyg.toggleList('UL');
		case 'insertorderedlist':
			return wysiwyg.toggleList('OL');
		case 'removeformat':
			return wysiwyg.clearFormat();
	}
}


function insertTable() {
	wysiwyg.insertTable();
}

function tableHTMLeditor(event) {
	wysiwyg.table(event.data.action, event.data.cell);
}

function undoHTMLeditor(event) {
	wysiwyg.step(wysiwygOf(event.data.target), -1);
}

function redoHTMLeditor(event) {
	wysiwyg.step(wysiwygOf(event.data.target), 1);
}

/** The class field takes the place of the buttons in the bar. */
function editBlockClass(event) {
	var block = wysiwyg.blockFor(event.data.target);
	var menu = document.querySelector('.HTMLeditorMenu');
	if (!block || !menu) {
		return;
	}
	var used = [];
	var same = /^(IMG|VIDEO|IFRAME|TABLE)$/.test(block.nodeName) ? block.nodeName : 'p,h1,h2,h3,h4,h5,h6,ul,ol';
	document.querySelectorAll('.editor[contenteditable=true] :is(' + same + ')[class]').forEach(function (el) {
		el.classList.forEach(function (name) {
			name !== 'cmsMediaOn' && used.indexOf(name) < 0 && used.push(name);
		});
	});
	var form = document.createElement('form');
	form.className = 'HTMLeditorClass';
	form.innerHTML = '<input name="className" list="HTMLeditorClasses" placeholder="CSS classes (space-separated)" autocapitalize="off" autocomplete="off" spellcheck="false">'
		+ '<datalist id="HTMLeditorClasses"></datalist>'
		+ '<button type="submit" title="Apply"><i class="cmsIcon cmsIcon-check"></i></button>';
	used.sort().forEach(function (name) {
		form.querySelector('datalist').appendChild(new Option(name));
	});
	var input = form.querySelector('input');
	input.value = [...block.classList].filter(name => name !== 'cmsMediaOn').join(' ');
	form.addEventListener('submit', function (e) {
		e.preventDefault();
		wysiwyg.setBlockClass(block, input.value);
		closeAllMenus();
	});
	input.addEventListener('keydown', function (e) {
		if (e.key === 'Escape') closeAllMenus();
	});
    // Flush the deferred field blur only when its class tools really close.
    var menuState = contextMenus.find(item => item.domObj?.[0] === menu);
    if (menuState) menuState.onClose = function () {
        block.closest('.editor')?.dispatchEvent(new FocusEvent('blur'));
    };
	menu.querySelector('ul').replaceWith(form);
	placeEditorMenu(menu);
	input.focus();
	return false;
}

/** "media:293?format=collection" from data-ref-src, set beside the url by Cms\Refs. */
function editorMediaRef(element) {
	var ref = (element && (element.getAttribute('data-ref-src') || element.getAttribute('data-ref-href'))) || '';
	var match = ref.match(/^media::?(\d+)(?:[?#]|$)/);
	return match ? {node_id: match[1], format: new URLSearchParams(ref.split('?')[1] || '').get('format') || 'original', params: new URLSearchParams(ref.split('?')[1] || '')} : null;
}

/**
 * The media node of a picture that is fixed in the page, not stored in a
 * text field. The address carries the media id (var/original/000/42/…), the
 * library row next to the tree has the node the file editor wants.
 */
function fixedMediaNodeId(el) {
	if (!el) {
		return '';
	}
	var urls = [el.currentSrc, el.getAttribute('src'), el.getAttribute('data-src'), el.getAttribute('poster')];
	for (var i = 0; i < urls.length; i++) {
		var parts = mediaFormatFromUrl(urls[i] || '');
		if (!parts) {
			continue;
		}
		var id = parseInt(parts.folders.replace(/\//g, ''), 10);
		if (!id) {
			continue;
		}
		var row = document.querySelector('li[data-media_id="' + id + '"]');
		if (row && row.dataset.node_id) {
			return row.dataset.node_id;
		}
	}
	return '';
}

/** The editor of the image or video, in the format it shows now. */
/** Reuse the crop controller, keeping the page and neighbouring images visible. */
function cropImageOnPage(event) {
    const el=event.data.target, rect=el.getBoundingClientRect();
    const src=el.currentSrc || el.src;
    if(!url2mediaParams(src))return;
    return runImageEditor({inline:true,src,domObj:$(el),display_width:rect.width,display_height:rect.height,
        offset_left:rect.left+scrollX,offset_top:rect.top+scrollY});
}

function formatImage(event) {
	var el = event.data.target;
	var media = editorMediaRef(el);
	var id = media ? media.node_id : el.dataset.node_id;
	if (!id) {
		id = fixedMediaNodeId(el);
	}
	if (!id) {
		return;
	}
	// Resolve the editor from the actual medium and displayed crop, after the field's save.
	(el.closest('.editor[contenteditable="true"]') || document.activeElement?.closest('.editor[contenteditable="true"]'))?.blur();
	queueMicrotask(() => sys.core.server.onIdle(() => {
		var call = new sys.core.server.call({method: 'put', ref: 'media:' + id + '?format=' + encodeURIComponent(mediaFormatOf(el))});
		call.send(settings.siteRoot + 'admin/pages/resolveEditorLink').done(data => {
			if (data.editorUrl) sys.core.server.sendCall({method: 'get'}, data.editorUrl);
		});
	}));
}

function HTMLeditorHTMLMode(event) {
	var data = {};
	var $targetDomObj = $(event.data.target);
	var dataSourceSelector = 'div[data-field][contenteditable=true]';
	if (!$targetDomObj.is(dataSourceSelector)) { // find data source
		$targetDomObj = $targetDomObj.parents(dataSourceSelector);
		if ($targetDomObj.length === 0) {
			return;
		}
	}
	data = $targetDomObj.data();
	href = settings.siteRoot + "admin/pages/editor/htmlmode/?id=" + data.node_id + "&field=" + data.field;

	sys.core.server.sendCall({
		method: 'post',
		post: data,
	}, href);
}


/** var/original/… or var/formats/<format>/… of an image or video of the media library. */
function mediaFormatParts(el) {
	var urls = [el.currentSrc, el.getAttribute('src'), el.getAttribute('data-src'), el.getAttribute('poster')];
	for (var i = 0; i < urls.length; i++) {
		var parts = mediaFormatFromUrl(urls[i] || '');
		if (parts) return parts;
	}
	return null;
}

function mediaFormatFromUrl(src) {
	var m = String(src).split('?')[0].match(/^(.*\/var\/)(original|formats\/([^\/]+))\/(\d{3}\/\d{2}\/)([^\/]+)$/);
	if (m) return {base: m[1], format: m[3] || 'original', folders: m[4], file: m[5]};
	m = String(src).split('?')[0].match(/^(.*\/var\/)formats\/(\d{3}\/\d{2}\/)(.+)--([\w.-]+)\.(\w+)$/);
	return m && {base: m[1], format: m[4], folders: m[2], file: m[3], variant: true};
}

/** A WYSIWYG occurrence follows the preview, template pictures keep their CSS. */
function mediaPreviewDevice(el) {
	if (el?.nodeName !== 'IMG' || !el.closest('.editor[contenteditable="true"]')) return null;
	var widths = window.editorImageWidths;
	if (!widths?.desktop) return null;
	var selected = document.body.dataset.cmsDevice;
	if (['desktop', 'tablet', 'mobile'].includes(selected) && widths[selected]) return selected;
	var article = el.closest('article.cmsContent');
	var fromCss = article && getComputedStyle(article).getPropertyValue('--cms-image-device').trim();
	if (['desktop', 'tablet', 'mobile'].includes(fromCss)) return fromCss;
	var width = article?.clientWidth || el.closest('.editor').clientWidth;
	return widths.mobile && width <= widths.mobile ? 'mobile' : widths.tablet && width <= widths.tablet ? 'tablet' : 'desktop';
}

/** Preview changes never mark the field dirty; normalize() restores stored dimensions. */
function applyMediaImageView(el) {
	var device = mediaPreviewDevice(el), data;
	try { data = JSON.parse(el.getAttribute('data-ref-image-views') || 'null'); } catch (_) { return; }
	var view = data?.views[device];
	if (!view) return;
	el.removeAttribute('srcset');
	if (el.getAttribute('src') !== view.src) el.setAttribute('src', view.src);
	for (var name of ['width', 'height']) if (view[name] > 0 && el.getAttribute(name) !== String(view[name])) el.setAttribute(name, view[name]);
}

function initMediaImageViews() {
	var pending, observed = new WeakSet();
	var refresh = function () {
		cancelAnimationFrame(pending);
		pending = requestAnimationFrame(function () {
			document.querySelectorAll('article.cmsContent').forEach(function (article) {
				if (!observed.has(article)) { observed.add(article); sizes.observe(article); }
			});
			document.querySelectorAll('.editor[contenteditable="true"] img[data-ref-image-views]').forEach(applyMediaImageView);
		});
	};
	var sizes = new ResizeObserver(refresh);
	new MutationObserver(refresh).observe(document.body, {attributes:true, attributeFilter:['data-cms-device'], childList:true, subtree:true});
	window.addEventListener('resize', refresh);
	refresh();
}

/** The name the format menu shows, for the hover chip. */
function mediaFormatLabel(el) {
	var key = mediaFormatOf(el);
	var kind = el.nodeName === 'VIDEO' ? 'video' : 'image';
	var table = (window.editorFormats && editorFormats[kind]) || {};
	if (table[key]) return table[key];
	if (key === 'original') return kind === 'image' ? 'Master' : 'Original';
	if (/^(?:master|[\d.]+mp)$/.test(key)) return 'Master';
	return key.replace(/^[\d.]+mp(?=\d+by)/, '').replace(/(\d+)by(\d+)/, '$1:$2').replace(/^shareImage$/, 'Share image');
}

function mediaFormatOf(el) {
	var media = editorMediaRef(el);
	var parts = mediaFormatParts(el);
	var format = media && media.format !== 'original' ? media.format : parts ? parts.format : el.dataset.format || 'original';
	var device = mediaPreviewDevice(el);
	if (device && media) format = media.params.get(device) || media.params.get('format') || 'master';
	if (el.nodeName === 'IMG') {
		if (/^(?:original|master|[\d.]+mp)$/.test(format)) return 'master';
		return format.replace(/^[\d.]+mp(?=\d+by)/, '').replace(':', 'by');
	}
	return format;
}

/** A missing image format is made by media.php, a missing video format by the project (the original plays meanwhile). */
function changeMediaFormat(event) {
	var el = event.data.target;
	var format = event.data.format;
	var parts = mediaFormatParts(el);
	if (!parts || mediaFormatOf(el) === format) {
		return;
	}
	if (parts.variant || (el.nodeName === 'IMG' && editorMediaRef(el))) {
		var id = editorMediaRef(el)?.node_id || el.dataset.node_id || fixedMediaNodeId(el);
		if (!id) return;
		var device = mediaPreviewDevice(el);
		var previousRef = el.getAttribute('data-ref-src');
		var params = device ? new URLSearchParams(editorMediaRef(el)?.params || '') : new URLSearchParams();
		if (device) { if (!params.has('format')) params.set('format', 'master'); params.set(device, format); }
		else params.set('format', format);
		var ref = 'media:' + id + '?' + params.toString();
		if (device) el.setAttribute('data-ref-src', ref);
		var restore = function () {
			if (device && el.getAttribute('data-ref-src') === ref) {
				previousRef === null ? el.removeAttribute('data-ref-src') : el.setAttribute('data-ref-src', previousRef);
			}
		};
		var call = new sys.core.server.call({method: 'put', ref: ref, device: device || ''});
		return call.send(settings.siteRoot + 'admin/pages/resolveEditorLink').done(data => {
			if (device && el.getAttribute('data-ref-src') !== ref) return;
			if (!data.url) { restore(); return; }
			el.removeAttribute('srcset');
			el.setAttribute('src', data.url);
			el.dataset.format = format;
			el.setAttribute('data-ref-src', ref);
			if (data.imageViews) {
				if (!el.hasAttribute('data-ref-image-size')) el.setAttribute('data-ref-image-size', JSON.stringify({width:el.getAttribute('width'),height:el.getAttribute('height')}));
				el.setAttribute('data-ref-image-views', JSON.stringify(data.imageViews));
				applyMediaImageView(el);
			}
			if (window.cmsMediaFormatShow) window.cmsMediaFormatShow(el);
			wysiwyg.changed(el.closest('[contenteditable="true"]'));
		}).fail(restore);
	}
	var video = el.nodeName === 'VIDEO';
	if (parts.format === 'original') {
		el.dataset.original = parts.file;
	}
	var original = el.dataset.original || (video ? parts.file : parts.file.replace(/(\.\w+)\.webp$/i, '$1'));
	var src = parts.base + 'original/' + parts.folders + original;
	if (format !== 'original') {
		src = parts.base + 'formats/' + format + '/' + parts.folders + (video ? original.replace(/\.\w+$/, '.mp4') : original.replace(/\.webp$/i, '') + '.webp');
	}
	el.setAttribute('src', src);
	el.dataset.format = format;
	if (window.cmsMediaFormatShow) window.cmsMediaFormatShow(el);
	var media = editorMediaRef(el);
	if (media) {
		// the url only shows it; what is saved is the reference
		el.setAttribute('data-ref-src', 'media:' + media.node_id + (format === 'original' ? '' : '?format=' + format));
	}
	wysiwyg.changed(el.closest('[contenteditable="true"]'));
}

/** Opens the link dialog for the link, image or text under the target. */
function createHTMLeditorLink(event) {
	var state = wysiwyg.linkFor(event.data.target);
	if (!state) {
		return;
	}
	var imageRef = state.image && editorMediaRef(state.image);
	var post = state.image ? {image_node_id: imageRef ? imageRef.node_id : state.image.dataset.node_id} : {text: state.text};
    post.return_url = location.pathname + location.search;
	var anchor = state.anchor;
	if (anchor) {
		post.href = anchor.getAttribute('data-ref-href') || anchor.getAttribute('href') || '';
		post.classNames = anchor.getAttribute('class') || '';
		post.download = anchor.hasAttribute('download') ? 1 : '';
		post.target = anchor.getAttribute('target') || '';
	}
	// Leaving the field may have started its blur-save. Its response must
    // finish before the ephemeral dialog opens, or it replaces the dialog.
	document.activeElement?.closest('.editor[contenteditable="true"]')?.blur();
    // Blur handlers settle in a microtask to distinguish real blur from a
    // removed DOM node. Wait for that handler to enqueue its save as well.
	queueMicrotask(() => sys.core.server.onIdle(() => sys.core.server.sendCall({
		method: 'post',
        history: false,
		post: post
	}, settings.siteRoot + 'admin/pages/editor/editLink/')));
}

/** "Save" in the link dialog: closing renders the page anew, so the field is saved first. */
function applyHTMLeditorLink(button) {
	var box = button.closest('.cmslightbox');
	var field = function (name) {
		return box.querySelector('[name=' + name + ']');
	};
	var close = function () {
		box.querySelector('header a').click();
	};
    var href = linkHref(field('linkType').value, field('linkUrl').value);
	var editor = wysiwyg.applyLink({
		text: field('linkTitle') ? field('linkTitle').value.replace(/\s+/g, ' ').trim() : '',
		href: href,
		className: field('linkClass').value,
		newTab: field('target').value === '_blank',
		download: field('download').checked
	});
	if (!editor) {
		return close();
	}
	// touch: a caret left in the field keeps the keyboard up after the dialog, and the bar away
	if (editorPointer === 'touch') {
		getSelection().removeAllRanges();
		editor.blur();
	}
	button.classList.add('loading');
	var save = new sys.core.event({type: editor.hasAttribute('data-on_blur') ? 'blur' : 'input', target: editor, currentTarget: editor});
	save.collectElementData();
	save.dispatch().done(() => {
        button.classList.remove('loading');
        if (!save.requestFailed && !document.getElementById('pageEditConflict')) close();
    });
}

function linkHref(type, address) {
	address = address.replace(/[\r\n]+/g, '').trim();
	if (type === 'url') {
		address = address.replace(/ /g, '%20');
	}
	if (address === '' || /^[a-z][\w+.-]*:/i.test(address)) {
		return address;
	}
	if (type === 'url') {
		if (/^[^@\/]+@[^@\/]+\.\w+$/.test(address)) {
			return 'mailto:' + address;
		}
		return /^[\/#?.]/.test(address) ? address : 'https://' + address;
	}
	return type + ':' + (type === 'mailto' ? address : address.replace(/[^\d+*#]/g, ''));
}

function linkTypeChanged(select) {
	select.nextElementSibling.placeholder = select.selectedOptions[0].dataset.hint;
	linkDefaults(select.closest('main'), 'address', false);
	select.nextElementSibling.focus();
}

/** Defaults belong to a newly selected target; users can then override either control. */
function linkDefaults(main, kind, inline) {
    var target = main.querySelector('[name=target]');
    var download = main.querySelector('[name=download]');
    var nativeAddress = kind === 'address' && main.querySelector('[name=linkType]').value !== 'url';
    if (main.closest('.cmslightbox').dataset.existingLink !== 'true' && target.dataset.userOverride !== 'true') target.value = (kind === 'address' && !nativeAddress) || (kind === 'file' && inline) ? '_blank' : '';
    if (main.closest('.cmslightbox').dataset.existingLink !== 'true' && download.dataset.userOverride !== 'true') download.checked = kind === 'file' && !inline;
}

/** A tab of the link dialog: an address, a page or a file. */
function linkTab(tab) {
	var target = tab.closest('.linkTarget');
    var changed = tab.getAttribute('aria-selected') !== 'true';
	target.querySelectorAll('[role=tab]').forEach(function (other) {
		other.setAttribute('aria-selected', other === tab ? 'true' : 'false');
	});
	target.querySelectorAll('.linkPane').forEach(function (pane) {
		pane.hidden = pane.dataset.pane !== tab.dataset.tab;
	});
    if (changed) {
        var selected = target.querySelector('.linkPane:not([hidden]) button.selected[data-file-inline]');
        linkDefaults(tab.closest('main'), tab.dataset.tab, selected?.dataset.fileInline === '1');
    }
	var field = target.querySelector('.linkPane:not([hidden]) :is(textarea, input)');
	field && field.focus();
}

/** A page or a file picked in the link dialog becomes the address; an empty text takes its name. */
function linkPicked(button) {
	var main = button.closest('main');
	main.querySelectorAll('.linkPane button.selected').forEach(function (other) {
		other.classList.remove('selected');
	});
	button.classList.add('selected');
	main.querySelector('[name=linkType]').value = 'url';
	main.querySelector('[name=linkUrl]').value = button.dataset.href;
    linkDefaults(main, /^page:/.test(button.dataset.href || '') ? 'page' : 'file', button.dataset.fileInline === '1');
	var text = main.querySelector('[name=linkTitle]');
	if (text && text.value.trim() === '') {
		text.value = button.dataset.label;
	}
}

function linkFormatChosen(select) {
	var main = select.closest('main');
	main.querySelector('[name=linkType]').value = 'url';
	main.querySelector('[name=linkUrl]').value = select.value;
    linkDefaults(main, select.value ? 'file' : 'address', true);
}

function removeAnchor(event) {
	wysiwyg.unlink(event.data.target);
}

/** Follow references using their stored identity; never navigate to a media: scheme. */
function openAnchor(event) {
    var node = event.data.target;
    var anchor = (node.nodeType === 1 ? node : node.parentElement).closest('a');
    if (!anchor) return;
    var ref = (anchor.getAttribute('data-ref-href') || anchor.getAttribute('href') || '').trim().replace(/^(media|page)::(?=\d)/, '$1:');
    if (!ref) return;
    if (/^(mailto|tel|sms):/i.test(ref)) {
        if (anchor.getAttribute('target') === '_blank') window.open(ref, '_blank', 'noopener');
        else window.location.assign(ref);
        return;
    }
    var pageRef = ref.match(/^page:(\d+)(?:\?([^#]*))?(?:#.*)?$/);
    if (pageRef) {
        var params = new URLSearchParams(pageRef[2] || '');
        var url = settings.siteRoot + 'admin/pages/?id=' + pageRef[1];
        if (params.get('lang')) url += '&lang=' + encodeURIComponent(params.get('lang'));
        if (anchor.hasAttribute('download')) {
            var pageDownload = document.createElement('a');
            pageDownload.href = url;
            pageDownload.download = '';
            document.body.appendChild(pageDownload);
            pageDownload.click();
            pageDownload.remove();
        } else if (anchor.getAttribute('target') === '_blank') window.open(url, '_blank', 'noopener');
        else sys.core.server.sendGet(url);
        return;
    }
    var follow = function (data, previewWindow) {
        if (!data || data.error || !data.url) { if (previewWindow) previewWindow.close(); return; }
        var download = anchor.hasAttribute('download') || (!anchor.hasAttribute('target') && data.inline === false);
        if (download) {
            if (previewWindow) previewWindow.close();
            var link = document.createElement('a');
            link.href = data.url;
            link.download = data.filename || '';
            document.body.appendChild(link);
            link.click();
            link.remove();
        } else if (anchor.getAttribute('target') === '_self') {
            window.location.assign(data.url);
        } else if (previewWindow) {
            previewWindow.location.href = data.url;
        } else {
            window.open(data.url, '_blank', 'noopener');
        }
    };
    if (/^media:\d+(?:[?#]|$)/.test(ref)) {
        var knownDownload = anchor.hasAttribute('download') || (!anchor.hasAttribute('target') && /^(application\/(?!pdf)|text\/)/.test(anchor.getAttribute('data-ref-mimetype') || ''));
        var previewWindow = !knownDownload && anchor.getAttribute('target') !== '_self' ? window.open('about:blank', '_blank') : null;
        if (previewWindow) previewWindow.opener = null;
        var call = new sys.core.server.call({method: 'put', ref: ref});
        call.send(settings.siteRoot + 'admin/pages/resolveEditorLink').done(data => follow(data, previewWindow)).fail(() => { if (previewWindow) previewWindow.close(); });
        return;
    }
    if (!/^(?:https?:|mailto:|tel:|sms:|\/|#|\?|[^:]+$)/i.test(ref)) return;
    follow({url: anchor.href, inline: !/\.(docx?|xlsx?|pptx?|zip|csv|txt|vcf|skp)(?:[?#]|$)/i.test(ref)});
}

function setAttribute(e) {
	var $parent = $(e.data.target).closest('[contenteditable="true"]');
	var attribute = e.data.attr;
	var val = e.data.val;
	$(e.data.target).attr(attribute, val);
	wysiwyg.changed($parent[0]);
}

function removeAttribute(e) {
	var $parent = $(e.data.target).closest('[contenteditable="true"]');
	var attribute = e.data.attr;
	$(e.data.target).removeAttr(attribute);
	wysiwyg.changed($parent[0]);
}

function removeImageFromHTMLeditor(event) {
	var node = event.data && event.data.target;
	var media = node && node.closest ? (node.closest('img, video, iframe') || (node.matches && node.matches('img, video, iframe') ? node : null)) : null;
	var editor = media && media.closest('[contenteditable="true"]');
	if (!media || !editor) {
		return false;
	}
	var anchor = media.parentElement && media.parentElement.matches('a') ? media.parentElement : null;
	var range = document.createRange();
	range.selectNode(media);
	range.deleteContents();
	if (anchor && editor.contains(anchor) && !anchor.querySelector('img, video, iframe') && !/\S/.test(anchor.textContent || '')) {
		anchor.remove();
	}
	getSelection().removeAllRanges();
	wysiwyg.changed(editor);
}
