<?php
declare(strict_types=1);
namespace Systopic\System\Panels\Root\Admin\Access\Users\Pair;
use Systopic\System\Panels\Root\Admin\Panel as AdminPanel;
use Systopic\System\Queries\UserAdmin\UserAdmin;
use Systopic\System\Tables\Users\Model as User;

/**
 * Signing in a user's device (`?user_id=`), the two ways panels below it,
 * sharing this class (`bequests`): `pair/scan/` takes the code the other
 * device shows, `pair/create/` makes one for it.
 */
class Panel extends AdminPanel {
    public bool $inNavi = false;

    /** The ways share this class. */
    public bool $bequests = true;

    public ?User $user {
        get {
            $user = UserAdmin::of($this->scope)->user((int) \http::get('user_id'));
            return $user?->type !== User::SCREEN ? $user : null;
        }
    }

    /** The pair panel itself - from a way, too. */
    public function pair(): self {
        return $this->parent instanceof self ? $this->parent : $this;
    }

    /** `scan` or `create`: the address's, `create` at pair/ itself. */
    public string $way {
        get => $this->parent instanceof self && $this->name === 'scan' ? 'scan' : 'create';
    }
}
