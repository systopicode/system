<?php
declare(strict_types=1);

namespace Systopic\System\Auth;

/** Additional confirmation only. Existing panel, group and object permissions always apply. */
final class ApprovalPolicy
{
    private const EDITORIAL = [
        'pages.live', 'pages.schedule', 'pages.publish', 'pages.unpublish',
        'pages.publishAll', 'pages.unPublishAll', 'pages.deletePage', 'media.change',
    ];

    public static function needsConfirmation(string $action): bool
    {
        if (!Approval::required()) return false;
        // An external approval service or a stricter installation retains the original policy.
        return getenv('FLUXO_APPROVAL_STRICT') !== false
            || getenv('FLUXO_APPROVAL_ORIGIN') !== false
            || !in_array($action, self::EDITORIAL, true);
    }

    /** Package extensions can declare mandatory actions on the panel, before dispatch. */
    public static function panel(\Systopic\System\Panels\PanelNode $panel, string $action): bool
    {
        if (!defined($panel::class.'::APPROVALS')) return true;
        $rules = $panel::APPROVALS;
        if (!array_key_exists($action, $rules)) return true;
        $permission = $rules[$action];
        if (!is_string($permission) || !self::needsConfirmation($permission)) {
            \message::error('This action requires a configured approval policy.');
            return false;
        }
        if ($_FILES || !empty(\http::$binary)) {
            \message::error('This upload requires a separate content review.');
            return false;
        }
        return Approval::change($permission, ['panel'=>$panel->getPath(),'operation'=>$action],
            [$_SERVER['REQUEST_METHOD'] ?? '', $_GET, $_POST, \http::$put]);
    }
}
