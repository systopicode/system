<?php

declare(strict_types=1);
namespace Systopic\System\Auth;

use Systopic\System\Tables\Nodes\Model as Node;

/** The content-permission switch and read check shared by pages and media. */
final class ContentAccess
{
    public static function applies(): bool
    {
        return defined('PAGE_ACL') && \PAGE_ACL && !Session::isSuperuser() && !Session::isRecovery();
    }

    public static function mayRead(?Node $node): bool
    {
        return !self::applies() || ($node !== null && Session::mayRead($node));
    }
}
