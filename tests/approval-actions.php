<?php
declare(strict_types=1);
namespace Systopic\System\Auth {
    class Session {
        public static array $groups=[7];
        public static function current(): object {
            return (object)['id'=>5,'user'=>(object)['email'=>'admin@example.test'],'isActive'=>true,'recovery'=>false,'writeGroupIds'=>self::$groups];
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
    require __DIR__.'/bootstrap.php';
    class http { public static $put=['field'=>'private setting']; }
    final class PolicyPanel extends \Systopic\System\Panels\PanelNode {
        public const APPROVALS=['rotate'=>'settings.change','bad'=>'pages.live'];
    }
    class message { public static string $last; public static function info($text){} public static function error($text){self::$last=$text;} }
    session_start();
    $submitted=$proofs=[];
    $pair=sodium_crypto_sign_keypair();
    putenv('FLUXO_APPROVAL_PUBLIC_KEY='.bin2hex(sodium_crypto_sign_publickey($pair)));
    putenv('FLUXO_APPROVAL_ORIGIN=https://approval.test');
    putenv('FLUXO_APPROVAL_TOKEN='.str_repeat('a',64));
    putenv('FLUXO_APPROVAL_GROUPS=7');
    check('profile link',Approval::link()==='https://approval.test/#5');
    check('pending request',!Approval::confirmed('pages.publish',['page'=>12]));
    check('pending message gives the next step and real time left',
        str_contains(message::$last, 'https://approval.test/#5') && preg_match('/within (119|120) seconds/',message::$last)===1);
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
    check('private setting needs confirmation',!Approval::change('settings.change',['setting'=>'mail'],['fixture-secret']));
    $body=end($submitted);
    check('private values excluded from requests',!str_contains($body,'fixture-secret'));
    $proofs[hash('sha256',$body)]=bin2hex(sodium_crypto_sign_detached("fluxo-approval-v1\n".$body,sodium_crypto_sign_secretkey($pair)));
    check('changed setting needs new approval',!Approval::change('settings.change',['setting'=>'mail'],['different']));
    check('unchanged setting can be saved',Approval::change('settings.change',['setting'=>'mail'],['fixture-secret']));
    check('setting proof consumed',!Approval::change('settings.change',['setting'=>'mail'],['fixture-secret']));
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
    $panel=(new ReflectionClass(PolicyPanel::class))->newInstanceWithoutConstructor();
    $panel->path=['admin','fixture'];
    $policy=\Systopic\System\Auth\ApprovalPolicy::class;
    check('normal dispatch still works',$policy::panel($panel,'view'));
    check('declared extension action is blocked before dispatch',!$policy::panel($panel,'rotate'));
    $body=end($submitted);
    check('extension inputs are bound privately',!str_contains($body,'private setting') && str_contains($body,'rotate'));
    $proofs[hash('sha256',$body)]=bin2hex(sodium_crypto_sign_detached("fluxo-approval-v1\n".$body,sodium_crypto_sign_secretkey($pair)));
    http::$put=['field'=>'changed'];
    check('extension changed while pending',!$policy::panel($panel,'rotate'));
    http::$put=['field'=>'private setting'];
    check('extension only approved for original input',$policy::panel($panel,'rotate'));
    $root=sys_get_temp_dir().'/approval-missing-'.bin2hex(random_bytes(6));
    mkdir($root.'/config',0700,true);
    try {
        $config=$root.'/config/approvals.setup.json';
        $settings=['url'=>'https://example.test/fluxo-approvals/','actor'=>5,'email'=>'admin@example.test',
            'expires'=>time()+600,'digest'=>hash('sha256',random_bytes(32))];
        file_put_contents($config,json_encode($settings));
        \Systopic\System\Auth\LocalApprovals::boot($root);
        check('first browser still pending',Approval::required() && str_contains((string)Approval::link(),'/setup/'));
        check('profile navigation never includes setup ticket', Approval::reviewUrl()==='https://example.test/admin/user/security/#approvals');
        foreach (['signage.manage'=>['change'=>'createPairingLink'],'signage.command'=>['action'=>'reload'],'pages.publish'=>['page'=>12]] as $action=>$target) {
            check('no setup blocks '.$action,!Approval::confirmed($action,$target) && str_contains(message::$last,'Set up approvals'));
        }
        check('no approval queued during setup',!isset($_SESSION['fluxoApprovals']));
        foreach (['signage.publication','signage.maintenance'] as $purpose) {
            rejects('no setup blocks '.$purpose,fn()=>Approval::submit(json_encode(['purpose'=>$purpose,'actor'=>5])));
        }
        check('no implicit activation',!file_exists($root.'/.authority.approvals'));
        Session::$groups=[];
        check('no setup invitation for unrelated account',!Approval::confirmed('signage.manage',[]) && !str_contains(message::$last,'Set up approvals'));
        Session::$groups=[7];
        $settings['expires']=time()-1;
        file_put_contents($config,json_encode($settings));
        \Systopic\System\Auth\LocalApprovals::boot($root);
        check('expired setup stays locked',Approval::required() && !Approval::link() && !Approval::confirmed('signage.manage',[]));
        putenv('FLUXO_APPROVAL_ORIGIN');
        putenv('FLUXO_APPROVAL_STRICT');
        foreach (['pages.live','pages.publish','pages.unpublish','pages.schedule','pages.publishAll',
            'pages.unPublishAll','pages.deletePage','media.change'] as $action) {
            check('local editorial permission only '.$action,Approval::change($action,[],['input']));
        }
        foreach (['signage.manage','publish','media.policy','pages.deleteNode','access.content','users.addUser','plugin.unknown'] as $action) {
            check('local critical '.$action,\Systopic\System\Auth\ApprovalPolicy::needsConfirmation($action));
        }
        putenv('FLUXO_APPROVAL_STRICT=1');
        check('strict project retains publishing confirmation',!Approval::confirmed('pages.publish',[]));
        putenv('FLUXO_APPROVAL_STRICT');
        unlink($config);
        touch($root.'/config/approvals.required');
        \Systopic\System\Auth\LocalApprovals::boot($root);
        check('missing project keys block actions',Approval::required() && !Approval::link() &&
            !Approval::confirmed('signage.manage',['server'=>12]));
    } finally {
        if (is_file($config)) unlink($config);
        if (is_file($root.'/config/approvals.required')) unlink($root.'/config/approvals.required');
        rmdir($root.'/config');
        rmdir($root);
    }
    session_destroy();
}
