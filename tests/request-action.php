<?php
declare(strict_types=1);
class http {
    public static string $root='/site/';
    public static string $verb='GET';
    public static mixed $postedAction=null;
    public static mixed $putAction=null;
    static function getUrlInfo(string $url):object{return (object)['path'=>parse_url($url,PHP_URL_PATH)];}
    static function root():string{return self::$root;}
    static function method():string{return self::$verb;}
    static function post(string $name):mixed{return self::$postedAction;}
    static function put(string $name):mixed{return self::$putAction;}
}
require dirname(__DIR__).'/lib/class/app/request/appRequest.php';
foreach ([
    ['GET','/site/kontakt/','ignored',null,''],
    ['POST','/site/kontakt/','sendmessage',null,'sendmessage'],
    ['POST','/site/kontakt/explicit','sendmessage',null,'explicit'],
    ['PUT','/site/kontakt/',null,'save','save'],
    ['PUT','/site/kontakt/explicit',null,'save','explicit'],
    ['POST','/site/kontakt/',['bad'],null,''],
    ['PUT','/site/kontakt/',null,['bad'],''],
] as [$method,$path,$post,$put,$expected]) {
    http::$verb=$method;http::$postedAction=$post;http::$putAction=$put;
    $request=new appRequest($path);
    if($request->action!==$expected)throw new RuntimeException('Action dispatch failed: '.$method.' '.$path);
    if($request->action!==$expected)throw new RuntimeException('Lazy parsing changed the result');
    echo 'PASS '.$method.' '.$path.' request action'.PHP_EOL;
}
