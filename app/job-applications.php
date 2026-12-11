<?php
declare(strict_types=1);

const MMSEI_CV_MAX_BYTES = 5242880;

function job_application_page(array $job, array $errors = [], array $values = []): void {
    header('Cache-Control: no-store, private');
    $captcha = contact_captcha_challenge();
    $path = '/jobs/'.$job['slug'].'/apply';
    page_header('Apply for '.$job['title'].' | MAAN Institute', 'Apply for the '. $job['title'] .' role at MAAN Multi Skill Education Institute. Submit your contact details and CV.', $path, [], true); ?>
    <section class="container page-intro job-application-intro">
        <?php breadcrumbs(['Jobs'=>'/jobs',$job['title']=>'/jobs/'.$job['slug'],'Apply'=>'']); ?>
        <span class="eyebrow">YOUR NEXT STEP</span>
        <h1>Apply for <em><?=e($job['title'])?>.</em></h1>
        <p><?=e($job['summary'])?></p>
    </section>
    <section class="container section job-application-wrap">
        <form class="admin-panel job-application-form" method="post" action="<?=e($path)?>" enctype="multipart/form-data">
            <?=csrf()?>
            <input type="hidden" name="MAX_FILE_SIZE" value="<?=MMSEI_CV_MAX_BYTES?>">
            <div class="job-application-heading"><span class="eyebrow">APPLICATION FORM</span><h2>Tell us how to reach you.</h2><p>Share your contact details and attach your CV. We accept Word .doc, PDF, JPG, and PNG files up to 5 MB.</p></div>
            <?php if($errors): ?><div class="error" role="alert"><b>Please check your application.</b><ul><?php foreach($errors as $error): ?><li><?=e($error)?></li><?php endforeach; ?></ul></div><?php endif; ?>
            <div class="form-row"><label for="applicant-name">Full name<input id="applicant-name" name="name" required maxlength="120" autocomplete="name" value="<?=e($values['name']??'')?>"></label><label for="applicant-phone">Phone number<input id="applicant-phone" name="phone" type="tel" required maxlength="40" autocomplete="tel" value="<?=e($values['phone']??'')?>"></label></div>
            <label for="applicant-email">Email address<input id="applicant-email" name="email" type="email" required maxlength="190" autocomplete="email" value="<?=e($values['email']??'')?>"></label>
            <label for="applicant-cv">Upload your CV<input id="applicant-cv" name="cv" type="file" accept=".doc,.pdf,.jpg,.jpeg,.png,application/msword,application/pdf,image/jpeg,image/png" required aria-describedby="cv-help"><span class="field-help" id="cv-help">DOC, PDF, JPG, or PNG · maximum 5 MB. DOCX is not supported.</span></label>
            <div class="honeypot" aria-hidden="true"><label>Leave this blank<input name="website" tabindex="-1" autocomplete="off"></label></div>
            <div class="contact-captcha job-application-captcha"><label for="job-captcha">Quick human check <span class="captcha-question">What is <?=e($captcha['left'])?> + <?=e($captcha['right'])?>?</span></label><input type="hidden" name="captcha_id" value="<?=e($captcha['id'])?>"><input id="job-captcha" name="captcha_answer" type="text" inputmode="numeric" pattern="[0-9]{1,2}" maxlength="2" required autocomplete="off" aria-describedby="job-captcha-help" placeholder="Your answer"><small id="job-captcha-help">Enter the total to help prevent automated applications.</small></div>
            <label class="checkbox-label"><input type="checkbox" name="consent" value="1" required <?=isset($values['consent'])?'checked':''?>>I agree that MAAN may use my contact details and CV to review this application, as explained in the <a href="/privacy">privacy policy</a>.</label>
            <button class="button" type="submit">Submit application <span aria-hidden="true">↗</span></button>
            <p class="form-help">Your CV is stored in restricted site storage and can only be downloaded by an authorised administrator.</p>
        </form>
        <aside class="job-application-aside"><span class="eyebrow">APPLYING FOR</span><h2><?=e($job['title'])?></h2><p><?=e($job['location'])?> · <?=e(str_replace('_',' ',ucwords($job['employment_type'],'_')))?></p><a class="text-link" href="/jobs/<?=e($job['slug'])?>">Review role details</a></aside>
    </section>
    <?php page_footer();
}

function validate_job_cv_upload(array $file): ?string {
    $temporaryPath = $file['tmp_name'] ?? null;
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($temporaryPath) || $temporaryPath === '' || !is_uploaded_file($temporaryPath)) return 'Choose a CV file to upload.';
    if ((int)($file['size'] ?? 0) < 1 || (int)$file['size'] > MMSEI_CV_MAX_BYTES) return 'Your CV must be no larger than 5 MB.';
    $original = basename(str_replace('\\', '/', (string)($file['name'] ?? '')));
    $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
    $allowedExtensions = ['doc','pdf','jpg','jpeg','png'];
    if (!in_array($extension, $allowedExtensions, true)) return 'Upload a .doc, .pdf, .jpg, or .png file. DOCX files are not supported.';
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if ($extension === 'pdf' && ($mime !== 'application/pdf' || file_get_contents($file['tmp_name'], false, null, 0, 5) !== '%PDF-')) return 'That PDF file could not be verified. Please choose a valid PDF.';
    if (in_array($extension, ['jpg','jpeg','png'], true)) {
        $image = @getimagesize($file['tmp_name']);
        $expected = $extension === 'png' ? 'image/png' : 'image/jpeg';
        if (!$image || ($image['mime'] ?? '') !== $expected || $mime !== $expected) return 'That image file could not be verified. Please choose a valid JPG or PNG.';
    }
    if ($extension === 'doc') {
        $header = file_get_contents($file['tmp_name'], false, null, 0, 8);
        $isOle = $header === "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";
        if (!$isOle || !in_array($mime, ['application/msword','application/x-ole-storage','application/CDFV2'], true)) return 'That Word document could not be verified. Please choose a valid .doc file.';
    }
    return null;
}

function save_job_cv(array $file): array {
    $directory = ROOT.'/storage/job-applications';
    if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) throw new RuntimeException('Private CV storage could not be created.');
    if (is_link($directory) || !is_writable($directory)) throw new RuntimeException('Private CV storage is not writable.');
    $original = basename(str_replace('\\', '/', (string)$file['name']));
    $original = preg_replace('/[\x00-\x1F\x7F]/u', '', $original) ?: 'CV.'.strtolower(pathinfo($original, PATHINFO_EXTENSION));
    $original = mb_strimwidth($original, 0, 255, '', 'UTF-8');
    $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $storageName = bin2hex(random_bytes(24)).'.'.$extension;
    $destination = $directory.'/'.$storageName;
    if (!move_uploaded_file($file['tmp_name'], $destination)) throw new RuntimeException('The CV could not be saved. Please try again.');
    @chmod($destination, 0600);
    return [$storageName, $original, (string)$mime, $destination];
}

function admin_job_applications(): void {
    $items = query('SELECT * FROM mmsei_job_applications ORDER BY created_at DESC LIMIT 300')->fetchAll();
    admin_header('Job applicants','/admin/applications'); ?>
    <section class="container admin-wrap"><div class="admin-heading"><div><h1>Job applicants</h1><p>Review applicant contact details and securely download their CVs. Showing the latest 300 applications.</p></div><a class="text-link" href="/admin/jobs">Manage job openings</a></div>
    <?php if(!$items): ?><div class="empty-state"><h2>No applications yet.</h2><p>Applications submitted for published jobs will appear here.</p></div><?php else: foreach($items as $item): ?><article class="admin-panel applicant-card"><div class="admin-heading"><div><span class="eyebrow"><?=e($item['job_title'])?></span><h2><?=e($item['name'])?></h2><p>Applied <?=e($item['created_at'])?></p></div><span class="status <?=e($item['status'])?>"><?=e($item['status'])?></span></div><p class="applicant-contact"><a href="mailto:<?=e($item['email'])?>"><?=e($item['email'])?></a> · <a href="tel:<?=e(preg_replace('/[^+0-9]/','',$item['phone']))?>"><?=e($item['phone'])?></a></p><p><a class="button button-small button-outline" href="/admin/applications/cv?id=<?=(int)$item['id']?>">Download CV <span aria-hidden="true">↓</span></a></p><div class="enquiry-actions"><form class="enquiry-actions" method="post" action="/admin/applications/update"><?=csrf()?><input type="hidden" name="id" value="<?=(int)$item['id']?>"><label><span class="sr-only">Application status</span><select name="status"><?php foreach(['new','reviewing','shortlisted','rejected','hired'] as $status): ?><option value="<?=e($status)?>" <?=$status===$item['status']?'selected':''?>><?=e(ucfirst($status))?></option><?php endforeach; ?></select></label><button class="button button-small button-outline">Update status</button></form><form method="post" action="/admin/applications/delete" data-confirm="Permanently delete this application and its CV?"><?=csrf()?><input type="hidden" name="id" value="<?=(int)$item['id']?>"><button class="button button-small button-danger">Delete application</button></form></div></article><?php endforeach; endif; ?></section>
    <?php page_footer();
}

function delete_job_application(int $id): void {
    $item = query('SELECT cv_storage_name FROM mmsei_job_applications WHERE id=?', [$id])->fetch();
    if (!$item) return;
    $name = (string)$item['cv_storage_name'];
    query('DELETE FROM mmsei_job_applications WHERE id=?', [$id]);
    if (preg_match('/\A[a-f0-9]{48}\.(?:doc|pdf|jpg|jpeg|png)\z/', $name)) @unlink(ROOT.'/storage/job-applications/'.$name);
}

function download_job_cv(int $id): never {
    $item = query('SELECT cv_storage_name,cv_original_name,cv_mime FROM mmsei_job_applications WHERE id=?', [$id])->fetch();
    if (!$item || !preg_match('/\A[a-f0-9]{48}\.(?:doc|pdf|jpg|jpeg|png)\z/', $item['cv_storage_name'])) { not_found(); exit; }
    $path = ROOT.'/storage/job-applications/'.$item['cv_storage_name'];
    if (!is_file($path) || is_link($path)) { not_found(); exit; }
    $filename = preg_replace('/[^A-Za-z0-9._-]/', '_', $item['cv_original_name']) ?: 'CV.'.pathinfo($path, PATHINFO_EXTENSION);
    $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $contentTypes = ['doc'=>'application/msword','pdf'=>'application/pdf','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png'];
    header('Content-Type: '.($contentTypes[$extension]??'application/octet-stream'));
    header('Content-Disposition: attachment; filename="'.$filename.'"');
    header('Content-Length: '.filesize($path));
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}
