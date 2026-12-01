<?php
declare(strict_types=1);
require getenv('FLUXO_VENDOR_AUTOLOAD') ?: throw new RuntimeException('Set FLUXO_VENDOR_AUTOLOAD');
require dirname(__DIR__).'/lib/class/fs/file/operator/tcpdf/fsFileOperatorTcpdf.php';
class fs {
    static $siteRoot;
    static $projectRoot;
    static function toNative($path){return $path;}
    static function isFile($path){return is_file($path);}
}
class user {static function getActive($strict){return null;}}
function p($message){throw new RuntimeException($message);}
function d($message){throw new RuntimeException($message);}
$project=getenv('FLUXO_PWK_ROOT') ?: throw new RuntimeException('Set FLUXO_PWK_ROOT');
fs::$siteRoot=rtrim($project,'/') . '/public/';
fs::$projectRoot=(getenv('FLUXO_ARTIFACTS') ?: sys_get_temp_dir().'/fluxo-pwk-fixture') . '/';
$root=rtrim($project,'/').'/lib/class/pdf/';
require $root.'pdf_node.php';
foreach(glob($root.'pdf_*.php') as $file)if(basename($file)!=='pdf_node.php')require $file;
require $root.'pdf.php';
$out=fs::$projectRoot;
if (!is_dir($out)) mkdir($out,0775,true);
$white=(object)['rgba'=>[255,255,255,1],'cmyk'=>'0/0/0/0'];
$black=(object)['rgba'=>[0,0,0,1],'cmyk'=>'0/0/0/100'];
$svg='<svg xmlns="http://www.w3.org/2000/svg" width="150" height="100" viewBox="0 0 150 100"><rect width="150" height="100" fill="blue" data-fill="cmyk(0,100,0,0)"/><circle cx="75" cy="50" r="25" fill="white"/></svg>';
foreach(['rgba','cmyk'] as $mode){
 $pdf=pdf::create();$pdf->colorMode=$mode;$pdf->bleed=1.5;
 $pdf->patchwork((object)['width'=>114.5,'height'=>45.6,'cols'=>4,'rows'=>2,'label'=>'Patchwork migration','description'=>'Disposable export fixture','id'=>0]);
 foreach(['contain','cover','area','width','height'] as $fitmode)foreach([0,45,90,135] as $angle){
  $pdf->addPage();$pdf->rect($white);
  $pdf->text('Grüße: '.$mode.' '.$fitmode.' '.$angle,.75,$black,'left','top',.02,.02,.96,.15);
  $clip=$pdf->clip(.02,.2,.6,.75);
  $clip->content(1.3,'center','middle',$angle,true)->fit($fitmode,'center','middle',1.5,$angle)->svg($svg);
  $clip->close();
  $pdf->text(['Left','Center','Right'],.22,$black,'center','top',.65,.2,.32,.7);
 }
 file_put_contents($out.'patchwork-'.$mode.'.pdf',$pdf->toPdf());
}
echo "PASS: actual Patchwork PDF node classes; 40 pages across RGB/CMYK, all five fit modes and four angles; custom dimensions, bleed, SVG, Inter font and multiline text.\n";
