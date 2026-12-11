<?php
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/app/bootstrap.php';
$file=ROOT.'/.env';
if(!is_file($file)) exit("Create .env from .env.example first.\n");
$key=env('ADMIN_SETUP_KEY');
if(strlen($key)<32) {
 $key=bin2hex(random_bytes(32));
 $text=file_get_contents($file);
 if(preg_match('/^ADMIN_SETUP_KEY=.*$/m',$text)) $text=preg_replace('/^ADMIN_SETUP_KEY=.*$/m','ADMIN_SETUP_KEY='.$key,$text);
 else $text.= "\nADMIN_SETUP_KEY=".$key."\n";
 if(file_put_contents($file,$text,LOCK_EX)===false) exit("The private configuration is not writable.\n");
}
$instructions="MAAN PRIVATE FIRST-ADMIN SETUP\n\nOpen ".url('/admin/setup')." after uploading the website.\n\nPrivate setup key: $key\n\nChoose your administrator email and a password of at least 14 characters.\nThe setup page disables itself when an administrator already exists.\nKeep this key private. Do not upload this instruction file to the public folder.\n";
file_put_contents(ROOT.'/storage/first-admin-setup.txt',$instructions,LOCK_EX);
echo "First-admin setup enabled. Private instructions saved to storage/first-admin-setup.txt.\n";
