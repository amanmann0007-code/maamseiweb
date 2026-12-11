<?php
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__) . '/app/bootstrap.php';
$email = env('ADMIN_EMAIL'); $password = env('ADMIN_PASSWORD');
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 14) { fwrite(STDERR, "Set ADMIN_EMAIL and ADMIN_PASSWORD (at least 14 characters) as process environment variables.\n"); exit(1); }
if (query('SELECT id FROM mmsei_admins WHERE email=?', [$email])->fetch()) { fwrite(STDERR,"This administrator already exists. Use the password reset script.\n"); exit(1); }
query('INSERT INTO mmsei_admins (email,password,created_at) VALUES (?,?,?)', [$email,password_hash($password,PASSWORD_DEFAULT),date('Y-m-d H:i:s')]);
echo "Administrator created.\n";
