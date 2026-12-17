<?php
declare(strict_types=1);

namespace Systopic\System\Auth;
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/bootstrap.php';
final class SignInCodes { public static function available(): bool { return false; } }
final class Portrait {
    public static function hasFile(int $id): bool { return false; }
    public static function src(...$args): string { return 'data:image/svg+xml,%3Csvg xmlns="http://www.w3.org/2000/svg"/%3E'; }
}
final class Passkeys {
    public static function render(...$args): string { return ''; }
    public static function available(): bool { return true; }
    public static function config(): array { return ['origin'=>'https://approval.test','rpId'=>'approval.test']; }
    public static function project(): string { return 'example'; }
}
final class Session {
    public static function current(): object {
        return (object)['id'=>5,'user'=>(object)['email'=>'admin@example.invalid'],'isActive'=>true,'recovery'=>false,'writeGroupIds'=>[]];
    }
    public static function isSuperuser(): bool { return false; }
    public static function id(): int { return 5; }
    public static function hasRole(string $role): bool { return $role==='cmsAdmin'; }
}
class_alias(FixtureMessage::class,'message');
final class FixtureMessage { public static function flush(...$args): string {return '';} public static function error(string $message): void {} }
LocalApprovals::boot(getcwd());
$data=json_decode(stream_get_contents(STDIN),true,16,JSON_THROW_ON_ERROR);
try {
    if (isset($data['directory'])) {
        require __DIR__.'/approval-accounts-fixture.php';
        class DirectoryPanel extends \Systopic\System\Panels\PanelNode {
            public function buildGranted(){return true;}
        }
        class DirectoryFS {public static function toNative($path){return $path;} public static $projectRoot='';}
        class_alias(DirectoryFS::class,'fs');
        DirectoryFS::$projectRoot=getcwd();
        $_POST=$data;
        $panel=new class {
            public string $action='approvalCandidates';
            public $parent,$scope;
            public function account(){return $this;}
            public function child($name){return $name==='access'?$this:$this->users();}
            public function users(){
                $users=(new \ReflectionClass(DirectoryPanel::class))->newInstanceWithoutConstructor();
                $users->path=['admin','access','users'];
                return $users;
            }
            public function run(){
                $this->parent=$this;
                $this->scope=(new \ReflectionClass(\Systopic\Db\Scope::class))->newInstanceWithoutConstructor();
                $this->scope->objectFor(\Systopic\System\Queries\UserAdmin\UserAdmin::class,'all',fn()=>approvalDirectory());
                include dirname(__DIR__).'/panels/admin/user/020_security/actions.php';
            }
        };
        $panel->run();
    } elseif (isset($data['editor'])) {
        require __DIR__.'/approval-accounts-fixture.php';
        $view=new class {
            public const TABS=['general'=>'General','roles'=>'Roles','access'=>'Access','signins'=>'Sign-ins','maintenance'=>'Maintenance'];
            public $parent,$user,$admin,$createdBy=null,$devices=[],$tab='general',$href='/edit/';
            public function editor(){return $this;}
            public function child($tab){return $this;}
            public function render(){
                $this->parent=$this;
                $this->admin=approvalDirectory();
                $this->user=$this->admin->users[8];
                ob_start();
                include dirname(__DIR__).'/panels/admin/080_access/010_users/edit/user.tpl.php';
                return ob_get_clean();
            }
        };
        $reply=['html'=>$view->render()];
    } elseif (isset($data['direct'])) {
        session_save_path(getcwd());
        session_id('approvalfixture');
        session_start();
        if (isset($data['retry'])) $_SERVER['HTTP_X_FLUXO_APPROVAL_RETRY']=$data['retry'];
        $allowed=Approval::confirmed('users.blockUser',['user'=>(int)$data['direct']]);
        $row=array_values($_SESSION['fluxoApprovals']??[])[0]??null;
        $ref=$row ? hash('sha256',$row['body']) : null;
        $reply=['allowed'=>$allowed,'request'=>$ref?'5.'.$ref.'.'.LocalApprovals::directTag(5,$ref).'.retry':null];
        session_write_close();
    } elseif (isset($data['profile'])) {
        $approval=Approval::link();
        $reply=['url'=>$approval];
        if (isset($data['login'])) {
            $_SERVER['HTTP_USER_AGENT']=$data['agent']??'';
            $key=new class {
                public string $rpId='approval.test', $project='example';
                public object $credentialId, $publicKey;
                public function relationId(string $field): int { return 5; }
            };
            $key->credentialId=(object)['value'=>$data['login']['id']];
            $key->publicKey=(object)['value'=>$data['login']['pem']];
            $offer=LocalApprovals::loginOffer(5,[$key]);
            $localApproval=true;
            $e=static fn($value)=>htmlspecialchars($value,ENT_QUOTES);
            ob_start();
            include dirname(__DIR__).'/panels/admin/user/020_security/approvals.tpl.php';
            $reply['html']=ob_get_clean();
        }
    } elseif (isset($data['submit'])) {
        $body=base64_decode($data['submit'],true);
        $mode=$data['currentMode']??null;
        Approval::submit($body,$mode);
        $browserOnly=ApprovalPolicy::browserOnly(json_decode($body,true),$mode);
        $ref=hash('sha256',$body);
        $reply=['id'=>$ref,'request'=>'5.'.$ref.'.'.LocalApprovals::directTag(5,$ref,$browserOnly).'.queued'];
    } else {
        $body=base64_decode($data['payload'],true);
        $reply=['signature'=>Approval::proof($body),
            'declined'=>LocalApprovals::exchange(['read'=>hash('sha256',$body)])['declined']];
    }
} catch (\RuntimeException) {
    $reply=['error'=>true];
}
echo json_encode($reply,JSON_THROW_ON_ERROR);
