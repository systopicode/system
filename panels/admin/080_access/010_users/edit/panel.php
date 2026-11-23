<?php
declare(strict_types=1);

namespace Systopic\System\Panels\Root\Admin\Access\Users\Edit;

use Systopic\Db\Scope;
use Systopic\System\Panels\Root\Admin\Panel as CmsPanel;
use Systopic\System\Queries\UserAdmin\UserAdmin;
use Systopic\System\Tables\Roles\Model as Role;
use Systopic\System\Tables\Users\Model as User;

/**
 * The lightbox editing one user (`?user_id=`) or one role (`?role_id=`).
 *
 * The inputs carry no id of their own; the id comes from the query string
 * the lightbox was opened with, or from `data-role_id` on the role inputs.
 *
 * A user's tabs are panels below it, sharing this class (`bequests`):
 *
 *   edit/general/?user_id=…  roles/  access/  signins/  email/  maintenance/
 *
 * Whichever the address selects draws the lightbox (each tab's
 * lightbox.tpl.php and user.tpl.php include these here), and its requests
 * go to its own address (its actions.php is this one). `edit/?user_id=…`
 * opens the tab that was open last.
 */
class Panel extends CmsPanel {

	public bool $inNavi = false;

	/** The tabs share this class. */
	public bool $bequests = true;

	/** The tabs: name => label. `email` for a superuser, and not for a screen. */
	public const TABS = ['general' => 'General', 'roles' => 'Roles', 'access' => 'Access', 'signins' => 'Sign-ins', 'email' => 'E-Mail Log', 'maintenance' => 'Maintenance'];

	/** The edit panel itself - from a tab, too. */
	public function editor(): self {
		$panel = $this;
		while ($panel->parent instanceof self) {
			$panel = $panel->parent;
		}
		return $panel;
	}

	/** True on a tab. */
	public bool $isTab {
		get => $this->parent instanceof self;
	}

	/** The tab on screen: the address's, else the one open last. */
	public string $tab {
		get => $this->isTab ? $this->name : (string) ($this->editor()->state->userTab ?? 'general');
	}

	public function onLoad() {
		parent::onLoad();
		if ($this->isTab) {
			if ($this->inPath()) {
				$this->editor()->state->userTab = $this->name;
			}
			return;
		}
		// A user opened without a tab: the one open last, the user in the query.
		$userId = (int) \http::get('user_id');
		if ($userId > 0 && $this->inPath() && $this->childSelected === null && empty($this->action) && \http::$method === 'GET') {
			$tab = (string) ($this->state->userTab ?? 'general');
			if (!isset(self::TABS[$tab]) || ($tab === 'email' && !\Systopic\System\Auth\Session::isSuperuser())) {
				$tab = 'general';
			}
			\http::redirect($this->child($tab)->href . '?user_id=' . $userId);
		}
	}

	public UserAdmin $admin {
		get => UserAdmin::of($this->scope);
	}

	public ?User $user {
		get => $this->admin->user((int) (\http::get('user_id') ?: \http::dataset('user_id')));
	}

	public ?Role $role {
		get => $this->admin->role((int) (\http::get('role_id') ?: \http::dataset('role_id')));
	}

	/** Who created the user being edited — may since have been deleted. */
	public ?User $createdBy {
		get => $this->admin->user($this->user?->createdBy);
	}

	/** @return list<\Systopic\System\Tables\Devices\Model> the user's devices, not revoked */
	public array $devices {
		get => $this->user !== NULL ? \Systopic\System\Queries\Devices\Devices::ofUser($this->scope, (int) $this->user->id, (bool) $this->user->isBlocked) : [];
	}

	function getDefaultState() {
		if ($this->isTab) {
			return (object) [];
		}
		return (object) [
			'userTab' => 'general',
			'signInLimit' => 10,
			'signInsAll' => false,
            'emailsAll' => false,
			'devicesAll' => false,
		];
	}
}
