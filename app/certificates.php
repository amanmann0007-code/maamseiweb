<?php
declare(strict_types=1);

function certificate_db(): PDO {
    static $connection;
    if($connection) return $connection;
    if(env('CERT_DB_DRIVER')==='sqlite' && env('APP_ENV')==='local') {
        $file=env('CERT_SQLITE_FILE','certificate-test.sqlite');
        if(!in_array($file,['certificate-test.sqlite','certificate-preview.sqlite'],true)) throw new RuntimeException('Invalid local certificate fixture.');
        $connection=new PDO('sqlite:'.ROOT.'/storage/'.$file);
    } else {
        foreach(['CERT_DB_HOST','CERT_DB_NAME','CERT_DB_USER','CERT_DB_PASSWORD'] as $key) if(env($key)==='') throw new RuntimeException('Certificate database configuration is incomplete.');
        $options=[PDO::ATTR_TIMEOUT=>8,PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false];
        if(env('CERT_DB_SSL_CA')) {$options[PDO::MYSQL_ATTR_SSL_CA]=env('CERT_DB_SSL_CA');$options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT]=true;}
        $connection=new PDO('mysql:host='.env('CERT_DB_HOST').';port='.env('CERT_DB_PORT','3306').';dbname='.env('CERT_DB_NAME').';charset=utf8mb4',env('CERT_DB_USER'),env('CERT_DB_PASSWORD'),$options);
    }
    $connection->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    $connection->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
    return $connection;
}
function certificate_number(string $input): ?string {
    $number=strtoupper(trim($input));
    return preg_match('/\AMMSEI-[0-9]{4}-[0-9]{6}\z/',$number) ? $number : null;
}
function find_certificate(string $number): ?array {
    $statement=certificate_db()->prepare('SELECT certificate_number,candidate_name,candidate_gender,father_name,course_name,course_start_date,course_end_date,course_completed_date,grade,issued_by_name,issued_at,signature FROM certificates WHERE certificate_number=? LIMIT 1');
    $statement->execute([$number]);
    return $statement->fetch() ?: null;
}
function certificate_date(?string $date): string {
    if(!$date || !($time=strtotime($date))) return '—';
    return date('d F Y',$time);
}
function certificate_access_token(string $number): string {
    $tokens=$_SESSION['certificate_views']??[];
    $tokens=array_filter($tokens,fn($entry)=>($entry['expires']??0)>time());
    $tokens=array_slice($tokens,-9,null,true);
    $token=bin2hex(random_bytes(24));
    $tokens[$token]=['number'=>$number,'expires'=>time()+900];
    $_SESSION['certificate_views']=$tokens;
    return $token;
}
function certificate_page(string $number='',string $error='',?array $certificate=null,string $token=''): void {
    page_header('Verify Certificate | MAAN Multi Skill Education Institute','Verify a MAAN course completion certificate using its certificate number. View, download a PDF, or print the certificate.','/verify-certificate',[],($number!==''||$error!=='')); ?>
    <section class="container page-intro verification-intro"><?php breadcrumbs(['Verify certificate'=>'']); ?><span class="eyebrow">A SKILL EARNED. A RECORD YOU CAN CHECK.</span><h1>Verify a certificate.<br><em>Confidence in every milestone.</em></h1><p>Enter the certificate number printed on your MAAN course completion certificate to check the institute’s record.</p></section>
    <section class="container section verification-section"><form class="verification-form form-card" method="post" action="/verify-certificate"><?=csrf()?><div class="verification-icon"><?=icon('check')?></div><div><h2>Check your certificate</h2><p>Format: MMSEI-YYYY-NNNNNN — four digits, followed by six digits.</p><label for="certificate-number">Certificate number</label><div class="verification-input"><input id="certificate-number" name="certificate_number" value="<?=e($number)?>" placeholder="MMSEI-2026-000001" pattern="[Mm][Mm][Ss][Ee][Ii]-[0-9]{4}-[0-9]{6}" minlength="17" maxlength="17" required autocomplete="off" spellcheck="false" aria-describedby="certificate-help"><button class="button" type="submit">Verify certificate <?=icon('check')?></button></div><small id="certificate-help">Use the complete number, including both hyphens.</small></div></form>
    <?php if($error): ?><div class="error" role="alert"><b>Verification could not be completed.</b><p><?=e($error)?></p></div><?php endif; ?>
    <?php if($certificate): ?><section class="verification-result" aria-label="Certificate verification result"><div class="verification-success" role="status"><?=icon('check')?><div><h2>Certificate record found</h2><p>Certificate <?=e($certificate['certificate_number'])?> matches the institute’s records.</p></div></div><div class="certificate-actions"><a class="button button-gold" href="/verify-certificate/document?token=<?=e($token)?>&amp;format=pdf" download="<?=e($certificate['certificate_number'])?>.pdf">Download PDF ↓</a><button class="button button-outline" type="button" id="print-certificate">Print certificate</button><p>Download and print links are available for 15 minutes. Verify again to refresh them.</p></div><iframe class="certificate-preview" id="certificate-preview" src="/verify-certificate/document?token=<?=e($token)?>" title="Verified course completion certificate for <?=e($certificate['candidate_name'])?>" referrerpolicy="no-referrer"></iframe><p class="field-help">The preview scales to your screen. Printing and PDF downloads use a landscape A4 layout.</p></section><?php endif; ?>
    <div class="verification-note"><h2>Need help with a certificate?</h2><p>If the number isn’t recognised or a detail looks incorrect, <a href="/contact">contact the institute</a> with your certificate number. Certificates are issued and managed by the institute; this page checks existing records.</p></div></section><script src="<?=e(asset_url('certificates.js'))?>" defer></script>
    <?php page_footer();
}
function certificate_qr(string $number): string {
    require_once ROOT.'/app/vendor/qr/vendor/autoload.php';
    $options=new \chillerlan\QRCode\QROptions(['outputInterface'=>\chillerlan\QRCode\Output\QRGdImagePNG::class,'outputBase64'=>true,'scale'=>5,'addQuietzone'=>true,'quietzoneSize'=>4]);
    return (new \chillerlan\QRCode\QRCode($options))->render(url('/verify-certificate?number='.rawurlencode($number)));
}
function certificate_document(array $certificate,bool $pdf=false): string {
    $qr=certificate_qr($certificate['certificate_number']);
    $logo='data:image/png;base64,'.base64_encode(file_get_contents(public_root().'/assets/logo.png'));
    $css=file_get_contents(public_root().'/assets/certificate-document.css');
    if($pdf) $css.=' .certificate-sheet{position:fixed;left:0;top:0}.certificate-canvas{height:0!important;overflow:visible}';
    ob_start(); require ROOT.'/app/certificate-template.php'; return ob_get_clean();
}
function handle_certificate_route(string $path,string $method): bool {
    if(!in_array($path,['/verify-certificate','/verify-certificate/document'],true)) return false;
    header('Cache-Control: no-store, private');
    header('Referrer-Policy: no-referrer');
    if(!in_array($method,['GET','HEAD','POST'],true)) {http_response_code(405);return true;}
    if($path==='/verify-certificate/document') {
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        $token=is_string($_GET['token']??null)?$_GET['token']:'';
        $access=$_SESSION['certificate_views'][$token]??null;
        if(!$access||$access['expires']<time()) {http_response_code(410);header('Content-Type: text/plain; charset=utf-8');echo 'This preview has expired. Verify the certificate again to download or print it.';return true;}
        try {
            $certificate=find_certificate($access['number']);
            if(!$certificate) {http_response_code(404);echo 'Certificate record no longer available. Please verify again.';return true;}
            $pdf=($_GET['format']??'')==='pdf';
            $html=certificate_document($certificate,$pdf);
            if(!$pdf) {header('Content-Type: text/html; charset=utf-8');echo $html;return true;}
            require_once ROOT.'/app/vendor/dompdf/autoload.inc.php';
            $cache=ROOT.'/storage/certificate-renderer';
            if(!is_dir($cache)&&!mkdir($cache,0700,true)) throw new RuntimeException('Certificate renderer storage is unavailable.');
            $options=new \Dompdf\Options(['isRemoteEnabled'=>false,'isPhpEnabled'=>false,'isJavascriptEnabled'=>false,'chroot'=>ROOT.'/public/assets','tempDir'=>$cache,'fontCache'=>$cache,'defaultFont'=>'DejaVu Sans']);
            $renderer=new \Dompdf\Dompdf($options);$renderer->setPaper('A4','landscape');$renderer->loadHtml($html,'UTF-8');$renderer->render();
            $binary=$renderer->output();header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="'.$certificate['certificate_number'].'.pdf"');header('Content-Length: '.strlen($binary));echo $binary;
        } catch(Throwable $error) {error_log('MMSEI certificate document: '.$error->getMessage());http_response_code(503);header('Content-Type: text/plain; charset=utf-8');echo 'The certificate document is temporarily unavailable. Please try again shortly.';}
        return true;
    }
    $raw=$method==='POST'?($_POST['certificate_number']??''):($_GET['number']??'');
    $input=is_string($raw)?substr(trim($raw),0,100):'';
    if($method!=='POST'&&$input==='') {certificate_page();return true;}
    header('X-Robots-Tag: noindex, nofollow, noarchive');
    $number=certificate_number($input);
    if(!$number) {http_response_code(422);certificate_page($input,'Enter a number in the format MMSEI-2026-000001.');return true;}
    if(!rate_limit('certificate-lookup',20,900)) {http_response_code(429);header('Retry-After: 900');certificate_page($number,'Too many verification attempts. Please try again in 15 minutes.');return true;}
    try {
        $certificate=find_certificate($number);
        if(!$certificate) {http_response_code(404);certificate_page($number,'No certificate was found with that number. Check the number or contact the institute.');return true;}
        certificate_page($number,'',$certificate,certificate_access_token($number));
    } catch(Throwable $error) {error_log('MMSEI certificate lookup: '.$error->getMessage());http_response_code(503);header('Retry-After: 300');certificate_page($number,'The verification service is temporarily unavailable. Please try again shortly.');}
    return true;
}
