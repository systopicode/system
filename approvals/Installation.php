<?php
declare(strict_types=1);

namespace Systopic\System\Approvals;

use DomainException;

/** An operator prepares the account offline. Only the digest goes to the host. */
final class Installation
{
    private function __construct(
        public readonly string $project, public readonly string $url, public readonly int $actor,
        public readonly string $email, private readonly int $expires, private readonly string $digest
    ) {}

    private static function valid(string $url,int $actor,string $email): bool
    {
        return $actor>0 && filter_var($email,FILTER_VALIDATE_EMAIL)
            && preg_match('~^https://[a-z0-9.-]+/(?:[a-zA-Z0-9_-][a-zA-Z0-9._-]*/)*fluxo-approvals/$~D',$url);
    }

    public static function prepare(string $base,int $actor,string $email): void
    {
        $url=rtrim($base,'/').'/fluxo-approvals/';
        if (PHP_SAPI!=='cli' || !self::valid($url,$actor,$email) || is_dir('public')) throw new DomainException();
        $secret=bin2hex(random_bytes(32));
        $config=compact('url','actor','email')+['expires'=>time()+86400,'digest'=>hash('sha256',$secret)];
        foreach (['activate.fluxo'=>$secret,'approvals.setup.json'=>json_encode($config,JSON_THROW_ON_ERROR)] as $file=>$bytes) {
            $fp=fopen($file,'xb');
            if (!$fp || fwrite($fp,$bytes)!==strlen($bytes) || !fclose($fp)) throw new DomainException();
        }
    }

    public static function pending(string $project): ?self
    {
        $file=$project.'/config/approvals.setup.json';
        if (!is_file($file) || file_exists($project.'/.authority.approvals') ||
            file_exists($project.'/config/approvals.required') || filesize($file)>2048) return null;
        $c=json_decode((string)file_get_contents($file),true);
        if (!is_array($c) || !is_int($c['actor']??null) || !is_string($c['email']??null)
            || !is_string($c['url']??null) || !self::valid($c['url'],$c['actor'],$c['email'])
            || !is_string($c['digest']??null) || !preg_match('/^[a-f0-9]{64}$/D',$c['digest'])
            || !is_int($c['expires']??null) || $c['expires']<=time() || $c['expires']>time()+86400+60) return null;
        return new self($project,$c['url'],$c['actor'],$c['email'],$c['expires'],$c['digest']);
    }

    // The CMS creates this short-lived ticket only for the selected, eligible profile.
    public function ticket(int $until): string
    {
        return $until.'.'.hash_hmac('sha256',json_encode([$this->url,$this->actor,$this->email,$until],JSON_THROW_ON_ERROR),$this->digest);
    }

    public function offerTag(string $payload): string
    {
        return hash_hmac('sha256',"fluxo-login-offer-v1\n".$payload,$this->digest);
    }

    public function verify(int $actor,string $ticket,string $secret): void
    {
        if (!preg_match('/^([1-9][0-9]{0,10})\.[0-9a-f]{64}$/D',$ticket,$parts)) throw new DomainException();
        $until=(int)$parts[1];
        if ($actor!==$this->actor || $until<=time() || $until>time()+300 || time()>=$this->expires
            || !hash_equals($this->ticket($until),$ticket) || !hash_equals($this->digest,hash('sha256',$secret))
            || self::pending($this->project)!=$this) throw new DomainException();
    }
}
