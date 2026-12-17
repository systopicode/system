<?php
declare(strict_types=1);
use Systopic\System\Approvals\Authority;
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/Authority.php';
umask(0077);
if (($argv[1]??'')==='prepare') {
    require __DIR__.'/Installation.php';
    if (!preg_match('/^[1-9][0-9]*$/D',$argv[3]??'')) exit(1);
    \Systopic\System\Approvals\Installation::prepare($argv[2]??'',(int)$argv[3],$argv[4]??'');
    echo "Keep activate.fluxo private. Deploy only approvals.setup.json to the project's config directory. Valid for 24 hours.\n";
    exit;
}
$dir = getenv('FLUXO_AUTHORITY_DIR') ?: getcwd().'/.authority.approvals';
if (($argv[1]??'')==='setup') {
    $base = rtrim($argv[2]??'','/');
    $account = $argv[3]??'';
    $email = $argv[4]??'';
    if (!is_dir('config') || !is_dir('public') || !preg_match('~^https://[a-z0-9.-]+(?:/[a-zA-Z0-9._-]+)*$~D',$base)
        || !preg_match('/^[1-9][0-9]*$/D',$account) || !filter_var($email,FILTER_VALIDATE_EMAIL)
        || file_exists('config/approvals.required') || file_exists('.authority.approvals') || getenv('FLUXO_AUTHORITY_DIR')) {
        throw new RuntimeException('Run setup HTTPS_BASE ACCOUNT_ID EMAIL from a fresh project root.');
    }
    if (!mkdir($dir,0700)) throw new RuntimeException('Cannot create private directory.');
    foreach (['url'=>$base.'/fluxo-approvals/','rights.json'=>json_encode([$account=>array_keys(Authority::PERMISSIONS)],JSON_THROW_ON_ERROR),
        'contacts.json'=>json_encode([$account=>$email],JSON_THROW_ON_ERROR)] as $file=>$value) {
        if (file_put_contents($dir.'/'.$file,$value)!==strlen($value)) throw new RuntimeException('Setup incomplete.');
    }
    $argv[1]='init';
    $local=true;
}
if (!$dir || !is_dir($dir)) throw new RuntimeException('Set FLUXO_AUTHORITY_DIR.');
$store = new Authority($dir);
switch ($argv[1] ?? '') {
    case 'init':
        $pair = sodium_crypto_sign_keypair();
        $file = fopen($dir.'/sign.key','xb');
        if (!$file) exit(1);
        fwrite($file,sodium_crypto_sign_secretkey($pair));
        fclose($file);
        $store->initializeTrust();
        $public = bin2hex(sodium_crypto_sign_publickey($pair));
        if (file_put_contents($dir.'/public.key',$public)!==64) throw new RuntimeException('Cannot write public key.');
        if (isset($local) && !file_put_contents('config/approvals.required',"1\n")) throw new RuntimeException('Cannot write marker.');
        echo 'Public key ',bin2hex(sodium_crypto_sign_publickey($pair)),PHP_EOL;
        break;
    case 'sign-rights':
        $store->signRights();
        break;
    case 'first':
        $store->decide((int)$argv[2],'office','approve',$argv[3]);
        break;
    case 'reset':
        if (!preg_match('/^[1-9][0-9]*$/D',$argv[2]??'') || ($argv[3]??'')!=='--revoke-all-devices') exit(1);
        $store->recoverOffice((int)$argv[2]);
        break;
    case 'notify':
        $origin=is_file($dir.'/url') ? 'https://'.parse_url(trim(file_get_contents($dir.'/url')),PHP_URL_HOST) : getenv('FLUXO_AUTHORITY_ORIGIN');
        if (!$origin || !preg_match('~^https://[a-z0-9.-]+$~D',$origin)) throw new RuntimeException('Invalid origin.');
        $store->dispatch(static function ($email,$event) use ($origin) {
            $text=match ($event) {
                'invited'=>'Within 24 hours, open Security in your CMS profile and register your browser.',
                'review'=>'A browser is awaiting review. Compare the ID directly with the person before approving.',
                'approved'=>'Your browser was approved.',
                'revoked'=>'Your access or invitation was withdrawn.',
            };
            return mail($email,'fluxo - Trusted people',"$origin\n$text\nIf unexpected, contact the fluxo team.");
        });
        break;
    case 'audit':
        echo json_encode($store->log(),JSON_PRETTY_PRINT),PHP_EOL;
        break;
    default: exit('init | first USER DEVICE | reset USER --revoke-all-devices | notify | audit');
}
