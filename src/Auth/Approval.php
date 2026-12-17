<?php
declare(strict_types=1);

namespace Systopic\System\Auth;

final class Approval
{
    /** Never replaces the action's own permissions. */
    public static function link(): ?string
    {
        $origin = LocalApprovals::enabled() ? LocalApprovals::url() : getenv('FLUXO_APPROVAL_ORIGIN');
        if (!$origin || (!LocalApprovals::enabled() && !preg_match('~^https://[a-z0-9.-]+$~D',$origin))) return null;
        $identity = Session::current();
        if (!$identity->isActive || $identity->recovery || !$identity->id) return null;
        $groups = self::groups();
        if ($groups === null) return null;
        if (!self::eligible($identity->writeGroupIds,$groups,Session::hasRole('cmsAdmin'))) return null;
        if ($setup=LocalApprovals::setup()) {
            if ($identity->id!==$setup->actor || strcasecmp((string)$identity->user?->email,$setup->email)!==0) return null;
            return $origin.'#'.$identity->id.'/setup/'.$setup->ticket(time()+300);
        }
        return rtrim($origin,'/').'/#'.$identity->id;
    }

    /** Local approvals are reviewed in the CMS profile. Never put a setup ticket in a navigation link. */
    public static function reviewUrl(): ?string
    {
        $link = self::link();
        return $link && LocalApprovals::enabled()
            ? substr(LocalApprovals::url(), 0, -strlen('fluxo-approvals/')).'admin/user/security/#approvals'
            : $link;
    }

    public static function groups(): ?array
    {
        $config = getenv('FLUXO_APPROVAL_GROUPS');
        if ($config !== false && !preg_match('/^[1-9][0-9]*(,[1-9][0-9]*)*$/D',$config)) return null;
        return $config === false ? [] : array_map('intval',explode(',',$config));
    }

    public static function eligible(array $writes, array $groups, bool $admin): bool
    {
        return $groups ? (bool) array_intersect($writes,$groups) : $admin;
    }

    /** Recheck permissions in the module on every attempt. Never store secrets in a request. */
    public static function required(): bool
    {
        return LocalApprovals::enabled() || getenv('FLUXO_APPROVAL_ORIGIN')!==false || getenv('FLUXO_APPROVAL_REQUIRED')==='1';
    }

    private static function audit(string $action, string $result, string $ref=''): void
    {
        // Never log the body, credential, email, activation file or a request URL.
        if (!preg_match('/^[a-zA-Z.]{1,80}$/D',$action)) $action='unknown';
        $actor=(int)Session::id();
        if (LocalApprovals::enabled() && LocalApprovals::record($actor,$action,$ref,$result)) return;
        error_log("fluxo approval actor=$actor action=$action result=$result ref=$ref");
    }

    private static function setupMessage(): string
    {
        return self::link()
            ? 'Approvals are not set up yet. Open Profile → Sign-in & Security → Set up approvals. This action was blocked.'
            : 'Approvals are not set up yet. Ask the person responsible for installation. This action was blocked.';
    }

    /** Bind private values to this session without forwarding credentials or source HTML. */
    public static function change(string $action, array $target, mixed $values): bool
    {
        if (!ApprovalPolicy::needsConfirmation($action)) return true;
        if (session_status() !== PHP_SESSION_ACTIVE) {
            \message::error('Sign in again before requesting approval.');
            return false;
        }
        $key = $_SESSION['fluxoApprovalBinding'] ??= bin2hex(random_bytes(32));
        $target['revision'] = hash_hmac('sha256', serialize($values), $key);
        return self::confirmed($action, $target);
    }

    public static function confirmed(string $action, array $target): bool
    {
        if (!ApprovalPolicy::needsConfirmation($action)) return true;
        if (LocalApprovals::setup()) {
            unset($_SESSION['fluxoApprovals']);
            self::audit($action,'setup-required');
            \message::error(self::setupMessage());
            return false;
        }
        try {
            if (session_status() !== PHP_SESSION_ACTIVE || !self::link()) {
                unset($_SESSION['fluxoApprovals']);
                throw new \RuntimeException('Not eligible.');
            }
            $actor = Session::id();
            $now = time();
            $intent = ['purpose'=>'system.action','actor'=>$actor,'action'=>$action,'target'=>$target];
            $hash = hash('sha256',json_encode($intent,JSON_THROW_ON_ERROR));
            $pending = $_SESSION['fluxoApprovals'] ?? [];
            foreach ($pending as $k=>$row) if ($row['expires'] <= $now) {
                self::audit(json_decode($row['body'],true)['action'] ?? 'unknown','expired',hash('sha256',$row['body']));
                unset($pending[$k]);
            }
            $_SESSION['fluxoApprovals'] = $pending;
            $retry = $_SERVER['HTTP_X_FLUXO_APPROVAL_RETRY'] ?? null;
            if ($retry !== null && (!isset($pending[$hash]) ||
                !hash_equals(hash('sha256',$pending[$hash]['body']),$retry))) {
                throw new \RuntimeException('Request expired or changed.');
            }
            if (isset($pending[$hash])) {
                $body = $pending[$hash]['body'];
                $order = json_decode($body,true,16,JSON_THROW_ON_ERROR);
                $expected = $intent+['id'=>$order['id']??null,'issued'=>$order['issued']??null,'expires'=>$pending[$hash]['expires']];
                if (!is_int($expected['issued']) || $expected['issued']>$now || $expected['expires']!==$expected['issued']+120
                    || !hash_equals(json_encode($expected,JSON_FORCE_OBJECT|JSON_THROW_ON_ERROR),$body)) {
                    unset($_SESSION['fluxoApprovals'][$hash]);
                    throw new \RuntimeException('Request changed.');
                }
                $reply=self::exchange(['read'=>hash('sha256',$body)]);
                if (($reply['declined']??false)===true) {
                    unset($_SESSION['fluxoApprovals'][$hash]);
                    self::audit($action,'declined',hash('sha256',$body));
                    \message::error('This request was declined. Nothing changed. Repeat the action to request a new approval.');
                    return false;
                }
                if (self::verifiedProof($body,$reply) !== null && time() < $pending[$hash]['expires']) {
                    unset($_SESSION['fluxoApprovals'][$hash]);
                    self::audit($action,'authorised',hash('sha256',$body));
                    return true;
                }
                $direct=LocalApprovals::prompt($actor,hash('sha256',$body),true);
            } else {
                if (count($pending)>=12) throw new \RuntimeException('Too many requests.');
                $body = json_encode($intent+['id'=>bin2hex(random_bytes(16)),'issued'=>$now,'expires'=>$now+120],
                    JSON_FORCE_OBJECT|JSON_THROW_ON_ERROR);
                $direct=self::submit($body);
                $_SESSION['fluxoApprovals'][$hash] = ['expires'=>$now+120,'body'=>$body];
            }
            // A direct prompt is pending. The client resumes only with a verified proof.
            if ($direct) return false;
            // Keep the original form open. A pending write must never look like a successful save.
            $url = htmlspecialchars((string) self::reviewUrl(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $seconds = max(0, $_SESSION['fluxoApprovals'][$hash]['expires'] - time());
            $pendingText = $action==='signage.manage' && ($target['change']??'')==='Create connection link'
                ? 'Approval required to create the connection link.' : 'Not saved yet.';
            \message::error($pendingText.' <a target="_blank" rel="noopener noreferrer" href="'.$url.'">Open approvals</a> in a new tab. '
                .'Check the request, approve it and repeat the same action here within '.$seconds.' seconds.');
        } catch (\RuntimeException|\JsonException) {
            self::audit($action,'blocked');
            \message::error('This action requires an authorised device and an available approval service.');
        }
        return false;
    }

    public static function submit(string $body, ?string $currentDisplayMode = null): bool
    {
        if (LocalApprovals::setup()) throw new \RuntimeException(self::setupMessage());
        $request = json_decode($body,true,16,JSON_THROW_ON_ERROR);
        if (!self::link() || ($request['actor'] ?? null) !== Session::id()) {
            throw new \RuntimeException('Approval unavailable for this account.');
        }
        try {
            $reply = self::exchange(['submit'=>base64_encode($body)]);
        } catch (\RuntimeException $error) {
            self::audit($request['action'] ?? 'unknown','unavailable',hash('sha256',$body));
            throw $error;
        }
        if (($reply['id'] ?? '') !== hash('sha256',$body)) throw new \RuntimeException('Approval request failed.');
        return LocalApprovals::prompt($request['actor'],$reply['id'],$request['purpose']==='system.action',
            ApprovalPolicy::browserOnly($request,$currentDisplayMode));
    }

    public static function projectFingerprint(): ?string
    {
        if (LocalApprovals::setup()) return null;
        $key = LocalApprovals::enabled() ? LocalApprovals::publicKey() : getenv('FLUXO_APPROVAL_PUBLIC_KEY');
        return $key && preg_match('/^[0-9a-f]{64}$/D', $key) ? hash('sha256', hex2bin($key)) : null;
    }

    public static function decision(string $body): string
    {
        $reply = self::exchange(['read'=>hash('sha256',$body)]);
        if (self::verifiedProof($body,$reply)) return 'approved';
        if (!empty($reply['cancelled'])) return 'cancelled';
        return !empty($reply['declined']) ? 'declined' : 'pending';
    }

    public static function proof(string $body): ?string
    {
        return self::verifiedProof($body,self::exchange(['read'=>hash('sha256',$body)]));
    }

    private static function verifiedProof(string $body,array $reply): ?string
    {
        $proof = $reply['signature'] ?? null;
        $key = LocalApprovals::enabled() ? LocalApprovals::publicKey() : getenv('FLUXO_APPROVAL_PUBLIC_KEY');
        if (!$proof || !is_string($proof) || !preg_match('/^[a-f0-9]{128}$/D',$proof)
            || !$key || !preg_match('/^[a-f0-9]{64}$/D',$key)
            || !sodium_crypto_sign_verify_detached(hex2bin($proof),"fluxo-approval-v1\n".$body,hex2bin($key))) return null;
        return $proof;
    }

    private static function exchange(array $data): array
    {
        if (LocalApprovals::enabled()) return LocalApprovals::exchange($data);
        $origin = getenv('FLUXO_APPROVAL_ORIGIN');
        $token = getenv('FLUXO_APPROVAL_TOKEN');
        if (!$origin || !preg_match('~^https://[a-z0-9.-]+$~D',$origin) || !$token || !preg_match('/^[a-f0-9]{64}$/D',$token)) {
            throw new \RuntimeException('Approval service not configured.');
        }
        $client = curl_init($origin.'/');
        curl_setopt_array($client, [
            CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token,'Content-Type: application/json'],
            CURLOPT_POSTFIELDS=>json_encode($data,JSON_THROW_ON_ERROR), CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_CONNECTTIMEOUT=>2, CURLOPT_TIMEOUT=>4, CURLOPT_FOLLOWLOCATION=>false,
        ]);
        $out = curl_exec($client);
        if (!is_string($out) || curl_getinfo($client,CURLINFO_RESPONSE_CODE)!==200 || strlen($out)>1024)
            throw new \RuntimeException('Could not reach the approval service.');
        return json_decode($out,true,4,JSON_THROW_ON_ERROR);
    }
}
