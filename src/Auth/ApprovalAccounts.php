<?php
declare(strict_types=1);

namespace Systopic\System\Auth;

use Systopic\System\Queries\UserAdmin\UserAdmin;
use Systopic\System\Tables\Users\Model as User;

/** Reuse the Access directory and the same group policy as the recipient's profile. */
final class ApprovalAccounts
{
    public static function candidates(UserAdmin $admin, int $actor, bool $superuser, ?int $only = null): array
    {
        $groups = Approval::groups();
        if ($groups === null) return [];
        $builtin = [];
        foreach ($admin->roles as $role) {
            if (in_array($role->key, ['everyone', 'authenticated'], true)) $builtin[] = (int)$role->id;
        }
        $writers = [];
        foreach ($groups as $id) {
            if (!isset($admin->groups[$id])) continue;
            foreach ($admin->rolesWith($admin->groups[$id], 'write') as $role) {
                $writers[(int)$role->id] = $id;
            }
        }
        $out = [];
        foreach ($admin->users as $user) {
            $id = (int)$user->id;
            if ($id <= 1 || $id === $actor || ($only !== null && $id !== $only)
                || !in_array($user->type,[null,'',User::PERSON],true) || !$user->isActive || $user->isBlocked
                || ($user->isSuperuser && !$superuser) || !filter_var($user->email,FILTER_VALIDATE_EMAIL)) continue;

            $roles = $user->isSuperuser ? $admin->roles : $admin->rolesOf($user);
            // Group grants reference role IDs. Custom roles can have missing or identical keys.
            $held = array_merge($builtin, array_column($roles, 'id'));
            $write = array_intersect_key($writers, array_flip($held));
            $isAdmin = $user->isSuperuser || in_array('cmsAdmin', array_column($roles, 'key'), true);
            if (!Approval::eligible($write, $groups, $isAdmin)) continue;
            $out[] = ['id'=>$id, 'name'=>trim((string)$user->fullname) ?: ($user->name ?: $user->email),
                'email'=>$user->email, 'offer'=>LocalApprovals::recipientOffer($actor,$id,$user->email)];
        }
        usort($out, static fn($a,$b)=>strnatcasecmp($a['name'],$b['name']));
        return $out;
    }
}
