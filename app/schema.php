<?php
declare(strict_types=1);

function mmsei_ensure_schema(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    if (env('DB_DRIVER') === 'sqlite') {
        $n = (int)query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name LIKE 'mmsei_%'")->fetchColumn();
    } else {
        $n = (int)query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME LIKE 'mmsei_%'")->fetchColumn();
    }
    // Keep feature tables current for databases created by earlier releases.
    mmsei_ensure_jobs_table();
    mmsei_ensure_job_applications_table();
    mmsei_ensure_offers_table();
    if ($n < 6) mmsei_install_schema();
    // Migrate the previously configured Google Business Profile URL to the
    // current listing, while preserving any custom URL saved by an admin.
    query('UPDATE mmsei_settings SET value=? WHERE name=? AND value IN (?,?)', [
        'https://share.google/6iZ7FAHZSa6CjwYcz',
        'google_profile_url',
        '',
        'https://share.google/8184Dcvg7KukVmYRI',
    ]);
}

function mmsei_install_schema(): void {
    $sqlite = env('DB_DRIVER') === 'sqlite';
    $id = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT AUTO_INCREMENT PRIMARY KEY';
    $suffix = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $tables = [
        'admins' => "id $id, email VARCHAR(190) NOT NULL UNIQUE, password VARCHAR(255) NOT NULL, created_at VARCHAR(30) NOT NULL",
        'settings' => 'name VARCHAR(80) PRIMARY KEY, value TEXT NOT NULL',
        'courses' => "id $id, slug VARCHAR(190) NOT NULL UNIQUE, title VARCHAR(190) NOT NULL, category VARCHAR(80) NOT NULL, level VARCHAR(40) NOT NULL, summary TEXT NOT NULL, curriculum TEXT NOT NULL, project TEXT NOT NULL, benefit TEXT NOT NULL, icon VARCHAR(20) NOT NULL, duration VARCHAR(80) NOT NULL DEFAULT '', fee VARCHAR(80) NOT NULL DEFAULT '', visible INT NOT NULL DEFAULT 1, sort_order INT NOT NULL DEFAULT 0, updated_at VARCHAR(30) NOT NULL",
        'posts' => "id $id, slug VARCHAR(190) NOT NULL UNIQUE, title VARCHAR(190) NOT NULL, body TEXT NOT NULL, excerpt TEXT NOT NULL, seo_title VARCHAR(190) NOT NULL, seo_description TEXT NOT NULL, keyword VARCHAR(190) NOT NULL, category VARCHAR(80) NOT NULL, cover VARCHAR(255) NOT NULL DEFAULT '', cover_alt VARCHAR(255) NOT NULL DEFAULT '', author VARCHAR(190) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'draft', published_at VARCHAR(30) NOT NULL, created_at VARCHAR(30) NOT NULL, updated_at VARCHAR(30) NOT NULL",
        'enquiries' => "id $id, name VARCHAR(120) NOT NULL, email VARCHAR(190) NOT NULL, phone VARCHAR(40) NOT NULL, course VARCHAR(190) NOT NULL, message TEXT NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'new', created_at VARCHAR(30) NOT NULL",
        'attempts' => "id $id, bucket VARCHAR(100) NOT NULL, occurred_at INT NOT NULL",
    ];
    foreach ($tables as $table => $columns) {
        db()->exec("CREATE TABLE IF NOT EXISTS mmsei_$table ($columns)$suffix");
    }
    mmsei_ensure_jobs_table();
    mmsei_ensure_job_applications_table();
    mmsei_ensure_offers_table();
    if (!(int)query('SELECT COUNT(*) FROM mmsei_courses')->fetchColumn()) {
        foreach (require ROOT . '/app/catalogue.php' as $i => $c) {
            query('INSERT INTO mmsei_courses (slug,title,category,level,summary,curriculum,project,benefit,icon,sort_order,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [slug($c[0]), $c[0], $c[1], $c[2], $c[3], $c[4], $c[5], $c[6], $c[7], $i, date('Y-m-d H:i:s')]);
        }
    }
    foreach (['city'=>'INSTITUTE_CITY','address'=>'INSTITUTE_ADDRESS','phone'=>'INSTITUTE_PHONE','email'=>'INSTITUTE_EMAIL','region'=>'INSTITUTE_REGION','postal_code'=>'INSTITUTE_POSTAL_CODE','country'=>'INSTITUTE_COUNTRY','google_profile_url'=>'GOOGLE_BUSINESS_PROFILE_URL'] as $key => $name) {
        if (!query('SELECT name FROM mmsei_settings WHERE name=?', [$key])->fetch()) {
            query('INSERT INTO mmsei_settings (name,value) VALUES (?,?)', [$key, env($name)]);
        }
    }
}

function mmsei_ensure_jobs_table(): void {
    $sqlite = env('DB_DRIVER') === 'sqlite';
    $id = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT AUTO_INCREMENT PRIMARY KEY';
    $suffix = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    db()->exec("CREATE TABLE IF NOT EXISTS mmsei_jobs (id $id, slug VARCHAR(190) NOT NULL UNIQUE, title VARCHAR(190) NOT NULL, summary TEXT NOT NULL, description TEXT NOT NULL, location VARCHAR(190) NOT NULL, employment_type VARCHAR(30) NOT NULL, work_mode VARCHAR(20) NOT NULL, salary_text VARCHAR(190) NOT NULL DEFAULT '', application_url VARCHAR(500) NOT NULL DEFAULT '', deadline VARCHAR(10) NOT NULL DEFAULT '', status VARCHAR(20) NOT NULL DEFAULT 'draft', published_at VARCHAR(30) NOT NULL, created_at VARCHAR(30) NOT NULL, updated_at VARCHAR(30) NOT NULL)$suffix");
}

function mmsei_ensure_job_applications_table(): void {
    $sqlite = env('DB_DRIVER') === 'sqlite';
    $id = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT AUTO_INCREMENT PRIMARY KEY';
    $suffix = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    db()->exec("CREATE TABLE IF NOT EXISTS mmsei_job_applications (id $id, job_id INT NOT NULL, job_title VARCHAR(190) NOT NULL, name VARCHAR(120) NOT NULL, phone VARCHAR(40) NOT NULL, email VARCHAR(190) NOT NULL, cv_storage_name VARCHAR(80) NOT NULL, cv_original_name VARCHAR(255) NOT NULL, cv_mime VARCHAR(100) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'new', created_at VARCHAR(30) NOT NULL)$suffix");
}

function mmsei_ensure_offers_table(): void {
    $sqlite = env('DB_DRIVER') === 'sqlite';
    $id = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT AUTO_INCREMENT PRIMARY KEY';
    $suffix = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    if ($sqlite) {
        $exists = (int)query("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='mmsei_offers'")->fetchColumn() > 0;
    } else {
        $exists = (int)query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='mmsei_offers'")->fetchColumn() > 0;
    }
    db()->exec("CREATE TABLE IF NOT EXISTS mmsei_offers (id $id, badge VARCHAR(80) NOT NULL, title VARCHAR(190) NOT NULL, message TEXT NOT NULL, button_label VARCHAR(80) NOT NULL, active INT NOT NULL DEFAULT 1, popup_enabled INT NOT NULL DEFAULT 1, starts_at VARCHAR(30) NOT NULL, ends_at VARCHAR(30) NOT NULL, created_at VARCHAR(30) NOT NULL, updated_at VARCHAR(30) NOT NULL)$suffix");
    if (!$exists) {
        $now = new DateTimeImmutable('now');
        query('INSERT INTO mmsei_offers (badge,title,message,button_label,active,popup_enabled,starts_at,ends_at,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)', ['FIRST 50 CUSTOMERS','50% off your enrolment','Get 50% off when you are among our first 50 customers. Enrol now and ask our team how to claim this limited offer.','Enrol now',1,1,$now->format('Y-m-d H:i:s'),$now->modify('+14 days')->format('Y-m-d H:i:s'),$now->format('Y-m-d H:i:s'),$now->format('Y-m-d H:i:s')]);
    }
}
