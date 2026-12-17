<?php
declare(strict_types=1);

use Systopic\System\Approvals\Authority;
use Systopic\System\Auth\DeviceName;
use Systopic\System\Auth\LocalApprovals;
use Systopic\System\Auth\ApprovalPolicy;
use lbuchs\WebAuthn\WebAuthn;

umask(0077);
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'; object-src 'none'");
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('Cross-Origin-Opener-Policy: same-origin');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Cross-Origin-Resource-Policy: same-origin');
$origin = $localOrigin ?? getenv('FLUXO_AUTHORITY_ORIGIN');
$dir = $localDirectory ?? getenv('FLUXO_AUTHORITY_DIR');
if (!$origin || !$dir || (!isset($installation) && !is_dir($dir)) || !preg_match('~^https://[a-z0-9.-]+$~D',$origin)
    || 'https://'.$_SERVER['HTTP_HOST'] !== $origin) {
    http_response_code(503);
    exit;
}
if ($_SERVER['REQUEST_METHOD']==='GET') {
    require_once dirname(__DIR__,2).'/src/Auth/DeviceName.php';
    ?>
<!doctype html>
<html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Approvals · fluxo</title>
<link rel="stylesheet" href="./style.css"><link rel="icon" href="./favicon.png">
<header><img src="./fluxo.svg" width="166" height="49" alt="fluxo"></header>
<?php foreach (['xmark' => 'x', 'arrows-rotate' => 'refresh', 'user-key' => 'user-key', 'check' => 'check'] as $name => $asset) { ?>
<template data-approval-icon="<?= $name ?>"><?php readfile(dirname(__DIR__,2).'/public/icons/tabler/'.$asset.'.svg'); ?></template>
<?php } ?>
<div id="approvals" data-browser-name="<?= htmlspecialchars(DeviceName::from(DeviceName::requestAgent()), ENT_QUOTES) ?>"><h1>Approvals</h1>
<?php readfile(dirname(__DIR__).'/page.html'); ?>
</div><script type="module" src="./devices.js"></script></html>
    <?php
    exit;
}
header('Content-Type: application/json');
require dirname(__DIR__).'/Authority.php';
if (!isset($localDirectory)) require getenv('FLUXO_WEBAUTHN_AUTOLOAD') ?: dirname(__DIR__,2).'/vendor/autoload.php';

function binary(string $value): string {
    return sodium_base642bin($value,SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
}
function respond(array $value): never {
    echo json_encode($value,JSON_THROW_ON_ERROR);
    exit;
}
function deviceProof(string $binding, string $proof, string $challenge): void {
    $raw = binary($binding);
    $sig = binary($proof);
    if (strlen($raw)!==65 || $raw[0]!=="\x04" || strlen($sig)!==64) throw new DomainException();
    $key = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').$raw;
    $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($key),64,"\n")."-----END PUBLIC KEY-----\n";
    $der = '';
    foreach (str_split($sig,32) as $integer) {
        $integer = ltrim($integer,"\0");
        if ($integer==='' || ord($integer[0])>=128) $integer="\0".$integer;
        $der.="\x02".chr(strlen($integer)).$integer;
    }
    if (openssl_verify($challenge,"\x30".chr(strlen($der)).$der,$pem,OPENSSL_ALGO_SHA256)!==1) throw new DomainException();
}

$store = isset($installation) ? null : new Authority($dir);
$token = getenv('FLUXO_APPROVAL_TOKEN');
if (!isset($localDirectory) && isset($_SERVER['HTTP_AUTHORIZATION'])) {
    try {
        if ($_SERVER['REQUEST_METHOD']!=='POST' || !$token || !preg_match('/^[a-f0-9]{64}$/D',$token)
            || !hash_equals('Bearer '.$token,$_SERVER['HTTP_AUTHORIZATION'])) throw new DomainException();
        $message=json_decode(file_get_contents('php://input',false,null,0,8192),true,4,JSON_THROW_ON_ERROR);
        if (isset($message['read'])) respond($store->result($message['read']));
        respond(['id'=>$store->request(base64_decode($message['submit'],true))]);
    } catch (Throwable $e) {
        $store->audit(0,'','submission','','failed');
        http_response_code(403);
        respond(['error'=>'Not authorised.']);
    }
}
if ($_SERVER['REQUEST_METHOD']!=='POST'  || ($_SERVER['HTTP_ORIGIN']??'')!==$origin
    || ($_SERVER['CONTENT_TYPE']??'')!=='application/json') {
    http_response_code(403);
    exit;
}
// Fail closed if a host starts a CMS session before dispatching approval requests.
if (session_status() !== PHP_SESSION_NONE) {
    http_response_code(503);
    exit;
}
session_name('__Host-fluxoapproval'.substr(hash('sha256',$localPath??'/'),0,12));
if (!session_start([
    'cookie_secure'=>true, 'cookie_httponly'=>true, 'cookie_samesite'=>'Strict',
    'cookie_path'=>'/', 'cookie_domain'=>'', 'cookie_lifetime'=>0,
    'use_cookies'=>true, 'use_only_cookies'=>true, 'use_strict_mode'=>true,
])) {
    http_response_code(503);
    exit;
}
try {
    $v=json_decode(file_get_contents('php://input',false,null,0,32768),true,12,JSON_THROW_ON_ERROR);
    $actor = $v['actor'];
    $id = $v['device'] ?? '';
    if (!is_int($actor) || $actor<1 || !is_string($id) || strlen($id)>32) throw new DomainException();
    if (($v['step']??null)==='lock') {
        $_SESSION=[];
        session_destroy();
        respond(['ok'=>true]);
    }
    // Keep status checks independent of open passkey prompts in other tabs.
    if (($v['step']??null)==='status') {
        if (!$store || !preg_match('/^[a-f0-9]{32}$/D',$id)) throw new DomainException();
        if (!isset($v['challenge'])) {
            $nonce = bin2hex(random_bytes(32));
            $_SESSION['status'] = array_slice($_SESSION['status']??[], -5, null, true);
            $_SESSION['status'][$nonce] = [$actor,$id,time()+30];
            respond(['challenge'=>$nonce]);
        }
        $nonce = $v['challenge'];
        if (!is_string($nonce) || !isset($_SESSION['status'][$nonce])) throw new DomainException();
        [$owner,$browser,$expires] = $_SESSION['status'][$nonce];
        unset($_SESSION['status'][$nonce]);
        if ($owner!==$actor || $browser!==$id || time()>=$expires) throw new DomainException();
        respond($store->browserStatus($actor,$id,static function (string $binding) use ($v,$nonce): void {
            deviceProof($binding,$v['proof']??'', "fluxo-approval-status-v1\n".$nonce);
        }));
    }
    $operation=match ($v['step']??null) {
        'begin'=>$v['op']??null,
        'finish'=>$_SESSION['request'][2]??null,
        'list'=>'list',
        default=>throw new DomainException(),
    };
    $enrolling=$operation==='enroll';
    // The inline challenge grants no access to the approval session, list or management.
    // Only the exact request issued to this CMS account can be signed.
    if ($operation==='direct') {
        if (!isset($localDirectory) || !$store) throw new DomainException();
        if ($v['step']==='begin') {
            $ref=$v['ref']??'';
            $browserOnly=hash_equals(LocalApprovals::directTag($actor,$ref,true),$v['tag']??'');
            if (!$browserOnly && !hash_equals(LocalApprovals::directTag($actor,$ref),$v['tag']??'')) throw new DomainException();
            $order=json_decode($store->pendingBody($actor,$ref),true,12,JSON_THROW_ON_ERROR);
            // The tag attests that the reported mode matched when the CMS queued this request.
            if ($browserOnly && !ApprovalPolicy::routineMaintenance($order)) throw new DomainException();
        }
    } elseif (!$enrolling && $operation!=='open' &&
        (($_SESSION['access']??null)!==[$actor,$id] || time()>=($_SESSION['until']??0))) {
        throw new DomainException();
    }
    if (isset($installation)) {
        if (!$enrolling) throw new DomainException();
        $installation->verify($actor,$v['ticket']??'',$v['activation']??'');
    } elseif (isset($v['activation']) || isset($v['ticket'])) throw new DomainException();
    elseif ($enrolling) $store->canEnroll($actor);
    else $store->allowed($actor);
    $web = new WebAuthn('fluxo',parse_url($origin,PHP_URL_HOST),['none'],true);
    if ($v['step']==='list') {
        $list = $store->listFor($actor,$id);
        if (isset($localDirectory, $list['people'])) {
            $list['directory'] = LocalApprovals::directoryTag($actor,$_SESSION['until']);
            $list['until'] = $_SESSION['until'];
        }
        respond($list);
    }
    if ($v['step']==='begin') {
        $op = $v['op'];
        $ref = $v['ref']??'';
        if (!is_string($ref) || strlen($ref)>($op==='invite'?3072:128) || !in_array($op,['direct','enroll','open','approve','revoke','sign','deny','invite','accept','withdraw','declineBrowser','declineInvitedBrowser'],true)) throw new DomainException();
        if (in_array($op,['invite','accept','withdraw','declineInvitedBrowser'],true)) $store->allowed($actor,'trust.manage');
        if ($op==='invite' && isset($localDirectory)) LocalApprovals::verifyRecipient($actor,$ref,$v['recipientOffer'] ?? '');
        $choices=[];
        if ($op==='enroll' && isset($v['offer'])) {
            if (!isset($localDirectory)) throw new DomainException();
            $choices=LocalApprovals::loginChoices($actor,$v['offer']);
            $options=$web->getGetArgs(array_map('binary',array_keys($choices)),120,true,true,true,true,true,'required');
        } elseif ($op==='enroll') {
            $options = $web->getCreateArgs(random_bytes(32),"fluxo · $actor · $ref","fluxo · $actor",120,true,'required',null);
        } else {
            $device = $store->device($actor,$id);
            $options = $web->getGetArgs([binary($device['credential'])],120,true,true,true,true,true,'required');
        }
        $challenge = $web->getChallenge()->getBinaryString();
        $_SESSION['request'] = [$actor,$id,$op,$ref,$challenge,time()+120,$choices,$browserOnly??false];
        respond(['options'=>$options->publicKey] + ($op==='direct'
            ? ['order'=>$order,'title'=>Authority::PERMISSIONS[$order['action']],'browserOnly'=>$browserOnly] : []));
    }
    $request=$_SESSION['request']??null;
    // A late close from another tab must not consume a newer challenge.
    if (isset($v['cancelPublication']) && ($v['cancelPublication']!==true || !$request
        || [$actor,$id,'direct',$v['direct']??null]!==array_slice($request,0,4))) throw new DomainException();
    unset($_SESSION['request']);
    if (!$request || $v['step']!=='finish' || [$actor,$id]!==array_slice($request,0,2) || time()>=$request[5]) throw new DomainException();
    [,,$op,$ref,$challenge]=$request;
    if (($op==='direct' || isset($v['direct'])) && ($op!=='direct' || ($v['direct']??null)!==$ref)) throw new DomainException();
    if (($v['cancelPublication']??false)===true) {
        // This device proof can only withdraw this unsigned publication. Never accept it as approval.
        $device=$store->device($actor,$id);
        deviceProof($device['binding'],$v['proof'],"fluxo-cancel-publication-v1\n".$challenge);
        $store->decide($actor,$id,'cancelPublication',$ref);
        respond(['cancelled'=>true]);
    }
    if ($op==='direct' && ($request[7]??false)===true) {
        if (!ApprovalPolicy::allowsBrowserProof()) throw new DomainException();
        $device=$store->device($actor,$id);
        deviceProof($device['binding'],$v['proof'],$challenge);
        $store->audit($actor,$id,'browser.proof',$ref,'ok');
        $store->decide($actor,$id,'sign',$ref);
        respond(['ok'=>true]);
    }
    $client = binary($v['client']);
    $claims = json_decode($client,true,8,JSON_THROW_ON_ERROR);
    if ($claims['origin']!==$origin || ($claims['crossOrigin']??false)!==false || isset($claims['topOrigin'])) throw new DomainException();
    if ($op==='enroll') {
        deviceProof($v['binding'],$v['proof'],$challenge);
        if (!empty($request[6])) {
            $key=$v['credential'];
            $public=$request[6][$key]??throw new DomainException();
            $web->processGet($client,binary($v['auth']),binary($v['signature']),$public,$challenge,null,true,true);
        } else {
            $credential=$web->processCreate($client,binary($v['attestation']),$challenge,true,true);
            $key=sodium_bin2base64($credential->credentialId,SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
            $public=$credential->credentialPublicKey;
        }
        if (isset($installation)) {
            respond(Authority::activate($installation,$actor,$v['ticket'],$v['activation'],$ref,$key,
                $public,$v['binding']));
        }
        respond(['id'=>$store->enroll($actor,$ref,$key,$public,$v['binding'])]);
    }
    $device=$store->device($actor,$id);
    if (!hash_equals($device['credential'],$v['credential'])) throw new DomainException();
    $web->processGet($client,binary($v['auth']),binary($v['signature']),$device['public'],$challenge,null,true,true);
    deviceProof($device['binding'],$v['proof'],$challenge);
    if ($op==='open') {
        session_regenerate_id(true);
        $_SESSION['access']=[$actor,$id];
        $_SESSION['until']=time()+300;
        $store->audit($actor,$id,$op,'','ok');
        respond(['ok'=>true,'publicKey'=>trim(file_get_contents($dir.'/public.key'))]);
    } else {
        $store->decide($actor,$id,$op==='direct'?'sign':$op,$ref);
    }
    respond(['ok'=>true]);
} catch (Throwable $e) {
    $store?->audit(is_int($actor??null)?$actor:0,is_string($id??null)?substr($id,0,32):'','verification','','failed');
    http_response_code(403);
    respond(['error'=>'Request unavailable, expired or not approved.']);
}
