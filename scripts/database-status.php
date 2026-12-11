<?php
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/app/bootstrap.php';
try{$counts=[];foreach(['courses','posts','admins','enquiries'] as $table)$counts[$table]=(int)query('SELECT COUNT(*) FROM mmsei_'.$table)->fetchColumn();echo json_encode(['connected'=>true,'records'=>$counts])."\n";}catch(Throwable $e){echo "Database status unavailable.\n";exit(1);}
