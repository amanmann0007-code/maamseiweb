<?php
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__) . '/app/bootstrap.php';
if (strlen(env('ADMIN_PASSWORD')) < 14) exit("Set ADMIN_EMAIL and ADMIN_PASSWORD (at least 14 characters).\n");
$admin = query('SELECT id FROM mmsei_admins WHERE email=?',[env('ADMIN_EMAIL')])->fetch();
if (!$admin) exit("No matching administrator.\n");
query('UPDATE mmsei_admins SET password=? WHERE id=?',[password_hash(env('ADMIN_PASSWORD'),PASSWORD_DEFAULT),$admin['id']]);
echo "Password updated.\n";
