<?php
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/app/bootstrap.php';
try {
 $pdo=db(); $tables=$pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
 echo json_encode(['connected'=>true,'existing_table_count'=>count($tables),'institute_tables'=>array_values(array_filter($tables,fn($t)=>str_starts_with($t,'mmsei_')))])."\n";
}catch(Throwable $e){fwrite(STDERR,'Database connection unavailable (driver code '.(string)$e->getCode().'). Check remote MySQL access, firewall, and credentials on the hosting provider.' . "\n");exit(1);}
