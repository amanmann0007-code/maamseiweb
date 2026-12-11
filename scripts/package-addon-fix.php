<?php
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/app/bootstrap.php';
if(!is_dir(ROOT.'/release'))mkdir(ROOT.'/release',0700,true);
$zip=new ZipArchive();
if($zip->open(ROOT.'/release/maan-godaddy-domain-fix.zip',ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true)exit("Could not create domain fix archive.\n");
$zip->addFile(ROOT.'/hosting/godaddy-addon.htaccess','.htaccess');
$zip->addFile(ROOT.'/hosting/GODADDY-ADDON-FIX.txt','INSTALL-FIX.txt');
$zip->close();echo "Domain-scoped GoDaddy fix ready: maan-godaddy-domain-fix.zip\n";
