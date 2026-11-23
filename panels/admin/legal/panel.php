<?php
declare(strict_types=1);

namespace Systopic\System\Panels\Root\Admin\Legal;

use Systopic\System\Panels\PanelNode;

/**
 * admin/legal/<page>/ - the texts of the login footer as a lightbox over the
 * dashboard: signed in, auth/ sends back to admin/. The pages are panels
 * below this one, sharing its class (`bequests`): releases, license,
 * imprint, privacy.
 */
class Panel extends PanelNode {

	public bool $inNavi = false;

	/** The pages share this class. */
	public bool $bequests = true;

	/** The pages: name => title. Their texts are the auth panel's templates. */
	public const PAGES = ['releases' => 'Release notes', 'license' => 'License', 'imprint' => 'Imprint', 'privacy' => 'Privacy'];

	/** The legal panel itself - from a page, too. */
	public function legal(): self {
		return $this->parent instanceof self ? $this->parent : $this;
	}

	/** The page on screen: the address's (`?page=` of older links at legal/ itself). */
	public string $page {
		get => $this->parent instanceof self ? $this->name : (string) \http::get('page');
	}

	/** The auth templates read it (releases.tpl.php). */
	public array $releases {
		get => \Systopic\System\Sys\Release::notes();
	}
}
