<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
require dirname(__DIR__).'/approvals/Authority.php';
use Systopic\System\Auth\Approval;
use Systopic\System\Approvals\Authority;

check('editor outside group',!Approval::eligible([2],[5],false));
check('assigned group',Approval::eligible([2,5],[5],false));
check('admin cannot bypass explicit group',!Approval::eligible([2],[5],true));
require dirname(__DIR__).'/approvals/Installation.php';
$project=sys_get_temp_dir().'/install-'.bin2hex(random_bytes(12));
mkdir($project.'/config',0700,true);
$config=$project.'/config/approvals.setup.json';
$secret=bin2hex(random_bytes(32));
$settings=['url'=>'https://example.test/fluxo-approvals/','actor'=>5,'email'=>'admin@example.invalid',
    'expires'=>time()+100,'digest'=>hash('sha256',$secret)];
$installation=\Systopic\System\Approvals\Installation::class;
try {
    file_put_contents($config,json_encode($settings));
    $setup=$installation::pending($project);
    $ticket=$setup->ticket(time()+200);
    $local=\Systopic\System\Auth\LocalApprovals::class;
    $local::boot($project);
    $offerFor=static function(int $expires)use($settings,$setup):string{
        $payload=json_encode([$settings['url'],5,$expires,['login'=>'test']]);
        return $setup->offerTag($payload).$payload;
    };
    $offer=$offerFor(time()+120);
    check('matching offer', $local::loginChoices(5,$offer)===['login'=>'test']);
    rejects('different account cannot reuse offer',fn()=>$local::loginChoices(6,$offer));
    rejects('expired login offer',fn()=>$local::loginChoices(5,$offerFor(time()-1)));
    rejects('altered login offer',fn()=>$local::loginChoices(5,str_replace('login','other',$offer)));
    rejects('offer is not an activation ticket',fn()=>$setup->verify(5,$offer,$secret));
    rejects('wrong account',fn()=>$setup->verify(6,$ticket,$secret));
    rejects('expired profile',fn()=>$setup->verify(5,$setup->ticket(time()-1),$secret));
    rejects('wrong activation file',fn()=>$setup->verify(5,$ticket,str_repeat('0',64)));
    $setup->verify(5,$ticket,$secret);
    rejects('ticket with trailing data',fn()=>$setup->verify(5,$ticket."\n",$secret));
    // A numeric MAC prefix followed by 'e' must never affect the timestamp.
    $until=time()+60;
    $probe=$settings;
    for ($i=0;$i<5000;$i++) {
        $probeSecret=hash('sha256','probe'.$i);
        $probe['digest']=hash('sha256',$probeSecret);
        $mac=hash_hmac('sha256',json_encode([$probe['url'],5,$probe['email'],$until],JSON_THROW_ON_ERROR),$probe['digest']);
        if (preg_match('/^[0-9]+e[1-9]/',$mac)) break;
    }
    check('numeric exponent prefix fixture',$i<5000);
    file_put_contents($config,json_encode($probe));
    $probeSetup=$installation::pending($project);
    $probeSetup->verify(5,$probeSetup->ticket($until),$probeSecret);
    file_put_contents($config,json_encode($settings));
    touch($project.'/config/approvals.required');
    rejects('marker prevents reactivation',fn()=>$setup->verify(5,$ticket,$secret));
    unlink($project.'/config/approvals.required');
    $settings['expires']=time()-1;
    file_put_contents($config,json_encode($settings));
    rejects('expired activation',fn()=>$setup->verify(5,$ticket,$secret));
} finally {
    unlink($config);
    rmdir($project.'/config');
    rmdir($project);
}
$dir=sys_get_temp_dir().'/approval-'.bin2hex(random_bytes(12));
mkdir($dir,0700);
try {
    $store = new Authority($dir);
    $pair = sodium_crypto_sign_keypair();
    file_put_contents($dir.'/sign.key',sodium_crypto_sign_secretkey($pair));
    file_put_contents($dir.'/rights.json','{"5":["reload","publish"]}');
    $store->initializeTrust();
    $a=$store->enroll(5,'a','credential1','test','local1');
    $b=$store->enroll(5,'b','credential2','test','local2');
    $store->decide(5,'office','approve',$a);
    rejects('no second bootstrap',fn()=>$store->decide(5,'office','approve',$b));
    rejects('no self approval',fn()=>$store->decide(5,$b,'approve',$b));
    rejects('no cross account',fn()=>$store->decide(4,$a,'approve',$b));
    $hasPending = static fn()=> $store->browserStatus(5,$a,static function($key) {
        if ($key!=='local1') throw new DomainException();
    });
    check('pending browser flag only',$hasPending()===['pending'=>true]);
    check('waiting browser sees only own timer',array_keys($store->browserStatus(5,$b,static fn()=>null))===['remaining']);
    rejects('wrong account status',fn()=>$store->browserStatus(7,$a,static fn()=>null));
    $shown=array_column($store->listFor(5,$a)['devices'],'id');
    check('pending identifier is truncated server-side',in_array(substr($b,0,24),$shown,true) && !in_array($b,$shown,true));
    rejects('partial identifier cannot approve',fn()=>$store->decide(5,$a,'approve',substr($b,0,24)));
    $declined=$store->enroll(5,'test decline','test-decline','test','binding-decline');
    $prefix=substr($declined,0,24);
    rejects('no partial prefix for decline',fn()=>$store->decide(5,$a,'declineBrowser',substr($prefix,1)));
    rejects('decline never revokes active browser',fn()=>$store->decide(5,$a,'declineBrowser',substr($a,0,24)));
    $store->decide(5,$a,'declineBrowser',$prefix);
    check('declined device can check its own status',$store->browserStatus(5,$declined,static fn()=>null)===['declined'=>true]);
    rejects('cannot approve after decline',fn()=>$store->decide(5,$a,'approve',$declined));
    rejects('cannot decline twice',fn()=>$store->decide(5,$a,'declineBrowser',$prefix));
    $store->decide(5,$a,'approve',$b);
    check('no pending flag after approval',$hasPending()===['pending'=>false]);
    $sync=$store->enroll(5,'phone','credential1','test','local3');
    rejects('synced credential still needs approval',fn()=>$store->device(5,$sync));
    rejects('changed key for existing credential',fn()=>$store->enroll(5,'new','credential1','other','local4'));
    $store->decide(5,$a,'approve',$sync);
    check('approved phone has own binding', $store->device(5,$sync)['binding']==='local3' && $store->device(5,$sync)['credential']==='credential1');
    $store->decide(5,$a,'revoke',$sync);
    rejects('phone revoked',fn()=>$store->device(5,$sync));
    check('original browser remains trusted', $store->device(5,$a)['binding']==='local1');
    $command = static fn(int $actor)=>[
        'purpose'=>'signage.maintenance','actor'=>$actor,'id'=>bin2hex(random_bytes(16)),
        'server'=>12,'device'=>'1002','target'=>str_repeat('a',64),'grant'=>str_repeat('b',32),
        'action'=>'reload','parameters'=>(object)[],'issued'=>time(),'expires'=>time()+40
    ];
    $sample=$command(5);
    $body=json_encode($sample,JSON_THROW_ON_ERROR);
    $ref=$store->request($body);
    check('unconfirmed action flag',$hasPending()===['pending'=>true]);
    foreach ([
        'invalid lifetime'=>['expires'=>$sample['issued']+41],
        'already expired'=>['expires'=>time()-1],
        'unexpected metadata'=>['title'=>'Other action'],
        'mixed purpose'=>['purpose'=>'signage.publication'],
        'control character'=>['parameters'=>['name'=>"Test\u{202e}"]],
        'unexpected target'=>['target'=>''],
        'invalid request id'=>['id'=>'short'],
    ] as $test=>$changes) {
        rejects($test,fn()=>$store->request(json_encode($changes+$sample,JSON_THROW_ON_ERROR)));
    }
    rejects('publication cancellation cannot withdraw a maintenance order',fn()=>$store->decide(5,$a,'cancelPublication',$ref));
    $publish=static fn()=>json_encode(['actor'=>5,'issued'=>time(),'expires'=>time()+120,
        'purpose'=>'signage.publication','action'=>'publish','id'=>bin2hex(random_bytes(16)),
        'server'=>12,'version'=>9,'target'=>str_repeat('a',64),'contentHash'=>str_repeat('b',64)]);
    $cancelled=$store->request($publish());
    $retry=$store->request($publish());
    $store->decide(5,$a,'cancelPublication',$cancelled);
    rejects('cancelled publication cannot be signed later',fn()=>$store->decide(5,$b,'sign',$cancelled));
    $store->decide(5,$b,'sign',$retry);
    rejects('approval cannot be withdrawn after signing',fn()=>$store->decide(5,$a,'cancelPublication',$retry));
    check('only the cancelled request was withdrawn',!empty($store->result($cancelled)['cancelled']) && $store->signature($retry)!==null);
    $declined=$store->request(json_encode($command(5)));
    $store->decide(5,$a,'deny',$declined);
    check('explicit decline', $store->result($declined)===['signature'=>null,'declined'=>true]);
    rejects('declined request cannot be approved',fn()=>$store->decide(5,$b,'sign',$declined));
    file_put_contents($dir.'/rights.json','{}');
    rejects('permission removed before signature',fn()=>$store->decide(5,$b,'sign',$ref));
    file_put_contents($dir.'/rights.json','{"5":["reload","publish"]}');
    $store->decide(5,$b,'sign',$ref);
    $sig=hex2bin($store->signature($ref));
    $key=sodium_crypto_sign_publickey($pair);
    check('signature',sodium_crypto_sign_verify_detached($sig,"fluxo-approval-v1\n".$body,$key));
    check('changed payload',!sodium_crypto_sign_verify_detached($sig,"fluxo-approval-v1\n".$body.' ',$key));
    rejects('replay',fn()=>$store->decide(5,$b,'sign',$ref));
    $store->decide(5,$a,'revoke',$b);
    rejects('revoked',fn()=>$store->device(5,$b));
    check('revocation blocks later collection',$store->signature($ref)===null);
    check('audit',$store->log()[0]['operation']==='revoke');
    $invite=json_encode(['actor'=>7,'email'=>'test@example.invalid','roles'=>['reload']]);
    rejects('publisher cannot invite',fn()=>$store->decide(5,$a,'invite',$invite));
    file_put_contents($dir.'/rights.json','{"5":["trust.manage","reload"]}');
    rejects('unsigned office change',fn()=>$store->allowed(5,'trust.manage'));
    $store->signRights();
    file_put_contents($dir.'/contacts.json','{"5":"admin@example.invalid"}');
    rejects('no arbitrary enrollment',fn()=>$store->canEnroll(7));
    rejects('no self invitation',fn()=>$store->decide(5,$a,'invite',str_replace('7','5',$invite)));
    rejects('no escalation',fn()=>$store->decide(5,$a,'invite',str_replace('reload','publish',$invite)));
    $store->decide(5,$a,'invite',$invite);
    check('unused invitation has no alert',$hasPending()===['pending'=>false]);
    $inviteId=$store->listFor(5,$a)['people'][0]['id'];
    rejects('pending cannot sign',fn()=>$store->allowed(7,'reload'));
    $d=$store->enroll(7,'test','cred7','test','bind7');
    check('submitted invitation alerts managers',$hasPending()===['pending'=>true]);
    file_put_contents($dir.'/rights.json','{"5":["trust.manage"]}');
    $store->signRights();
    check('no alert outside delegated rights',$hasPending()===['pending'=>false]);
    file_put_contents($dir.'/rights.json','{"5":["trust.manage","reload"]}');
    $store->signRights();
    check('invite masks comparison digits', $store->listFor(5,$a)['people'][0]['devices'][0]['id']===substr($d,0,24));
    $other=$store->enroll(7,'other','cred8','test','bind8');
    rejects('office cannot bypass invitation',fn()=>$store->decide(7,'office','approve',$d));
    rejects('wrong device',fn()=>$store->decide(5,$a,'accept',$inviteId.'/'.$a));
    rejects('invited browser needs invitation scope',fn()=>$store->decide(5,$a,'declineBrowser',substr($other,0,24)));
    $store->decide(5,$a,'declineInvitedBrowser',$inviteId.'/'.substr($other,0,24));
    rejects('declined browser cannot use an invitation',fn()=>$store->decide(5,$a,'accept',$inviteId.'/'.$other));
    $store->decide(5,$a,'accept',$inviteId.'/'.$d);
    rejects('second browser not trusted',fn()=>$store->device(7,$other));
    rejects('single use invite',fn()=>$store->decide(5,$a,'accept',$inviteId.'/'.$d));
    rejects('limited rights',fn()=>$store->allowed(7,'publish'));
    $ref=$store->request(json_encode($command(7)));
    check('other account action is private',$hasPending()===['pending'=>false]);
    $store->decide(7,$d,'sign',$ref);
    check('delegated signature',(bool)$store->signature($ref));
    $store->decide(5,$a,'withdraw',$inviteId);
    rejects('revoked browser',fn()=>$store->device(7,$d));
    check('withdrawn signature unavailable',$store->signature($ref)===null);
    $store->decide(5,$a,'invite',$invite);
    rejects('no stale decision',fn()=>$store->decide(5,$a,'accept',$inviteId.'/'.$d));
    $db=new PDO('sqlite:'.$dir.'/authority.db');
    // A CMS login or an unsigned passkey row cannot establish browser trust.
    $pending=$store->enroll(5,'new browser','new-credential','new-public','new-binding');
    rejects('new credential for an authorised account still needs approval',fn()=>$store->device(5,$pending));
    $check=$store->request(json_encode($command(5)));
    rejects('pending browser cannot approve a request',fn()=>$store->decide(5,$pending,'sign',$check));
    $active=$store->device(5,$a);
    foreach (['credential','public','binding'] as $field) {
        $update=$db->prepare("UPDATE devices SET $field=? WHERE id=?");
        $update->execute(["changed-$field",$a]);
        rejects("unsigned change to $field blocks browser verification",fn()=>$store->device(5,$a));
        rejects("unsigned change to $field blocks signing",fn()=>$store->decide(5,$a,'sign',$check));
        $update->execute([$active[$field],$a]);
    }
    $status=$db->prepare('UPDATE devices SET status=? WHERE id=?');
    $status->execute(['active',$pending]);
    rejects('unsigned activation cannot approve a request',fn()=>$store->decide(5,$pending,'sign',$check));
    $status->execute(['pending',$pending]);
    check('tampering produced no signature',$store->signature($check)===null);
    $store->decide(5,$a,'sign',$check);
    check('original browser still works after restoring the signed state',(bool)$store->signature($check));
    $store->decide(5,$a,'approve',$pending);
    $original=$db->query('SELECT expires FROM people')->fetchColumn();
    $db->exec("UPDATE people SET status='active'");
    rejects('altered membership',fn()=>$store->allowed(7,'reload'));
    rejects('altered membership cannot be resealed',fn()=>$store->enroll(5,'bad','bad','test','bad'));
    $db->exec("UPDATE people SET status='pending',expires=0");
    rejects('expired invitation',fn()=>$store->canEnroll(7));
    $db->exec("UPDATE people SET expires=".(int)$original);
    $db->exec("UPDATE devices SET status='active' WHERE id='$d'");
    rejects('revoked device cannot be restored by editing SQLite',fn()=>$store->device(7,$d));
    $db->exec("UPDATE devices SET status='revoked' WHERE id='$d'");
    $out=[];
    $store->dispatch(function($to,$event)use(&$out){$out[]="$to/$event";return true;});
    check('manager notified once',count(array_keys($out,'admin@example.invalid/review'))===1);
    $store->dispatch(fn()=>throw new RuntimeException('Unexpected duplicate'));
    for ($i=0;$i<5;$i++) $store->enroll(5,"test $i","cred$i",'test',"binding$i");
    rejects('limit pending devices',fn()=>$store->enroll(5,'too many','cred5','test','binding5'));
    rejects('office reset only for office accounts',fn()=>$store->recoverOffice(7));
    $store->recoverOffice(5);
    rejects('reset invalidates browser',fn()=>$store->device(5,$a));
    rejects('reset invalidates pending browser',fn()=>$store->decide(5,'office','approve',$b));
    $new=$store->enroll(5,'new','newcred','test','newbinding');
    $store->decide(5,'office','approve',$new);
    check('office recovery',$store->device(5,$new)['status']==='active');
} finally {
    foreach(glob($dir.'/*') as $file) unlink($file);
    rmdir($dir);
}
