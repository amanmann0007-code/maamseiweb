<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
ini_set('display_errors','0');
ini_set('session.use_strict_mode','1');
$startSession=function():void {
 $sessionDirectory=ROOT.'/storage/sessions';
 if(!is_dir($sessionDirectory)&&!@mkdir($sessionDirectory,0700,true)&&!is_dir($sessionDirectory)) throw new RuntimeException('The private storage/sessions folder cannot be created. Grant the PHP account Modify/write access to storage.');
 if(!is_writable($sessionDirectory)) throw new RuntimeException('The private storage/sessions folder is not writable by PHP.');
 session_save_path($sessionDirectory);
 session_name('mmsei_session');
 session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>str_starts_with(base_url(),'https://'),'httponly'=>true,'samesite'=>'Lax']);
 if(!session_start()) throw new RuntimeException('PHP session storage could not be started.');
 if(!isset($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(32));
};
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Frame-Options: SAMEORIGIN');
$path=rawurldecode(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)?:'/');
if($path==='/cdn-cgi/l/email-protection') { header('Location: '.url('/contact'),true,301); exit; }
define('CSP_NONCE',base64_encode(random_bytes(24)));
$privatePage=str_starts_with($path,'/admin')||str_starts_with($path,'/verify-certificate')||preg_match('~^/jobs/[a-z0-9-]+/apply$~',$path)===1;
$googlePolicy=$privatePage ? '' : " 'nonce-".CSP_NONCE."' https://www.googletagmanager.com";
$googleImages=$privatePage ? '' : ' https://www.googletagmanager.com https://*.google-analytics.com';
$googleConnections=$privatePage ? '' : ' https://www.googletagmanager.com https://*.google-analytics.com https://*.google.com';
$googleFrames=$privatePage ? '' : ' https://www.googletagmanager.com https://www.google.com';
header("Content-Security-Policy: default-src 'self'; script-src 'self'{$googlePolicy}; style-src 'self' 'unsafe-inline'; font-src 'self'; img-src 'self' data:{$googleImages}; connect-src 'self'{$googleConnections}; frame-src 'self'{$googleFrames}; frame-ancestors 'self'; form-action 'self'; base-uri 'self'; object-src 'none'");
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
if(str_starts_with(base_url(),'https://')) header('Strict-Transport-Security: max-age=31536000');
if($path!=='/'&&str_ends_with($path,'/')) { header('Location: '.url(rtrim($path,'/')),true,301); exit; }
if($path==='/student-login') { header('Location: https://crm.maanmsei.com/student/login',true,301); exit; }
if($path==='/courses/dca'||$path==='/courses/adca') {
 $destination=$path==='/courses/dca'?'diploma-in-computer-applications-dca':'advanced-diploma-in-computer-applications-adca';
 header('Location: '.url('/courses/'.$destination),true,301); exit;
}
$method=$_SERVER['REQUEST_METHOD'];
require ROOT.'/app/promotions.php'; require ROOT.'/app/layout.php'; require ROOT.'/app/pages.php'; require ROOT.'/app/admin.php'; require ROOT.'/app/jobs.php'; require ROOT.'/app/job-applications.php'; require ROOT.'/app/certificates.php'; require ROOT.'/app/contact-security.php'; require ROOT.'/app/sitemap.php'; require ROOT.'/app/indexnow.php';
function rate_limit(string $kind,int $limit,int $window): bool {
 $bucket=$kind.':'.hash('sha256',$_SERVER['REMOTE_ADDR']??'unknown');
 query('DELETE FROM mmsei_attempts WHERE occurred_at<?',[time()-86400]);
 $count=(int)query('SELECT COUNT(*) FROM mmsei_attempts WHERE bucket=? AND occurred_at>?',[$bucket,time()-$window])->fetchColumn();
 if($count>=$limit) return false;
 query('INSERT INTO mmsei_attempts (bucket,occurred_at) VALUES (?,?)',[$bucket,time()]); return true;
}
function post_fields(array $keys): array { $result=[]; foreach($keys as $key) $result[$key]=trim(is_string($_POST[$key]??null)?$_POST[$key]:''); return $result; }
try {
 $startSession();
 if($path==='/robots.txt') { header('Content-Type: text/plain; charset=utf-8'); echo "User-agent: GPTBot\nAllow: /\n\nUser-agent: OAI-SearchBot\nAllow: /\n\nUser-agent: ChatGPT-User\nAllow: /\n\nUser-agent: ClaudeBot\nAllow: /\n\nUser-agent: Claude-SearchBot\nAllow: /\n\nUser-agent: PerplexityBot\nAllow: /\n\nUser-agent: *\nAllow: /\n\nSitemap: https://maanmsei.com/sitemap.xml\n"; exit; }
 if($path==='/sitemap.xml') {
  header('Content-Type: application/xml; charset=utf-8'); $entries=sitemap_entries();
  echo '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
  foreach($entries as $entry) echo '<url><loc>'.e($entry['loc']).'</loc>'.($entry['lastmod']?'<lastmod>'.date(DATE_ATOM,strtotime($entry['lastmod'])).'</lastmod>':'').'</url>';
  echo '</urlset>'; exit;
 }
 if($method==='POST') verify_csrf();
 if(handle_certificate_route($path,$method)) exit;
 if(str_starts_with($path,'/admin')) {
  header('Cache-Control: no-store'); header('X-Robots-Tag: noindex, nofollow');
  if($path==='/admin/setup') {
   $setupKey=env('ADMIN_SETUP_KEY');
   if(strlen($setupKey)<32 || (int)query('SELECT COUNT(*) FROM mmsei_admins')->fetchColumn()>0) { not_found(); exit; }
   if($method==='POST') {
    if(!rate_limit('setup',5,900)) {http_response_code(429);admin_setup('Too many attempts. Please try again in 15 minutes.');exit;}
    $input=post_fields(['setup_key','email','password','password_confirm']);
    if(!hash_equals($setupKey,$input['setup_key'])) {http_response_code(403);admin_setup('The private setup key is incorrect.');exit;}
    if(!filter_var($input['email'],FILTER_VALIDATE_EMAIL)||strlen($input['email'])>190||strlen($input['password'])<14||!hash_equals($input['password'],$input['password_confirm'])) {http_response_code(422);admin_setup('Use a valid email and matching passwords of at least 14 characters.');exit;}
    db()->beginTransaction();
    // Lock the database-specific bootstrap row so simultaneous setup requests cannot create two owners.
    query('UPDATE mmsei_settings SET value=value WHERE name=?',['email']);
    if((int)query('SELECT COUNT(*) FROM mmsei_admins')->fetchColumn()>0) {db()->rollBack();not_found();exit;}
    query('INSERT INTO mmsei_admins (email,password,created_at) VALUES (?,?,?)',[strtolower($input['email']),password_hash($input['password'],PASSWORD_DEFAULT),date('Y-m-d H:i:s')]);
    db()->commit();flash('Administrator created. Sign in with your new account.');redirect('/admin/login');
   } admin_setup(); exit;
  }
  if($path==='/admin/login') {
   if(is_admin()) redirect('/admin');
   if($method==='POST') {
    if(!rate_limit('login',8,900)) { http_response_code(429); admin_login('Too many sign-in attempts. Please try again in 15 minutes.'); exit; }
    $input=post_fields(['email','password']); $admin=query('SELECT * FROM mmsei_admins WHERE email=?',[strtolower($input['email'])])->fetch();
    if($admin && password_verify($input['password'],$admin['password'])) { session_regenerate_id(true); $_SESSION['admin_id']=$admin['id']; $_SESSION['last_active']=time(); $_SESSION['csrf']=bin2hex(random_bytes(32)); redirect('/admin'); }
    // Same message and password verification cost for unknown accounts.
    if(!$admin) password_verify($input['password'],'$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.');
    http_response_code(401); admin_login('The email or password is incorrect.'); exit;
   } admin_login(); exit;
  }
  require_admin();
  if($method==='GET'&&$path==='/admin/applications/cv') download_job_cv((int)($_GET['id']??0));
  if($method==='POST') {
   if($path==='/admin/logout') { $_SESSION=[]; session_destroy(); redirect('/admin/login'); }
   if($path==='/admin/upload') {
    header('Content-Type: application/json');
    try {
     $f=$_FILES['image']??null;
     if(!$f || $f['error']!==UPLOAD_ERR_OK || $f['size']>5*1024*1024 || !is_uploaded_file($f['tmp_name'])) throw new RuntimeException('Choose a JPEG, PNG, or WebP image under 5 MB.');
     $mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']); $info=getimagesize($f['tmp_name']);
     if(!in_array($mime,['image/jpeg','image/png','image/webp'])||!$info||$info[0]*$info[1]>24000000) throw new RuntimeException('Use a valid image with fewer than 24 million pixels.');
     $image=match($mime){'image/jpeg'=>imagecreatefromjpeg($f['tmp_name']),'image/png'=>imagecreatefrompng($f['tmp_name']),'image/webp'=>imagecreatefromwebp($f['tmp_name'])};
     if(!$image) throw new RuntimeException('This image could not be read.');
     $width=min(1600,imagesx($image)); $height=max(1,(int)round(imagesy($image)*$width/imagesx($image))); $resized=imagecreatetruecolor($width,$height); imagealphablending($resized,false); imagesavealpha($resized,true); imagecopyresampled($resized,$image,0,0,0,0,$width,$height,imagesx($image),imagesy($image));
     $filename=bin2hex(random_bytes(16)).'.webp'; if(!imagewebp($resized,public_root().'/uploads/'.$filename,84)) throw new RuntimeException('Image storage is not writable. Please contact the site administrator.');
     echo json_encode(['url'=>'/uploads/'.$filename]);
    } catch(RuntimeException $ex) { http_response_code(422); echo json_encode(['error'=>$ex->getMessage()]); } exit;
   }
   if($path==='/admin/offers/save') save_offer_request();
   if($path==='/admin/offers/delete') { query('DELETE FROM mmsei_offers WHERE id=?',[(int)($_POST['id']??0)]); flash('Offer deleted.'); redirect('/admin/offers'); }
   if($path==='/admin/posts/save') {
    $p=post_fields(['title','slug','body','excerpt','seo_title','seo_description','keyword','category','author','status','published_at','cover','cover_alt']); $p['id']=(int)($_POST['id']??0); $errors=[];
    if(!$p['title']||mb_strlen($p['title'])>190) $errors[]='Enter a title of up to 190 characters.';
    $p['slug']=slug($p['slug']?:$p['title']); if(!$p['slug']||strlen($p['slug'])>190) $errors[]='Enter a valid URL slug of up to 190 characters.';
    if(strlen($p['body'])>200000) $errors[]='The article is too large. Keep it under 200 KB.';
    $p['body']=safe_html(substr($p['body'],0,200000)); if(!trim(strip_tags($p['body']))) $errors[]='Write some article content before saving.';
    foreach(['excerpt'=>500,'seo_title'=>190,'seo_description'=>320,'keyword'=>190,'category'=>80,'author'=>190,'cover_alt'=>255] as $key=>$max) if(mb_strlen($p[$key])>$max) $errors[]="The $key field is too long.";
    if(!$p['category']||!$p['author']) $errors[]='Enter a category and author.';
    if(!in_array($p['status'],['draft','published'])) $errors[]='Choose a valid publishing status.';
    $date=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$p['published_at']);
    if(!$date||$date->format('Y-m-d\TH:i')!==$p['published_at']) { $errors[]='Choose a valid publishing date.'; $p['published_at']=date('Y-m-d H:i:s'); } else $p['published_at']=$date->format('Y-m-d H:i:s');
    if($p['cover'] && (!preg_match('~^/uploads/[a-f0-9]{32}\.webp$~',$p['cover'])||!is_file(public_root().$p['cover']))) $errors[]='Choose a valid uploaded featured image.';
    if($p['cover']&&!$p['cover_alt']) $errors[]='Add a description for the featured image.';
    if(query('SELECT id FROM mmsei_posts WHERE slug=? AND id<>?',[$p['slug'],$p['id']])->fetch()) $errors[]='That URL slug is already in use.';
    if($p['id']&&!query('SELECT id FROM mmsei_posts WHERE id=?',[$p['id']])->fetch()) { not_found(); exit; }
    if($errors) { http_response_code(422); post_editor($p,$errors); exit; }
    if(!$p['excerpt']) $p['excerpt']=excerpt($p['body'],230);
    $id=$p['id']; unset($p['id']); $p['updated_at']=date('Y-m-d H:i:s');
    if($id) query('UPDATE mmsei_posts SET '.implode(',',array_map(fn($k)=>"$k=?",array_keys($p))).' WHERE id=?',[...array_values($p),$id]);
    else { $p['created_at']=$p['updated_at']; query('INSERT INTO mmsei_posts ('.implode(',',array_keys($p)).') VALUES ('.implode(',',array_fill(0,count($p),'?')).')',array_values($p)); $id=(int)db()->lastInsertId(); }
    $isLivePost=$p['status']==='published'&&$p['published_at']<=date('Y-m-d H:i:s');
    if($isLivePost) { try { indexnow_submit_urls([indexnow_site_url('/blog/'.$p['slug'])]); } catch(Throwable $indexnowError) { error_log('IndexNow notification failed: '.$indexnowError->getMessage()); } }
    flash('Post saved. '.($p['status']==='published'?($p['published_at']>date('Y-m-d H:i:s')?'It will appear at the scheduled time.':'Your article is live.'):'Your draft is private.')); redirect('/admin/posts/edit?id='.$id);
   }
   if($path==='/admin/posts/delete') { query('DELETE FROM mmsei_posts WHERE id=?',[(int)($_POST['id']??0)]); flash('Post deleted.'); redirect('/admin/posts'); }
   if($path==='/admin/jobs/save') {
    $job=post_fields(['title','slug','summary','description','location','employment_type','work_mode','salary_text','application_url','deadline','status','published_at']); $job['id']=(int)($_POST['id']??0); $errors=[];
    if(!$job['title']||mb_strlen($job['title'])>190) $errors[]='Enter a job title of up to 190 characters.';
    $job['slug']=slug($job['slug']?:$job['title']); if(!$job['slug']||strlen($job['slug'])>190) $errors[]='Enter a valid job URL slug.';
    foreach(['summary'=>500,'location'=>190,'salary_text'=>190,'application_url'=>500] as $key=>$max) if(mb_strlen($job[$key])>$max) $errors[]="The $key field is too long.";
    if(!$job['summary']||!$job['location']) $errors[]='Add a short summary and location.';
    if(!$job['description']||mb_strlen($job['description'])>30000) $errors[]='Add a job description under 30,000 characters.';
    if(!in_array($job['employment_type'],['FULL_TIME','PART_TIME','CONTRACT','TEMPORARY','INTERN','VOLUNTEER'],true)||!in_array($job['work_mode'],['On-site','Hybrid','Remote'],true)) $errors[]='Choose a valid employment type and work arrangement.';
    if($job['application_url']!==''){ $urlParts=parse_url($job['application_url']); if(($urlParts['scheme']??'')!=='https'||empty($urlParts['host'])||filter_var($job['application_url'],FILTER_VALIDATE_URL)===false) $errors[]='Application links must be valid HTTPS URLs.'; }
    if($job['deadline']!=='') { $deadline=DateTimeImmutable::createFromFormat('!Y-m-d',$job['deadline']); if(!$deadline||$deadline->format('Y-m-d')!==$job['deadline']) $errors[]='Choose a valid application deadline.'; }
    if(!in_array($job['status'],['draft','published','closed'],true)) $errors[]='Choose a valid publishing status.';
    $date=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$job['published_at']); if(!$date||$date->format('Y-m-d\TH:i')!==$job['published_at']) { $errors[]='Choose a valid publish date.'; $job['published_at']=date('Y-m-d H:i:s'); } else $job['published_at']=$date->format('Y-m-d H:i:s');
    if(query('SELECT id FROM mmsei_jobs WHERE slug=? AND id<>?',[$job['slug'],$job['id']])->fetch()) $errors[]='That job URL is already in use.';
    if($job['id']&&!query('SELECT id FROM mmsei_jobs WHERE id=?',[$job['id']])->fetch()) { not_found(); exit; }
    if($errors) { http_response_code(422); job_editor($job,$errors); exit; }
    $id=$job['id']; unset($job['id']); $job['updated_at']=date('Y-m-d H:i:s');
    if($id) query('UPDATE mmsei_jobs SET '.implode(',',array_map(fn($k)=>"$k=?",array_keys($job))).' WHERE id=?',[...array_values($job),$id]);
    else { $job['created_at']=$job['updated_at']; query('INSERT INTO mmsei_jobs ('.implode(',',array_keys($job)).') VALUES ('.implode(',',array_fill(0,count($job),'?')).')',array_values($job)); $id=(int)db()->lastInsertId(); }
    if($job['status']==='published'&&$job['published_at']<=date('Y-m-d H:i:s')) { try { indexnow_submit_urls([indexnow_site_url('/jobs/'.$job['slug'])]); } catch(Throwable $indexnowError) { error_log('IndexNow job notification failed: '.$indexnowError->getMessage()); } }
    flash($job['status']==='published'?($job['published_at']>date('Y-m-d H:i:s')?'Job saved and scheduled.':'Job published.'):($job['status']==='closed'?'Job closed and removed from the public listings.':'Job saved as a draft.')); redirect('/admin/jobs/edit?id='.$id);
   }
   if($path==='/admin/jobs/delete') { query('DELETE FROM mmsei_jobs WHERE id=?',[(int)($_POST['id']??0)]); flash('Job posting deleted.'); redirect('/admin/jobs'); }
   if($path==='/admin/applications/update') { $status=(string)($_POST['status']??''); if(in_array($status,['new','reviewing','shortlisted','rejected','hired'],true)) query('UPDATE mmsei_job_applications SET status=? WHERE id=?',[$status,(int)($_POST['id']??0)]); flash('Job application updated.'); redirect('/admin/applications'); }
   if($path==='/admin/applications/delete') { delete_job_application((int)($_POST['id']??0)); flash('Job application and CV deleted.'); redirect('/admin/applications'); }
   if($path==='/admin/courses/save') {
    $c=post_fields(['title','slug','category','level','summary','curriculum','project','benefit','icon','duration','fee']); $c['id']=(int)($_POST['id']??0); $c['visible']=isset($_POST['visible'])?1:0; $c['sort_order']=(int)($_POST['sort_order']??0); $c['slug']=slug($c['slug']?:$c['title']); $c['curriculum']=implode('|',array_filter(array_map('trim',preg_split('/\r?\n/',$c['curriculum']))));
    $error=''; foreach(['title'=>190,'slug'=>190,'category'=>80,'level'=>40,'summary'=>1000,'curriculum'=>5000,'project'=>2000,'benefit'=>2000] as $key=>$max) if(!$c[$key]||mb_strlen($c[$key])>$max) $error='Complete all course fields within the allowed length.';
    if(mb_strlen($c['fee'])>80||mb_strlen($c['duration'])>80) $error='Fee and duration must be under 80 characters.';
    if(!in_array($c['icon'],['book','screen','code','grid','spark'])) $error='Choose a valid icon.';
    if(query('SELECT id FROM mmsei_courses WHERE slug=? AND id<>?',[$c['slug'],$c['id']])->fetch()) $error='That course URL is already in use.';
    if($c['id']&&!query('SELECT id FROM mmsei_courses WHERE id=?',[$c['id']])->fetch()) {not_found();exit;}
    if($error) {http_response_code(422);course_editor($c,$error);exit;}
    $id=$c['id']; unset($c['id']); $c['updated_at']=date('Y-m-d H:i:s');
    if($id) query('UPDATE mmsei_courses SET '.implode(',',array_map(fn($k)=>"$k=?",array_keys($c))).' WHERE id=?',[...array_values($c),$id]);
    else query('INSERT INTO mmsei_courses ('.implode(',',array_keys($c)).') VALUES ('.implode(',',array_fill(0,count($c),'?')).')',array_values($c));
    flash('Course saved.'); redirect('/admin/courses');
   }
   if($path==='/admin/enquiries/update') { $status=(string)($_POST['status']??''); if(in_array($status,['new','contacted','closed'])) query('UPDATE mmsei_enquiries SET status=? WHERE id=?',[$status,(int)($_POST['id']??0)]); flash('Enquiry updated.'); redirect('/admin/enquiries'); }
   if($path==='/admin/enquiries/delete') {
    $id=(int)($_POST['id']??0);
    query('DELETE FROM mmsei_whatsapp_preferences WHERE enquiry_id=?',[$id]);
    query('DELETE FROM mmsei_enquiries WHERE id=?',[$id]); flash('Enquiry deleted.'); redirect('/admin/enquiries');
   }
   if($path==='/admin/enquiries/revoke-whatsapp') {
    $preference=query('SELECT phone_key FROM mmsei_whatsapp_preferences WHERE enquiry_id=?',[(int)($_POST['id']??0)])->fetch();
    if($preference) query("UPDATE mmsei_whatsapp_preferences SET revoked_at=? WHERE phone_key=? AND revoked_at=''",[date('Y-m-d H:i:s'),$preference['phone_key']]);
    flash('WhatsApp permissions withdrawn for this number.'); redirect('/admin/enquiries');
   }
   if($path==='/admin/settings') { $settings=post_fields(['city','address','phone','email','region','postal_code','country','google_profile_url']); if($settings['google_profile_url']!==''){ $profileParts=parse_url($settings['google_profile_url']); if(($profileParts['scheme']??'')!=='https'||!in_array(strtolower($profileParts['host']??''),['share.google','www.google.com','maps.google.com','maps.app.goo.gl','g.page'],true)){http_response_code(422);admin_settings('Enter a valid HTTPS Google Business Profile link.');exit;} } if(($settings['email']&&!filter_var($settings['email'],FILTER_VALIDATE_EMAIL))||max(array_map('strlen',$settings))>500) {http_response_code(422);admin_settings('Check your contact details and email format.');exit;} foreach($settings as $key=>$value){if(query('SELECT name FROM mmsei_settings WHERE name=?',[$key])->fetch())query('UPDATE mmsei_settings SET value=? WHERE name=?',[$value,$key]);else query('INSERT INTO mmsei_settings (name,value) VALUES (?,?)',[$key,$value]);} flash('Institute details saved.');redirect('/admin/settings'); }
   http_response_code(405); exit('Method not allowed.');
  }
  if($path==='/admin') admin_dashboard();
  elseif($path==='/admin/posts') admin_posts();
  elseif($path==='/admin/posts/new') post_editor();
  elseif($path==='/admin/posts/edit'||$path==='/admin/posts/preview') { $post=query('SELECT * FROM mmsei_posts WHERE id=?',[(int)($_GET['id']??0)])->fetch(); if(!$post) not_found(); elseif($path==='/admin/posts/preview') article_page($post,true); else post_editor($post); }
  elseif($path==='/admin/courses') admin_courses();
  elseif($path==='/admin/jobs') admin_jobs();
  elseif($path==='/admin/jobs/new') job_editor();
  elseif($path==='/admin/jobs/edit') { $job=isset($_GET['id'])?query('SELECT * FROM mmsei_jobs WHERE id=?',[(int)$_GET['id']])->fetch():null; if(isset($_GET['id'])&&!$job) not_found(); else job_editor($job); }
  elseif($path==='/admin/applications') admin_job_applications();
  elseif($path==='/admin/offers') admin_offers();
  elseif($path==='/admin/offers/new') offer_editor();
  elseif($path==='/admin/offers/edit') { $offer=isset($_GET['id'])?query('SELECT * FROM mmsei_offers WHERE id=?',[(int)$_GET['id']])->fetch():null; if(isset($_GET['id'])&&!$offer) not_found(); else offer_editor($offer); }
  elseif($path==='/admin/courses/edit') { $c=isset($_GET['id'])?query('SELECT * FROM mmsei_courses WHERE id=?',[(int)$_GET['id']])->fetch():null; if(isset($_GET['id'])&&!$c) not_found(); else course_editor($c); }
  elseif($path==='/admin/enquiries') admin_enquiries();
  elseif($path==='/admin/settings') admin_settings();
  else not_found(); exit;
 }
 if($method==='POST'&&preg_match('~^/jobs/([a-z0-9-]+)/apply$~',$path,$applicationMatch)) {
  $job=query("SELECT * FROM mmsei_jobs WHERE slug=? AND status='published' AND published_at<=? AND (deadline='' OR deadline>=?)",[$applicationMatch[1],date('Y-m-d H:i:s'),date('Y-m-d')])->fetch();
  if(!$job) { not_found(); exit; }
  $values=post_fields(['name','phone','email']); $errors=[];
  if(!empty($_POST['website'])) { flash('Your application has been received.'); redirect('/jobs/'.$job['slug'].'/apply'); }
  if(!rate_limit('job-application',8,3600)) { http_response_code(429); header('Retry-After: 3600'); job_application_page($job,['Too many applications were submitted from this connection. Please try again later.'],$values); exit; }
  if(!verify_contact_captcha($_POST['captcha_id']??null,$_POST['captcha_answer']??null)) $errors[]='Please answer the new quick maths question below. The previous answer was incorrect, missing, or expired.';
  if(!$values['name']||mb_strlen($values['name'])>120) $errors[]='Enter your name (up to 120 characters).';
  if(strlen($values['phone'])>40||!preg_match('/^[+()0-9\s.-]{5,40}$/',$values['phone'])) $errors[]='Enter a valid phone number.';
  if(!filter_var($values['email'],FILTER_VALIDATE_EMAIL)||strlen($values['email'])>190) $errors[]='Enter a valid email address.';
  if(($_POST['consent']??'')!=='1') $errors[]='Please agree to the application privacy terms.';
  $file=is_array($_FILES['cv']??null)?$_FILES['cv']:[];
  if($file) { $fileError=validate_job_cv_upload($file); if($fileError) $errors[]=$fileError; }
  else $errors[]='Choose a CV file to upload.';
  if($errors) { http_response_code(422); job_application_page($job,$errors,$values); exit; }
  $stillOpen=query("SELECT id FROM mmsei_jobs WHERE id=? AND status='published' AND published_at<=? AND (deadline='' OR deadline>=?)",[$job['id'],date('Y-m-d H:i:s'),date('Y-m-d')])->fetch();
  if(!$stillOpen) { not_found(); exit; }
  [$storageName,$originalName,$mime,$savedPath]=save_job_cv($file);
  try {
   query('INSERT INTO mmsei_job_applications (job_id,job_title,name,phone,email,cv_storage_name,cv_original_name,cv_mime,status,created_at) VALUES (?,?,?,?,?,?,?,?,?,?)',[(int)$job['id'],$job['title'],$values['name'],$values['phone'],$values['email'],$storageName,$originalName,$mime,'new',date('Y-m-d H:i:s')]);
  } catch(Throwable $saveError) { @unlink($savedPath); throw $saveError; }
  flash('Thank you, '.$values['name'].'. Your application has been submitted.'); redirect('/jobs/'.$job['slug'].'/apply');
 }
 if($method==='POST'&&$path==='/contact') {
  $input=post_fields(['name','email','phone','course','message','consent','whatsapp_service','whatsapp_marketing']); $errors=[];
  if(!empty($_POST['website'])) { http_response_code(422); contact_page(['Please submit the form again.'],$input); exit; }
  if(!rate_limit('contact-submit',20,900)) {http_response_code(429);header('Retry-After: 900');contact_page(['Too many submission attempts. Please try again in 15 minutes.'],$input);exit;}
  if(!verify_contact_captcha($_POST['captcha_id']??null,$_POST['captcha_answer']??null)) $errors[]='Please answer the new quick maths question below. The previous answer was incorrect, missing, or expired.';
  if(!$input['name']||mb_strlen($input['name'])>120) $errors[]='Enter your name (up to 120 characters).';
  if(($input['email']&&!filter_var($input['email'],FILTER_VALIDATE_EMAIL))||strlen($input['email'])>190) $errors[]='Enter a valid email address.';
  if(strlen($input['phone'])>40||!preg_match('/^[+()0-9\s.-]{5,40}$/',$input['phone'])) $errors[]='Enter a valid phone number.';
  if(mb_strlen($input['message'])<10||mb_strlen($input['message'])>3000) $errors[]='Write a message between 10 and 3,000 characters.';
  if($input['consent']!=='1') $errors[]='Please agree to the enquiry privacy terms.';
  if($input['course']!=='Help me choose'&&!query('SELECT id FROM mmsei_courses WHERE title=? AND visible=1',[$input['course']])->fetch()) $errors[]='Choose a current course or Help me choose.';
  if($errors) {http_response_code(422);contact_page($errors,$input);exit;}
  if(!rate_limit('enquiry',5,3600)) {http_response_code(429);contact_page(['Too many enquiries were sent from this connection. Please try again later.'],$input);exit;}
  $created=date('Y-m-d H:i:s');
  db()->beginTransaction();
  try {
   query('INSERT INTO mmsei_enquiries (name,email,phone,course,message,created_at) VALUES (?,?,?,?,?,?)',[$input['name'],$input['email'],$input['phone'],$input['course'],$input['message'],$created]);
   $enquiryId=db()->lastInsertId();
   query('INSERT INTO mmsei_whatsapp_preferences (enquiry_id,phone_key,service_opt_in,marketing_opt_in,consented_at,notice_version) VALUES (?,?,?,?,?,?)',[$enquiryId,whatsapp_phone_key($input['phone']),(int)($input['whatsapp_service']==='1'),(int)($input['whatsapp_marketing']==='1'),$created,'whatsapp-consent-v1']);
   db()->commit();
  } catch(Throwable $error) {
   if(db()->inTransaction()) db()->rollBack();
   throw $error;
  }
  flash('Thank you, '.$input['name'].'. Your enquiry has been received by the institute.'); redirect('/contact');
 }
 if(!in_array($method,['GET','HEAD'])) {http_response_code(405);exit('Method not allowed.');}
 match($path){'/'=>home_page(),'/courses'=>courses_page(),'/about'=>about_page(),'/blog'=>blog_page(),'/faq'=>faq_page(),'/jobs'=>jobs_page(),'/contact'=>contact_page(),'/privacy'=>privacy_page(),default=>(function()use($path){
  if(preg_match('~^/courses/([a-z0-9-]+)$~',$path,$m)) {$c=query('SELECT * FROM mmsei_courses WHERE slug=? AND visible=1',[$m[1]])->fetch();$c?course_page($c):not_found();}
  elseif(preg_match('~^/blog/([a-z0-9-]+)$~',$path,$m)) {$p=query("SELECT * FROM mmsei_posts WHERE slug=? AND status='published' AND published_at<=?",[$m[1],date('Y-m-d H:i:s')])->fetch();$p?article_page($p):not_found();}
  elseif(preg_match('~^/jobs/([a-z0-9-]+)/apply$~',$path,$m)) {$job=query("SELECT * FROM mmsei_jobs WHERE slug=? AND status='published' AND published_at<=? AND (deadline='' OR deadline>=?)",[$m[1],date('Y-m-d H:i:s'),date('Y-m-d')])->fetch();$job?job_application_page($job):not_found();}
  elseif(preg_match('~^/jobs/([a-z0-9-]+)$~',$path,$m)) {$job=query("SELECT * FROM mmsei_jobs WHERE slug=? AND status='published' AND published_at<=? AND (deadline='' OR deadline>=?)",[$m[1],date('Y-m-d H:i:s'),date('Y-m-d')])->fetch();$job?job_page($job):not_found();}
  else not_found();
 })()};
} catch(Throwable $error) {
 $reference=failure_reference($error);
 $log=date(DATE_ATOM).' '.$reference.' MMSEI request failure: '.get_class($error).' '.str_replace(["\r","\n"],' ',$error->getMessage());
 error_log($log);
 // Private diagnostics: no SQL credentials or stack traces are returned to visitors.
 if(is_dir(ROOT.'/storage')&&is_writable(ROOT.'/storage')) @file_put_contents(ROOT.'/storage/hosting-error.log',$log."\n",FILE_APPEND|LOCK_EX);
 http_response_code(503); header('Retry-After: 300'); header('Content-Type: text/html; charset=utf-8');
 echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Temporarily unavailable | MAAN</title><body style="font:18px/1.7 system-ui;max-width:680px;margin:12vh auto;padding:25px"><h1>We’ll be back shortly.</h1><p>MAAN is temporarily unavailable. Please try again in a few minutes.</p><p style="font-size:14px;color:#657084">Reference: '.e($reference).'</p></body></html>';
}
