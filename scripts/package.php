<?php
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/app/bootstrap.php';
$private=in_array('--private',$argv,true);
$destination=ROOT.'/release'; if(!is_dir($destination))mkdir($destination,0700,true);
$archive=$destination.($private?'/maan-website-private-hosting.zip':'/maan-website-source.zip');
$zip=new ZipArchive(); if($zip->open($archive,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true)exit("Archive could not be created.\n");
$files=['.env.example','.gitignore','.htaccess','README.md','GODADDY-INSTALL.md','router.php'];
if($private)$files[]='.env';
foreach(['app','scripts','public','tests','hosting'] as $folder){
 $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ROOT.'/'.$folder,FilesystemIterator::SKIP_DOTS));
 foreach($iterator as $file){if(!$file->isFile())continue;$relative=str_replace('\\','/',substr($file->getPathname(),strlen(ROOT)+1));if(str_starts_with($relative,'public/uploads/')&&!in_array(basename($relative),['.htaccess','web.config','.gitkeep']))continue;$files[]=$relative;}
}
foreach($files as $file)if(is_file(ROOT.'/'.$file))$zip->addFile(ROOT.'/'.$file,$file);
$zip->addEmptyDir('storage');$zip->addFile(ROOT.'/storage/.gitkeep','storage/.gitkeep');
if($private&&is_file(ROOT.'/storage/first-admin-setup.txt'))$zip->addFile(ROOT.'/storage/first-admin-setup.txt','storage/first-admin-setup.txt');
$zip->close();echo ($private?'Private hosting':'Source').' package ready: '.basename($archive)."\n";
