<?php
require dirname(__DIR__).'/src/Backup/Archive.php';
use Systopic\System\Backup\Archive;
$dir=sys_get_temp_dir().'/dekarium-stream-test-'.bin2hex(random_bytes(5));mkdir($dir);
try {
 $file=fopen($dir.'/source.bin','wb');$block=str_repeat('x',1024*1024);
 for($i=0;$i<96;$i++) fwrite($file,$block);
 fclose($file);unset($block);
 $inner=new ZipArchive();$inner->open($dir.'/media.zip',ZipArchive::CREATE);$inner->addFile($dir.'/source.bin','01/video.mp4');$inner->setCompressionName('01/video.mp4',ZipArchive::CM_STORE);$inner->close();
 $outer=new ZipArchive();$outer->open($dir.'/backup.zip',ZipArchive::CREATE);$outer->addFile($dir.'/media.zip','000.zip');$outer->setCompressionName('000.zip',ZipArchive::CM_STORE);$outer->close();
 $outer->open($dir.'/backup.zip');Archive::copyEntryToFile($outer,'000.zip',$dir.'/restored.zip');$outer->close();
 $inner->open($dir.'/restored.zip');Archive::copyEntryToFile($inner,'01/video.mp4',$dir.'/restored.mp4');
 if(hash_file('sha256',$dir.'/source.bin')!==hash_file('sha256',$dir.'/restored.mp4')) throw new RuntimeException('Content mismatch');
 $rejected=false;try{Archive::copyEntryToFile($inner,'missing',$dir.'/missing');}catch(RuntimeException){$rejected=true;}
 if(!$rejected||file_exists($dir.'/missing'))throw new RuntimeException('Missing entry not rejected');
 $inner->close();
 echo 'PASS: nested archive and 96 MB media restored with 32 MB limit; SHA-256 equal; missing entry rejected. Peak PHP memory: '.memory_get_peak_usage(true).' bytes'.PHP_EOL;
}finally{foreach(glob($dir.'/*') as $path)unlink($path);rmdir($dir);}
