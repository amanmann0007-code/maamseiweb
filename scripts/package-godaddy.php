<?php
// Prepare the fixed-document-root layout used by primary cPanel domains.
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/app/bootstrap.php';
$destination=ROOT.'/release';if(!is_dir($destination))mkdir($destination,0700,true);
$zip=new ZipArchive();
if($zip->open($destination.'/maan-godaddy-cpanel.zip',ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true)exit("Could not create GoDaddy archive.\n");
foreach(['app','scripts','public','hosting'] as $folder){
    $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ROOT.'/'.$folder,FilesystemIterator::SKIP_DOTS));
    foreach($iterator as $file){
        if(!$file->isFile())continue;
        $relative=str_replace('\\','/',substr($file->getPathname(),strlen(ROOT)+1));
        if(str_starts_with($relative,'public/uploads/')&&!in_array(basename($relative),['.htaccess','web.config','.gitkeep']))continue;
        $target=str_starts_with($relative,'public/')?'public_html/'.substr($relative,7):'maan-private/'.$relative;
        if($relative==='public/index.php'){
            $index=file_get_contents($file->getPathname());
            $index=str_replace("require dirname(__DIR__) . '/app/bootstrap.php';","define('MMSEI_PUBLIC_ROOT',__DIR__);\nrequire dirname(__DIR__) . '/maan-private/app/bootstrap.php';",$index,$replaced);
            if($replaced!==1)exit("Unexpected front-controller layout. No valid archive created.\n");
            $zip->addFromString($target,$index);
        }else $zip->addFile($file->getPathname(),$target);
    }
}
foreach(['.htaccess','.env.example','README.md'] as $file)$zip->addFile(ROOT.'/'.$file,'maan-private/'.$file);
$zip->addFile(ROOT.'/storage/.gitkeep','maan-private/storage/.gitkeep');
$zip->addFile(ROOT.'/GODADDY-INSTALL.md','GODADDY-INSTALL.md');
$zip->close();
echo "GoDaddy cPanel archive ready: maan-godaddy-cpanel.zip (no .env or database credentials included).\n";
