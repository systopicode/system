<?php
declare(strict_types=1);

namespace Systopic\System\Auth;
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/bootstrap.php';
final class Passkeys {
    public static function available(): bool { return true; }
    public static function config(): array { return ['origin'=>'https://approval.test','rpId'=>'approval.test']; }
    public static function project(): string { return 'example'; }
}
final class Session {
    public static function current(): object {
        return (object)['id'=>5,'user'=>(object)['email'=>'admin@example.invalid'],'isActive'=>true,'recovery'=>false,'writeGroupIds'=>[]];
    }
    public static function id(): int { return 5; }
    public static function hasRole(string $role): bool { return $role==='cmsAdmin'; }
}
LocalApprovals::boot(getcwd());
$data=json_decode(stream_get_contents(STDIN),true,16,JSON_THROW_ON_ERROR);
try {
    if (isset($data['profile'])) {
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
        Approval::submit($body);
        $reply=['id'=>hash('sha256',$body)];
    } else {
        $body=base64_decode($data['payload'],true);
        $reply=['signature'=>Approval::proof($body),
            'declined'=>LocalApprovals::exchange(['read'=>hash('sha256',$body)])['declined']];
    }
} catch (\RuntimeException) {
    $reply=['error'=>true];
}
echo json_encode($reply,JSON_THROW_ON_ERROR);
