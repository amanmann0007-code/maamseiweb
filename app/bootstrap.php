<?php
declare(strict_types=1);
define('ROOT', dirname(__DIR__));
function public_root(): string { return defined('MMSEI_PUBLIC_ROOT') ? MMSEI_PUBLIC_ROOT : ROOT.'/public'; }
function env_file_values(): array {
    static $vars;
    if ($vars !== null) return $vars;
    $vars = [];
    $envFile = getenv('MMSEI_ENV_FILE') ?: ROOT . '/.env';
    if (!is_file($envFile)) return $vars;
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        if ($key === '') continue;
        if ((str_starts_with($value, '"') && str_ends_with($value, '"')) || (str_starts_with($value, "'") && str_ends_with($value, "'"))) {
            $value = substr($value, 1, -1);
        }
        $vars[$key] = $value;
    }
    return $vars;
}
function env(string $key, string $default = ''): string {
    $process = getenv($key);
    if ($process !== false && $process !== '') return (string)$process;
    $vars = env_file_values();
    return array_key_exists($key, $vars) ? (string)$vars[$key] : $default;
}
date_default_timezone_set(env('APP_TIMEZONE') ?: 'Asia/Kolkata');
function e($value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function slug(string $value): string { return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($value)), '-'); }
function base_url(): string {
    $default=env('APP_ENV')==='production' ? 'https://maanmsei.com' : 'http://127.0.0.1:8080';
    $configured=rtrim(env('APP_URL', $default), '/');
    $host=strtolower((string)parse_url($configured, PHP_URL_HOST));
    if(in_array($host,['maanmsei.com','www.maanmsei.com'],true)) return 'https://maanmsei.com';
    return $configured;
}
function url(string $path = ''): string { return base_url() . '/' . ltrim($path, '/'); }
function email_contact_link(string $email, string $class = '', bool $withIcon = false): string {
    $classes = trim('email-contact ' . $class);
    // Keep the address out of source HTML so Cloudflare Email Address Obfuscation
    // does not replace mailto links with crawlable /cdn-cgi/l/email-protection URLs.
    return '<a class="' . e($classes) . '" href="/contact" data-email="' . e(base64_encode($email)) . '">' . ($withIcon ? '<i class="fa fa-envelope" aria-hidden="true"></i>' : '') . '<span data-email-text>Email MAAN</span></a>';
}
function redirect(string $path): never { header('Location: ' . $path, true, 303); exit; }
function db(): PDO {
    static $pdo;
    if ($pdo) return $pdo;
    if (env('DB_DRIVER') === 'sqlite') {
        $pdo = new PDO('sqlite:' . ROOT . '/storage/' . (env('SQLITE_FILE', 'preview.sqlite')));
        $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA busy_timeout=5000');
    } else {
        if(!in_array('mysql',PDO::getAvailableDrivers(),true)) throw new RuntimeException('The PHP pdo_mysql extension is not enabled.');
        foreach(['DB_HOST','DB_NAME','DB_USER'] as $key) if(env($key)==='') throw new RuntimeException('The private .env configuration is missing '.$key.'.');
        $options = [PDO::ATTR_TIMEOUT => 6, PDO::ATTR_EMULATE_PREPARES => false];
        if (env('DB_SSL_CA')) { $options[PDO::MYSQL_ATTR_SSL_CA] = env('DB_SSL_CA'); $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true; }
        $pdo = new PDO('mysql:host=' . env('DB_HOST') . ';port=' . env('DB_PORT', '3306') . ';dbname=' . env('DB_NAME') . ';charset=utf8mb4', env('DB_USER'), env('DB_PASSWORD'), $options);
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    require_once ROOT . '/app/schema.php';
    mmsei_ensure_schema();
    return $pdo;
}
function query(string $sql, array $args = []): PDOStatement { $stmt = db()->prepare($sql); $stmt->execute($args); return $stmt; }
function failure_reference(Throwable $error): string {
    if($error instanceof PDOException) return 'MMSEI-DB-'.(int)($error->errorInfo[1]??$error->getCode());
    if(str_contains($error->getMessage(),'session')||str_contains($error->getMessage(),'storage')) return 'MMSEI-STORAGE';
    if(str_contains($error->getMessage(),'.env')||str_contains($error->getMessage(),'pdo_mysql')) return 'MMSEI-CONFIG';
    return 'MMSEI-SERVER';
}
function setting(string $key, string $default = ''): string {
    static $settings;
    if ($settings === null) $settings = query('SELECT name,value FROM mmsei_settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    return (string)($settings[$key] ?? $default);
}
function contact_digits(): string {
    $digits=preg_replace('/\D/','',setting('phone'));
    // Local Indian numbers need the country code for click-to-call.
    if(strlen($digits)===10) $digits='91'.$digits;
    return $digits;
}
function whatsapp_url(): string { return 'https://wa.me/15557082737'; }
function whatsapp_phone_key(string $phone): string {
    $digits=preg_replace('/\D/','',$phone);
    return strlen($digits)===10 ? '91'.$digits : $digits;
}
function google_profile_url(): string {
    $value=setting('google_profile_url'); $parts=parse_url($value);
    return ($parts['scheme']??'')==='https' && in_array(strtolower($parts['host']??''),['share.google','www.google.com','maps.google.com','maps.app.goo.gl','g.page'],true) ? $value : '';
}
function social_profiles(): array {
    return [
        ['name'=>'Facebook','url'=>'https://www.facebook.com/profile.php?id=61597133142580','icon'=>'facebook'],
        ['name'=>'LinkedIn','url'=>'https://www.linkedin.com/company/maan-multi-skill-education-institute/','icon'=>'linkedin'],
        ['name'=>'Instagram','url'=>'https://www.instagram.com/maanmsei/','icon'=>'instagram'],
        ['name'=>'YouTube','url'=>'https://www.youtube.com/@MAANMULTISKILLEDUCATIONINSTITU','icon'=>'youtube'],
    ];
}
function maps_directions_url(): string { return 'https://www.google.com/maps/dir/?api=1&destination='.rawurlencode('MAAN MULTI SKILL EDUCATION INSTITUTE, '.(trim(setting('address'))?:'Near Baba Gola Park, Masanda Patti, Banga, Punjab 144505')); }
function maps_embed_url(): string { return 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d13653.021402199169!2d75.98115585000001!3d31.185932499999996!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x391a935e71841669%3A0x578f063ff7d1288e!2sMAAN%20MULTI%20SKILL%20EDUCATION%20INSTITUTE!5e0!3m2!1sen!2sin!4v1797581339667!5m2!1sen!2sin'; }
function csrf(): string { return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">'; }
function verify_csrf(): void {
    if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) { http_response_code(403); exit('Your session expired. Reload this page and try again.'); }
}
function is_admin(): bool { return !empty($_SESSION['admin_id']) && time() - ($_SESSION['last_active'] ?? 0) < 7200; }
function require_admin(): void { if (!is_admin()) { unset($_SESSION['admin_id']); redirect('/admin/login'); } $_SESSION['last_active'] = time(); }
function flash(string $message = ''): string { if ($message !== '') { $_SESSION['flash'] = $message; return ''; } $message = $_SESSION['flash'] ?? ''; unset($_SESSION['flash']); return $message; }
function excerpt(string $html, int $length = 155): string { $html=preg_replace('~</(p|h[1-6]|li|blockquote|div)>~i','$0 ',$html); $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8'))); return mb_strimwidth($text, 0, $length, '…', 'UTF-8'); }
function safe_html(string $html): string {
    // Rebuild a strict allowlist rather than trying to remove dangerous attributes.
    $doc = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8"><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
    libxml_clear_errors(); libxml_use_internal_errors($previous);
    $render = function (DOMNode $node) use (&$render): string {
        if ($node instanceof DOMText) return e($node->textContent);
        if (!($node instanceof DOMElement)) return '';
        $tag = strtolower($node->tagName);
        if (in_array($tag, ['script','style','iframe','object','embed','svg','math','form','input','button','textarea','template'])) return '';
        $inside = ''; foreach ($node->childNodes as $child) $inside .= $render($child);
        if (!in_array($tag, ['p','h2','h3','h4','ul','ol','li','strong','b','em','i','blockquote','a','img','br','hr','pre','code','figure','figcaption'])) return $inside;
        $attrs = '';
        if ($tag === 'a') {
            $href = trim($node->getAttribute('href'));
            if (preg_match('~^(https?://|/(?!/)|mailto:)~i', $href)) $attrs = ' href="' . e($href) . '" rel="noopener"';
        }
        if ($tag === 'img') {
            $src = $node->getAttribute('src');
            if (!preg_match('~^/uploads/[a-f0-9]+\.(jpg|png|webp)$~', $src)) return '';
            if (!is_file(public_root() . $src)) return '';
            $attrs = ' src="' . e($src) . '" alt="' . e($node->getAttribute('alt')) . '" loading="lazy" decoding="async"';
        }
        return '<' . $tag . $attrs . '>' . (in_array($tag, ['img','br','hr']) ? '' : $inside . '</' . $tag . '>');
    };
    $result = ''; foreach ($doc->documentElement->childNodes as $child) $result .= $render($child); return $result;
}
function schema(array $value): string { return '<script type="application/ld+json">' . json_encode($value, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . '</script>'; }
function course_list(): array { return query('SELECT * FROM mmsei_courses WHERE visible=1 ORDER BY sort_order,id')->fetchAll(); }
function published_posts(int $limit = 100): array { return query('SELECT * FROM mmsei_posts WHERE status=\'published\' AND published_at<=? ORDER BY published_at DESC LIMIT ' . (int)$limit, [date('Y-m-d H:i:s')])->fetchAll(); }
function cover_color(string $category): string { return ['Foundations'=>'blue','Office & Business'=>'green','Programming'=>'violet','Design & Creative'=>'coral','Data & AI'=>'blue','IT & Networking'=>'gold','Marketing'=>'green'][$category] ?? 'blue'; }
function icon(string $type = 'code'): string {
    $paths = ['phone'=>'<path d="M5 3h4l2 5-3 2a15 15 0 0 0 6 6l2-3 5 2v4a2 2 0 0 1-2 2C9 21 3 15 3 5a2 2 0 0 1 2-2Z"/>','mail'=>'<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 6 9 7 9-7"/>','chat'=>'<path d="M21 11.5a8.5 8.5 0 0 1-8.5 8.5 9 9 0 0 1-4-.9L3 21l1.9-5.5A8.5 8.5 0 1 1 21 11.5Z"/><path d="M8 11h8m-8 4h5"/>','pin'=>'<path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="3"/>','lock'=>'<rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 5v2"/>','code'=>'<path d="m8 8-4 4 4 4m8-8 4 4-4 4M14 5l-4 14"/>','grid'=>'<rect x="4" y="4" width="6" height="6" rx="1"/><rect x="14" y="4" width="6" height="6" rx="1"/><rect x="4" y="14" width="6" height="6" rx="1"/><rect x="14" y="14" width="6" height="6" rx="1"/>','book'=>'<path d="M12 6v14M3 4c4 0 6 0 9 2 3-2 5-2 9-2v14c-4 0-6 0-9 2-3-2-5-2-9-2z"/>','check'=>'<path d="m5 12 4 4L19 6"/>','screen'=>'<rect x="3" y="4" width="18" height="13" rx="2"/><path d="M8 21h8m-4-4v4"/>','spark'=>'<path d="m12 3 2.5 6.5L21 12l-6.5 2.5L12 21l-2.5-6.5L3 12l6.5-2.5z"/>'];
    return '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$type] ?? $paths['code']) . '</svg>';
}
function social_icon(string $type): string {
    $paths = [
        'facebook'=>'<path d="M13.5 21v-8h2.7l.4-3h-3.1V8.1c0-.9.3-1.5 1.6-1.5h1.7V3.9c-.3 0-1.3-.1-2.5-.1-2.5 0-4.2 1.5-4.2 4.3V10H7.3v3h2.8v8z"/>',
        'linkedin'=>'<path d="M5 8.5H2V21h3zM3.5 3a1.8 1.8 0 1 0 0 3.6 1.8 1.8 0 0 0 0-3.6ZM21 13.3c0-3.8-2-5.6-4.6-5.6a4 4 0 0 0-3.6 2V8.5h-3V21h3v-6.2c0-1.6.3-3.2 2.3-3.2s2 1.9 2 3.3V21h3z"/>',
        'instagram'=>'<rect x="3" y="3" width="18" height="18" rx="5" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="12" cy="12" r="4" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="17.5" cy="6.5" r=".8" fill="currentColor" stroke="none"/>',
        'youtube'=>'<path d="M22 12s0-3.3-.4-4.9a2.5 2.5 0 0 0-1.8-1.8C18.2 4.8 12 4.8 12 4.8s-6.2 0-7.8.5a2.5 2.5 0 0 0-1.8 1.8C2 8.7 2 12 2 12s0 3.3.4 4.9a2.5 2.5 0 0 0 1.8 1.8c1.6.5 7.8.5 7.8.5s6.2 0 7.8-.5a2.5 2.5 0 0 0 1.8-1.8C22 15.3 22 12 22 12Z"/><path d="m10 15.5 5-3.5-5-3.5z" fill="currentColor" stroke="none"/>',
    ];
    return '<svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">'.($paths[$type]??'').'</svg>';
}

function asset_url(string $file): string {
 return '/assets/'.$file.'?v='.(is_file(public_root().'/assets/'.$file) ? filemtime(public_root().'/assets/'.$file) : '1');
}
