<?php

declare(strict_types=1);

namespace Systopic\System\Panels\Root\Admin\Access\Screens\Pair;

use Systopic\System\Panels\Root\Admin\Panel as CmsPanel;
use Systopic\System\Queries\UserAdmin\UserAdmin;
use Systopic\System\Tables\Users\Model as User;

/**
 * Pairing one screen (`?user_id=`), apart from editing it: the right
 * `authScreens` is enough here, the lightbox of `edit` takes `cmsAdmin`. The
 * screen is settled by the row that was clicked, so nobody chooses an account.
 * The row has two actions, panels below this one sharing its class
 * (`bequests`): `pair/scan/` takes the device code of a screen,
 * `pair/create/` makes an auth code.
 */
class Panel extends CmsPanel
{
    public bool $inNavi = false;

    /** The ways share this class. */
    public bool $bequests = true;

    /** The pair panel itself - from a way, too. */
    public function pair(): self
    {
        return $this->parent instanceof self ? $this->parent : $this;
    }

    public ?User $screen {
        get {
            $user = UserAdmin::of($this->scope)->user((int) (\http::get('user_id') ?: \http::dataset('user_id') ?: \http::posted('user_id')));
            return $user?->type === User::SCREEN ? $user : null;
        }
    }

    public bool $scanning {
        get {
            return ($this->parent instanceof self && $this->name === 'scan') || $this->action === 'approveDeviceCode';
        }
    }

}
