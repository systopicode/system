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

    public static function allowsBrowserProof(): bool
    {
        return LocalApprovals::enabled() && LocalApprovals::setup()===null && getenv('FLUXO_APPROVAL_STRICT')===false
            && getenv('FLUXO_APPROVAL_ORIGIN')===false;
    }

    /** The CMS passes a mode validated against the PLAYER report. Never trust a form value. */
    public static function browserOnly(array $order, ?string $currentMode): bool
    {
        return self::allowsBrowserProof() && self::routineOrder($order, $currentMode);
    }

    public static function routineOrder(array $order, ?string $currentMode): bool
    {
        return self::routineParameters($order) && ($order['action']!=='display'
            || ($currentMode!==null && $order['parameters']['mode']===$currentMode));
    }

    /** Recheck the scope independently when redeeming the authenticated tag. */
    public static function routineMaintenance(array $order): bool
    {
        return self::allowsBrowserProof() && self::routineParameters($order);
    }

    private static function routineParameters(array $order): bool
    {
        if (($order['purpose']??null)!=='signage.maintenance') return false;
        $params=$order['parameters']??null;
        $action=$order['action']??null;
        if (in_array($action,['screenshot','scrollOn','scrollOff','pointerOn','pointerOff','startDemo','endDemo','play','reload'],true)) return $params===[];
        return $action==='display' && is_array($params) && !array_diff(array_keys($params), ['mode','rotation'])
            && is_string($params['mode']??null)
            && preg_match('/^(?:auto|[1-9][0-9]{0,4}x[1-9][0-9]{0,4}:[1-9][0-9]{0,9})$/D',$params['mode'])
            && (!array_key_exists('rotation',$params) || in_array($params['rotation'],['0','1','2','3'],true));
    }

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
