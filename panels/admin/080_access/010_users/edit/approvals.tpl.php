<?php
use Systopic\System\Auth\LocalApprovals;

$localApproval = LocalApprovals::enabled();
if (!$localApproval) { ?>
    <a class="button" rel="noopener noreferrer" target="_blank" href="<?= $e($approval . '/' . (int)$user->id . '/' . rawurlencode((string)$user->email)) ?>">Manage trust</a>
<?php
} else {
    $approvalRecipient = $user;
    $offer = '';
    include dirname(__DIR__,3).'/user/020_security/approvals.tpl.php';
    unset($approvalRecipient);
}
