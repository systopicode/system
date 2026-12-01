<?php
declare(strict_types=1);
require getenv('FLUXO_VENDOR_AUTOLOAD') ?: throw new RuntimeException('Set FLUXO_VENDOR_AUTOLOAD');
require dirname(__DIR__) . '/lib/class/fs/file/operator/tcpdf/fsFileOperatorTcpdf.php';
$out = getenv('FLUXO_ARTIFACTS') ?: sys_get_temp_dir() . '/fluxo-pdf-export';
if (!is_dir($out)) mkdir($out,0775,true);
$pdf = new fsFileOperatorTcpdf('P','mm','A4');
$pdf->SetTitle('Fluxo PDF regression');$pdf->SetAuthor('Fluxo fixture');
$pdf->AddPage();$pdf->setXY(10,10);$pdf->Cell(180,10,'Core text: Gruß, € & PDF');
$pdf->Rect(10,30,15,15,'F',[],[0,255,0]);
$pdf->Rect(35,30,15,15,'F',[],[100,0,0,0]);
$pdf->Rect(110,30,15,15,'F',[],[128]);
$svg='<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100" viewBox="0 0 100 100"><rect x="0" y="0" width="100" height="100" fill="#0000ff" data-fill="cmyk(0,100,0,0)"/></svg>';
$pdf->colorMode='cmyk';$pdf->ImageSVG('@'.$svg,60,30,15,15);
$pdf->colorMode='rgba';$pdf->ImageSVG('@'.$svg,85,30,15,15);
$pdf->StartTransform();$pdf->Rect(10,65,20,20,'CNZ');$pdf->Rect(0,55,45,45,'F',[],[255,0,0]);$pdf->StopTransform();
$pdf->StartTransform();$pdf->Rotate(45,65,75);$pdf->Rect(60,70,10,10,'F',[],[0,0,255]);$pdf->StopTransform();
$pdf->SetAlpha(.3);$pdf->Line(10,100,100,100,['width'=>1,'color'=>[0,0,0],'dash'=>'3,3']);$pdf->SetAlpha(1);
$pdf->AddPage();
foreach (['helvetica','helveticaB','helveticaI','helveticaBI','timesroman','courier','symbol','zapfdingbats'] as $i=>$font) {
 $pdf->SetFont($font,'',12);$pdf->setXY(10,10+$i*12);$pdf->Cell(180,10,$font==='symbol'||$font==='zapfdingbats'?'ABC123':$font.' 123');
}
file_put_contents($out.'/drawing.pdf',$pdf->Output());
$fontFile=getenv('FLUXO_TEST_TTF');
if (!$fontFile || !is_file($fontFile)) throw new RuntimeException('Set FLUXO_TEST_TTF to a test font');
$cache=$out.'/font-cache';$font=fsFileOperatorTcpdf::addFontFile($fontFile,$cache);
if ($font!==fsFileOperatorTcpdf::addFontFile($fontFile,$cache)) throw new RuntimeException('Font cache is not reused');
if (fsFileOperatorTcpdf::addFontFile($out.'/missing.ttf',$cache)!=='helvetica') throw new RuntimeException('Missing font fallback');
file_put_contents($out.'/invalid.ttf','not a font');
if (fsFileOperatorTcpdf::addFontFile($out.'/invalid.ttf',$cache)!=='helvetica') throw new RuntimeException('Invalid font fallback');
$pdf=new fsFileOperatorTcpdf('L','mm',[114.5,45.6],true,'UTF-8',false,[$out]);
$pdf->SetFont($font,'',12);$pdf->AddPage();$pdf->setXY(4,4);$pdf->Cell(106,12,'Unicode: Grüße, Καλημέρα, Привет');
$pdf->SetFont($font,'',10);$pdf->setXY(4,18);$pdf->Cell(106,10,'Imported font cache reused');
$pdf->setXY(4,32);$pdf->Cell(10,8,'Single line stays unwrapped');
file_put_contents($out.'/unicode.pdf',$pdf->Output());
$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAIAAAABCAYAAAD0In+KAAAAEUlEQVR4nGNg2PL//38GhgYAFGYEMnov0JkAAAAASUVORK5CYII=');
$pdf=new fsFileOperatorTcpdf('P','mm',[40,60]);$pdf->AddPage();$pdf->Image('@'.$png,5,5,30,15);file_put_contents($out.'/image.pdf',$pdf->Output());
echo "PASS: real PDF exports with RGB/CMYK SVG, clipping, rotation, transparency, core/Unicode fonts, cached font import, portrait/landscape and fractional page dimensions.\n";
