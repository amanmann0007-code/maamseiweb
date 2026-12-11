<?php
if(PHP_SAPI!=='cli')exit;
$root=dirname(__DIR__).'/public/assets/';
foreach(['logo'=>['png',220],'learning'=>['jpg',1250]] as $name=>[$extension,$max]){
 $source=$extension==='png'?imagecreatefrompng($root.$name.'.'.$extension):imagecreatefromjpeg($root.$name.'.'.$extension);
 $width=min($max,imagesx($source));$height=(int)round(imagesy($source)*$width/imagesx($source));$output=imagecreatetruecolor($width,$height);imagecopyresampled($output,$source,0,0,0,0,$width,$height,imagesx($source),imagesy($source));imagewebp($output,$root.$name.'.webp',85);echo "$name.webp generated\n";
}
