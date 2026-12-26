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
    mmsei_ensure_whatsapp_preferences_table();
    mmsei_update_institute_address();
    mmsei_update_dca_adca_article();
    // Migrate the previously configured Google Business Profile URL to the
    // current listing, while preserving any custom URL saved by an admin.
    query('UPDATE mmsei_settings SET value=? WHERE name=? AND value IN (?,?)', [
        'https://share.google/6iZ7FAHZSa6CjwYcz',
        'google_profile_url',
        '',
        'https://share.google/8184Dcvg7KukVmYRI',
    ]);
}

function mmsei_ensure_whatsapp_preferences_table(): void {
    $suffix=env('DB_DRIVER')==='sqlite' ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    db()->exec("CREATE TABLE IF NOT EXISTS mmsei_whatsapp_preferences (enquiry_id INT PRIMARY KEY, phone_key VARCHAR(40) NOT NULL, service_opt_in INT NOT NULL DEFAULT 0, marketing_opt_in INT NOT NULL DEFAULT 0, consented_at VARCHAR(30) NOT NULL, notice_version VARCHAR(40) NOT NULL, revoked_at VARCHAR(30) NOT NULL DEFAULT '')".$suffix);
}

// Apply the requested street-address update once. Admin edits remain possible.
function mmsei_update_institute_address(): void {
    $version='institute_address_masanda_patti_v1';
    if (query('SELECT name FROM mmsei_settings WHERE name=?', [$version])->fetch()) return;
    $address='Near Baba Gola Park, Masanda Patti, Banga, Punjab 144505';
    if (query('SELECT name FROM mmsei_settings WHERE name=?', ['address'])->fetch()) {
        query('UPDATE mmsei_settings SET value=? WHERE name=?', [$address, 'address']);
    } else {
        query('INSERT INTO mmsei_settings (name,value) VALUES (?,?)', ['address', $address]);
    }
    try {
        query('INSERT INTO mmsei_settings (name,value) VALUES (?,?)', [$version, '1']);
    } catch (PDOException $error) {
        if (!query('SELECT name FROM mmsei_settings WHERE name=?', [$version])->fetch()) throw $error;
    }
}

// Repair the previously published comparison using the institute's course
// records for current fees and durations. Changes are limited to this post.
function mmsei_update_dca_adca_article(): void {
    $post = query('SELECT id,body,published_at,updated_at FROM mmsei_posts WHERE slug=?', ['dca-adca-course-in-banga'])->fetch();
    if (!$post) return;
    $body = preg_replace_callback(
        '~href=(["\'])(?:https?://(?:www\.)?maanmsei\.com)?/courses/(dca|adca)\1~i',
        function ($m) {
            $slug = strtolower($m[2]) === 'dca'
                ? 'diploma-in-computer-applications-dca'
                : 'advanced-diploma-in-computer-applications-adca';
            return 'href='.$m[1].'/courses/'.$slug.$m[1];
        },
        $post['body']
    );
    $body = preg_replace('~<p\\b[^>]*>\\s*(?:<em\\b[^>]*>)?\\s*Last updated:\\s*18 December 2026\\s*(?:</em>)?\\s*</p>~iu', '', $body);
    $body = str_replace(
        [
            'DCA commonly takes about 6 months, though some institutes offer different durations. Ask your institute for its exact schedule.',
            'Many private institutes run ADCA for around 12 months. NIELIT lists its own Advance Diploma in Computer Applications as a six-month course for graduates.',
            'At MAAN Multi Skill Education Institute, current fees are just 18,000 INR of DCA for 1 year and 20,000 INR of ADCA for 1 year. Contact us for the latest batch and fee information.',
            'DCA is the shorter, foundation-level diploma. ADCA is the longer, more advanced diploma.',
        ],
        [
            'DCA duration at MAAN: {{maan_dca_duration}}. Contact us for the current batch schedule.',
            'ADCA duration at MAAN: {{maan_adca_duration}}. Contact us for the current batch schedule.',
            'MAAN DCA fee: {{maan_dca_fee}}. ADCA fee: {{maan_adca_fee}}. DCA duration: {{maan_dca_duration}}. ADCA duration: {{maan_adca_duration}}. Contact us to confirm the current batch.',
            'DCA focuses on foundational computer applications. ADCA builds on those foundations with more advanced topics.',
        ],
        $body
    );
    // The editor may have wrapped parts of the sentences in formatting tags.
    $doc = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8"><div>'.$body.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    $xpath = new DOMXPath($doc);
    $changed = false;
    foreach ($xpath->query('//p') as $paragraph) {
        $text = preg_replace('/\s+/u', ' ', trim($paragraph->textContent));
        $replacement = null;
        if (str_starts_with($text, 'DCA commonly takes about 6 months')) {
            $replacement = 'DCA duration at MAAN: {{maan_dca_duration}}. Contact us for the current batch schedule.';
        } elseif (str_starts_with($text, 'Many private institutes run ADCA for around 12 months')) {
            $replacement = 'ADCA duration at MAAN: {{maan_adca_duration}}. Contact us for the current batch schedule.';
        } elseif (str_starts_with($text, 'At MAAN Multi Skill Education Institute, current fees') && str_contains($text, '18,000')) {
            $replacement = 'MAAN DCA fee: {{maan_dca_fee}}. ADCA fee: {{maan_adca_fee}}. DCA duration: {{maan_dca_duration}}. ADCA duration: {{maan_adca_duration}}. Contact us to confirm the current batch.';
        } elseif ($text === 'Last updated: 18 December 2026') {
            $paragraph->parentNode->removeChild($paragraph);
            $changed = true;
        }
        if ($replacement !== null) {
            while ($paragraph->firstChild) $paragraph->removeChild($paragraph->firstChild);
            $paragraph->appendChild($doc->createTextNode($replacement));
            $changed = true;
        }
    }
    foreach ($xpath->query('//tr') as $row) {
        $cells = $xpath->query('./th|./td', $row);
        if ($cells->length < 3 || trim($cells->item(0)->textContent) !== 'Duration (typical)') continue;
        foreach ([0=>'Duration at MAAN', 1=>'{{maan_dca_duration}}', 2=>'{{maan_adca_duration}}'] as $i=>$value) {
            $cell = $cells->item($i);
            while ($cell->firstChild) $cell->removeChild($cell->firstChild);
            $cell->appendChild($doc->createTextNode($value));
        }
        $changed = true;
    }
    if ($changed) {
        $body = '';
        foreach ($doc->documentElement->childNodes as $child) $body .= $doc->saveHTML($child);
    }
    if ($body !== $post['body']) {
        // Keep the original article available for recovery before updating it.
        $backupName = 'dca_adca_article_original_v1';
        if (!query('SELECT name FROM mmsei_settings WHERE name=?', [$backupName])->fetch()) {
            try {
                query('INSERT INTO mmsei_settings (name,value) VALUES (?,?)', [$backupName, $post['body']]);
            } catch (PDOException $error) {
                if (!query('SELECT name FROM mmsei_settings WHERE name=?', [$backupName])->fetch()) throw $error;
            }
        }
        $updated = max(date('Y-m-d H:i:s'), $post['published_at'], $post['updated_at']);
        query('UPDATE mmsei_posts SET body=?,updated_at=? WHERE id=?', [$body, $updated, $post['id']]);
    }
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
