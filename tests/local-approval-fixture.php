<?php
declare(strict_types=1);

namespace Systopic\System\Auth;
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/bootstrap.php';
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
        $reply=['url'=>Approval::link()];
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
