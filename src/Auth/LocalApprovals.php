<?php
declare(strict_types=1);

namespace Systopic\System\Auth;

use Systopic\System\Approvals\Authority;
use Systopic\System\Approvals\Installation;

/** Per-project approvals, without a second host or a loopback HTTP request. */
final class LocalApprovals
{
    private static ?Installation $setup = null;

    public static function setup(): ?Installation { return self::$setup; }

    private static ?string $directory = null;
    private static ?string $url = null;

    public static function boot(string $project): void
    {
        $dir = $project.'/.authority.approvals';
        self::$setup = null;
        self::$url = self::$directory = null;
        if (is_file($project.'/config/approvals.setup.json')) {
            require_once dirname(__DIR__,2).'/approvals/Installation.php';
            self::$setup = Installation::pending($project);
        } elseif (!is_dir($dir) && !is_file($project.'/config/approvals.required')) return;
        self::$directory = $dir;
        if (self::$setup) $url=self::$setup->url;
        elseif (is_readable($dir.'/url')) $url=trim(file_get_contents($dir.'/url'));
        else return;
        if (!preg_match('~^https://[a-z0-9.-]+/(?:[a-zA-Z0-9._-]+/)*fluxo-approvals/$~D',$url)) return;
        self::$url = $url;
        if (PHP_SAPI==='cli') return;
        $base = parse_url($url, PHP_URL_PATH);
        $path = explode('?', $_SERVER['REQUEST_URI'] ?? '', 2)[0];
        if (!str_starts_with($path,$base)) return;
        if (parse_url($url, PHP_URL_HOST)!==($_SERVER['HTTP_HOST'] ?? '')) {
            http_response_code(403);
            exit;
        }
        $asset = substr($path,strlen($base));
        $public = dirname(__DIR__,2).'/approvals/public/';
        if ($asset==='') {
            $installation = self::$setup;
            $localDirectory = $dir;
            $localOrigin = 'https://'.parse_url($url,PHP_URL_HOST);
            $localPath = $base;
            require $public.'index.php';
            exit;
        }
        $types = ['devices.js'=>'application/javascript','style.css'=>'text/css',
            'inter.woff2'=>'font/woff2','favicon.png'=>'image/png','fluxo.svg'=>'image/svg+xml'];
        if (!isset($types[$asset])) {
            http_response_code(404);
            exit;
        }
        header('Content-Type: '.$types[$asset]);
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-cache');
        readfile($public.$asset);
        exit;
    }

    public static function enabled(): bool { return self::$directory!==null; }
    public static function url(): ?string { return self::$url; }

    // A login key can be offered for registration, never for opening a trusted browser.
    private static function offerTag(string $payload): string
    {
        if (self::$setup) return self::$setup->offerTag($payload);
        $key=file_get_contents(self::$directory.'/sign.key');
        if (!$key || strlen($key)!==SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) throw new \DomainException();
        return hash_hmac('sha256',"fluxo-login-offer-v1\n".$payload,$key);
    }

    public static function loginOffer(int $actor, iterable $keys): string
    {
        if (!self::$url || !$actor || !Passkeys::available()) return '';
        $host=parse_url(self::$url,PHP_URL_HOST);
        if (Passkeys::config()!==['origin'=>'https://'.$host,'rpId'=>$host]) return '';
        $choices=[];
        foreach ($keys as $key) {
            if ($key->rpId!==$host || $key->project!==Passkeys::project() || (int)$key->relationId('user')!==$actor) continue;
            $id=$key->credentialId->value;
            $pem=$key->publicKey->value;
            if (!preg_match('/^[A-Za-z0-9_-]{1,1400}$/D',$id) || strlen($pem)>2048 ||
                !str_starts_with($pem,'-----BEGIN PUBLIC KEY-----')) continue;
            $choices[$id]=$pem;
            if (count($choices)>=5) break;
        }
        if (!$choices) return '';
        $payload=json_encode([self::$url,$actor,time()+300,$choices],JSON_THROW_ON_ERROR);
        return self::offerTag($payload).$payload;
    }

    public static function loginChoices(int $actor,string $offer): array
    {
        $payload=substr($offer,64);
        if (!self::$url || !hash_equals(self::offerTag($payload),substr($offer,0,64))) throw new \DomainException();
        [$url,$owner,$until,$keys]=json_decode($payload,true,4,JSON_THROW_ON_ERROR);
        if ($url!==self::$url || $owner!==$actor || $until<=time() || $until>time()+300 || !$keys) throw new \DomainException();
        return $keys;
    }

    public static function publicKey(): string
    {
        return trim(file_get_contents(self::$directory.'/public.key'));
    }

    public static function exchange(array $data): array
    {
        if (!self::$url || self::$setup) throw new \RuntimeException('Approval setup incomplete.');
        require_once dirname(__DIR__,2).'/approvals/Authority.php';
        try {
            $store = new Authority(self::$directory);
            if (isset($data['read'])) return $store->result($data['read']);
            return ['id'=>$store->request(base64_decode($data['submit'],true))];
        } catch (\Throwable $e) {
            throw new \RuntimeException('Cannot verify local approvals.',0,$e);
        }
    }
}
