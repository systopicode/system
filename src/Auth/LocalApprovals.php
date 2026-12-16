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
            if (isset($data['read'])) return ['signature'=>$store->signature($data['read'])];
            $body = base64_decode($data['submit'],true);
            $order = json_decode($body,true,16,JSON_THROW_ON_ERROR);
            if (!in_array($order['purpose'],['system.action','signage.maintenance','signage.publication'],true)
                || $order['action']==='trust.manage' || !isset($order['target'])
                || !is_int($order['issued']) || $order['issued']>time()+5 || $order['expires']-$order['issued']>120
                || !preg_match('/^[a-f0-9]{32}$/D',$order['id'])) throw new \DomainException();
            return ['id'=>$store->request($order['actor'],$body,$order['expires'])];
        } catch (\Throwable $e) {
            throw new \RuntimeException('Cannot verify local approvals.',0,$e);
        }
    }
}
