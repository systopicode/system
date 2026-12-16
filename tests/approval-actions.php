<?php
declare(strict_types=1);
namespace Systopic\System\Auth {
    class Session {
        public static array $groups=[7];
        public static function current(): object {
            return (object)['id'=>5,'isActive'=>true,'recovery'=>false,'writeGroupIds'=>self::$groups];
        }
        public static function id(): int { return 5; }
        public static function hasRole(string $role): bool { return false; }
    }
    function curl_init(string $url): object { return new \stdClass; }
    function curl_setopt_array(object $client, array $options): void {
        $client->data = json_decode($options[CURLOPT_POSTFIELDS],true);
    }
    function curl_getinfo(object $client,int $which): int { return 200; }
    function curl_exec(object $client): string {
        global $submitted,$proofs;
        if (isset($client->data['submit'])) {
            $body=base64_decode($client->data['submit']);
            $submitted[hash('sha256',$body)]=$body;
            return json_encode(['id'=>hash('sha256',$body)]);
        }
        if (isset($GLOBALS['declined'][$client->data['read']])) return json_encode(['declined'=>true,'signature'=>null]);
        return json_encode(['signature'=>$proofs[$client->data['read']] ?? null]);
    }
}
namespace {
    use Systopic\System\Auth\Approval;
    use Systopic\System\Auth\Session;
    class message { public static function info($text){} public static function error($text){} }
    require __DIR__.'/bootstrap.php';
    session_start();
    $submitted=$proofs=[];
    $pair=sodium_crypto_sign_keypair();
    putenv('FLUXO_APPROVAL_PUBLIC_KEY='.bin2hex(sodium_crypto_sign_publickey($pair)));
    putenv('FLUXO_APPROVAL_ORIGIN=https://approval.test');
    putenv('FLUXO_APPROVAL_TOKEN='.str_repeat('a',64));
    putenv('FLUXO_APPROVAL_GROUPS=7');
    check('profile link',Approval::link()==='https://approval.test/#5');
    check('pending request',!Approval::confirmed('pages.publish',['page'=>12]));
    $body=reset($submitted);
    $proofs[hash('sha256',$body)]=bin2hex(sodium_crypto_sign_detached("fluxo-approval-v1\n".$body,sodium_crypto_sign_secretkey($pair)));
    check('approval cannot change target',!Approval::confirmed('pages.publish',['page'=>13]));
    check('approval cannot change action',!Approval::confirmed('pages.unpublish',['page'=>12]));
    Session::$groups=[];
    check('rights removed',Approval::link()===null && !Approval::confirmed('pages.publish',['page'=>12]));
    Session::$groups=[7];
    check('lost permission voids pending action',!Approval::confirmed('pages.publish',['page'=>12]));
    $body=end($submitted);
    $proofs[hash('sha256',$body)]=bin2hex(sodium_crypto_sign_detached("fluxo-approval-v1\n".$body,sodium_crypto_sign_secretkey($pair)));
    check('exact request',Approval::confirmed('pages.publish',['page'=>12]));
    check('one use',!Approval::confirmed('pages.publish',['page'=>12]));
    $declined=[hash('sha256',end($submitted))=>true];
    $count=count($submitted);
    check('decline does not auto-resubmit', !Approval::confirmed('pages.publish',['page'=>12]) && count($submitted)===$count);
    check('user can retry immediately', !Approval::confirmed('pages.publish',['page'=>12]) && count($submitted)===$count+1);
    $backup = (object)['backupFiles'=>true,'backupPageSettings'=>false,
        'taskList'=>[['action'=>'backupFiles'],['action'=>'finishBackup']],'taskListNextIndex'=>0];
    $guard = \Systopic\System\Auth\BackupApproval::class;
    check('backup cannot skip approval',!$guard::step('create',$backup,'backupFiles'));
    check('backup requests proof',!$guard::begin('create',$backup));
    $body=end($submitted);
    $proofs[hash('sha256',$body)]=bin2hex(sodium_crypto_sign_detached("fluxo-approval-v1\n".$body,sodium_crypto_sign_secretkey($pair)));
    check('backup exact selection', $guard::begin('create',$backup) && $guard::step('create',$backup,'backupFiles'));
    $backup->backupPageSettings=true;
    check('backup cannot add settings',!$guard::step('create',$backup,'backupFiles'));
    $backup->backupPageSettings=false;
    check('backup change invalidated job',!$guard::step('create',$backup,'backupFiles'));
    $root=sys_get_temp_dir().'/approval-missing-'.bin2hex(random_bytes(6));
    mkdir($root.'/config',0700,true);
    try {
        touch($root.'/config/approvals.required');
        \Systopic\System\Auth\LocalApprovals::boot($root);
        check('missing project keys block actions',Approval::required() && !Approval::link() &&
            !Approval::confirmed('pages.publish',['page'=>12]));
    } finally {
        unlink($root.'/config/approvals.required');
        rmdir($root.'/config');
        rmdir($root);
    }
    session_destroy();
}
