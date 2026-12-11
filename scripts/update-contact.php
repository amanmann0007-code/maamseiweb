<?php
// CLI maintenance: update the shared institute contact settings.
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/app/bootstrap.php';
$phone=env('INSTITUTE_PHONE');$email=env('INSTITUTE_EMAIL');
if(!$phone||!filter_var($email,FILTER_VALIDATE_EMAIL))exit("Set INSTITUTE_PHONE and a valid INSTITUTE_EMAIL before running this script.\n");
$values=['phone'=>$phone,'email'=>$email];
foreach(['city'=>'INSTITUTE_CITY','address'=>'INSTITUTE_ADDRESS','region'=>'INSTITUTE_REGION','postal_code'=>'INSTITUTE_POSTAL_CODE','country'=>'INSTITUTE_COUNTRY','google_profile_url'=>'GOOGLE_BUSINESS_PROFILE_URL'] as $name=>$key) if(env($key)!=='') $values[$name]=env($key);
db()->beginTransaction();
foreach($values as $name=>$value){
    if(query('SELECT name FROM mmsei_settings WHERE name=?',[$name])->fetch())query('UPDATE mmsei_settings SET value=? WHERE name=?',[$value,$name]);
    else query('INSERT INTO mmsei_settings (name,value) VALUES (?,?)',[$name,$value]);
}
db()->commit();
echo "Institute contact and location settings saved.\n";
