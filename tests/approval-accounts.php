<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
require __DIR__.'/approval-accounts-fixture.php';

use Systopic\System\Auth\ApprovalAccounts;
use Systopic\System\Auth\LocalApprovals;

$root=sys_get_temp_dir().'/fluxo-directory-'.bin2hex(random_bytes(6));
$dir=$root.'/.authority.approvals';
mkdir($dir,0700,true);
file_put_contents($dir.'/url','https://approval.test/project/fluxo-approvals/');
file_put_contents($dir.'/sign.key',random_bytes(SODIUM_CRYPTO_SIGN_SECRETKEYBYTES));
try {
    LocalApprovals::boot($root);
    putenv('FLUXO_APPROVAL_GROUPS');
    $admin=approvalDirectory();
    $users=ApprovalAccounts::candidates($admin,5,false);
    check('only eligible active people with valid emails',array_column($users,'id')===[7,8]);
    check('editor limits the selection to one person',array_column(ApprovalAccounts::candidates($admin,5,false,8),'id')===[8]);
    $ref=json_encode(['actor'=>7,'email'=>$users[0]['email']]);
    LocalApprovals::verifyRecipient(5,$ref,$users[0]['offer']);
    rejects('changed recipient',fn()=>LocalApprovals::verifyRecipient(5,str_replace('7','8',$ref),$users[0]['offer']));
    rejects('changed email',fn()=>LocalApprovals::verifyRecipient(5,str_replace('editor','other',$ref),$users[0]['offer']));
    rejects('changed inviter',fn()=>LocalApprovals::verifyRecipient(9,$ref,$users[0]['offer']));
    rejects('no directory selection',fn()=>LocalApprovals::verifyRecipient(5,$ref,''));
    putenv('FLUXO_APPROVAL_GROUPS=4');
    check('write group can include an editor',array_column(ApprovalAccounts::candidates($admin,5,false),'id')===[11]);
    $roles = $admin->roles;
    $roles[2]->key = $roles[3]->key;
    check('equal role keys do not share grants',array_column(ApprovalAccounts::candidates($admin,5,false),'id')===[11]);
    $roles[3]->key = null;
    check('custom roles without a key retain their own grants',array_column(ApprovalAccounts::candidates($admin,5,false),'id')===[11]);
    $roles[3]->key = 'authenticated';
    check('built-in grants apply to signed-in people',array_column(ApprovalAccounts::candidates($admin,5,false),'id')===[7,8,11]);
    putenv('FLUXO_APPROVAL_GROUPS=bad');
    check('invalid group list fails closed',!ApprovalAccounts::candidates($admin,5,false));
} finally {
    unlink($dir.'/sign.key');unlink($dir.'/url');rmdir($dir);rmdir($root);
}
