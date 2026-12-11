<?php
declare(strict_types=1);

function published_jobs(int $limit = 10000): array {
    $limit = max(1, min(10000, $limit));
    return query("SELECT * FROM mmsei_jobs WHERE status='published' AND published_at<=? AND (deadline='' OR deadline>=?) ORDER BY published_at DESC LIMIT $limit", [date('Y-m-d H:i:s'), date('Y-m-d')])->fetchAll();
}

function job_description_html(string $description): string {
    $paragraphs = preg_split('/\R\s*\R/u', trim($description), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $html = '';
    foreach ($paragraphs as $paragraph) $html .= '<p>'.nl2br(e(trim($paragraph)), false).'</p>';
    return $html;
}

function jobs_page(): void {
    $jobs = published_jobs();
    page_header('Jobs and Career Opportunities | MAAN Institute', 'Explore current job openings at MAAN Multi Skill Education Institute in Banga, Punjab. Review role details and find out how to apply.', '/jobs'); ?>
    <section class="container page-intro"><?php breadcrumbs(['Jobs'=>'']); ?><span class="eyebrow">WORK WITH MAAN</span><h1>Build a future<br><em>with purpose.</em></h1><p>Explore current opportunities with MAAN Multi Skill Education Institute. We share clear role details so you can decide whether a position is right for you.</p></section>
    <section class="container section"><div class="section-heading reveal"><div><span class="eyebrow">CURRENT OPPORTUNITIES</span><h2>Find your <em>next opportunity.</em></h2></div><p>New openings appear here when available.<br>Check back for future roles.</p></div>
      <?php if($jobs): ?><div class="course-grid job-grid"><?php foreach($jobs as $job): ?><article class="course-card reveal job-card"><div class="course-top"><span class="small-label"><?=e(str_replace('_',' ',ucwords($job['employment_type'],'_')))?></span><div class="course-top-title"><?=e($job['title'])?></div><span class="course-level"><?=e($job['work_mode'])?></span></div><div class="course-body"><p><?=e($job['summary'])?></p><div class="card-bottom"><span><?=e($job['location'])?></span><a href="/jobs/<?=e($job['slug'])?>">View position</a></div></div></article><?php endforeach; ?></div>
      <?php else: ?><div class="empty-state reveal"><h2>No open positions right now.</h2><p>There are no active vacancies at the moment. Please check again later or <a class="text-link" href="/contact">contact the institute</a> to share your interest.</p></div><?php endif; ?>
    </section><?php page_footer();
}

function job_page(array $job): void {
    $path='/jobs/'.$job['slug'];
    $employment=['FULL_TIME'=>'FULL_TIME','PART_TIME'=>'PART_TIME','CONTRACT'=>'CONTRACTOR','TEMPORARY'=>'TEMPORARY','INTERN'=>'INTERN','VOLUNTEER'=>'VOLUNTEER'][$job['employment_type']]??'OTHER';
    $posting=['@context'=>'https://schema.org','@type'=>'JobPosting','title'=>$job['title'],'description'=>'<p>'.e($job['summary']).'</p>'.job_description_html($job['description']),'datePosted'=>date('Y-m-d',strtotime($job['published_at'])),'employmentType'=>$employment,'hiringOrganization'=>['@type'=>'Organization','name'=>'MAAN MULTI SKILL EDUCATION INSTITUTE','sameAs'=>url(),'logo'=>url('/assets/logo.webp')],'jobLocation'=>['@type'=>'Place','address'=>['@type'=>'PostalAddress','streetAddress'=>setting('address'),'addressLocality'=>setting('city')?:'Banga','addressRegion'=>setting('region')?:'Punjab','postalCode'=>setting('postal_code')?:'144505','addressCountry'=>setting('country')?:'IN']],'url'=>url($path)];
    if($job['deadline']) $posting['validThrough']=$job['deadline'].'T23:59:59+05:30';
    page_header($job['title'].' | Careers at MAAN Institute', $job['summary'], $path, [$posting]); ?>
    <section class="container page-intro job-detail-intro"><?php breadcrumbs(['Jobs'=>'/jobs',$job['title']=>'']); ?><span class="eyebrow"><?=e(str_replace('_',' ',ucwords($job['employment_type'],'_')))?></span><h1><?=e($job['title'])?></h1><p><?=e($job['summary'])?></p><div class="job-facts"><span><?=e($job['location'])?></span><span><?=e($job['work_mode'])?></span><?php if($job['salary_text']): ?><span><?=e($job['salary_text'])?></span><?php endif; ?><?php if($job['deadline']): ?><span>Apply by <?=e(date('j M Y',strtotime($job['deadline'])))?></span><?php endif; ?></div></section>
    <section class="container section job-detail-grid"><article class="admin-panel prose job-description"><h2>About this opportunity</h2><?=job_description_html($job['description'])?></article><aside class="course-sidebar job-apply"><span class="eyebrow">INTERESTED?</span><h2>Take the next step.</h2><p>Contact MAAN to ask about this role and the application process.</p><?php if($job['application_url']): ?><a class="button" href="<?=e($job['application_url'])?>" target="_blank" rel="noopener noreferrer">Apply for this position</a><?php else: ?><a class="button" href="/contact?subject=Job%20application%3A%20<?=rawurlencode($job['title'])?>">Contact us to apply</a><?php endif; ?><a class="text-link" href="/jobs">View all opportunities</a></aside></section><?php page_footer();
}

function admin_jobs(): void {
    $jobs=query('SELECT * FROM mmsei_jobs ORDER BY updated_at DESC')->fetchAll(); admin_header('Jobs','/admin/jobs'); ?>
    <section class="container admin-wrap"><div class="admin-heading"><div><h1>Job openings</h1><p>Create and manage the opportunities shown on your public jobs page.</p></div><a class="button" href="/admin/jobs/new">Post a job</a></div><div class="admin-panel table-wrap">
    <?php if(!$jobs): ?><div class="empty-state"><h2>No jobs have been added yet.</h2><p>Create a draft, add the role details, and publish it when applications are open.</p></div><?php else: ?><table><thead><tr><th>Position</th><th>Type</th><th>Status</th><th>Updated</th><th>Actions</th></tr></thead><tbody><?php foreach($jobs as $job): $expired=$job['deadline']!==''&&$job['deadline']<date('Y-m-d'); $label=$job['status']==='closed'?'closed':($expired?'closed · deadline passed':($job['status']==='published'&&$job['published_at']>date('Y-m-d H:i:s')?'scheduled':$job['status'])); ?><tr><td><a href="/admin/jobs/edit?id=<?=$job['id']?>"><?=e($job['title'])?></a><div class="muted"><?=e($job['location'])?></div></td><td><?=e(str_replace('_',' ',ucwords($job['employment_type'],'_')))?></td><td><span class="status <?=e($job['status'])?>"><?=e($label)?></span></td><td><?=e(substr($job['updated_at'],0,16))?></td><td><?php if($job['status']==='published'&&!$expired): ?><a href="/jobs/<?=e($job['slug'])?>" target="_blank" rel="noopener">View</a> <?php endif; ?><form method="post" class="inline-form" action="/admin/jobs/delete" data-confirm="Permanently delete this job posting?"><?=csrf()?><input type="hidden" name="id" value="<?=$job['id']?>"><button>Delete</button></form></td></tr><?php endforeach; ?></tbody></table><?php endif; ?></div></section><?php page_footer();
}

function job_editor(?array $job=null, array $errors=[]): void {
    $job=$job?:['id'=>0,'title'=>'','slug'=>'','summary'=>'','description'=>'','location'=>setting('address')?:'Banga, Punjab','employment_type'=>'FULL_TIME','work_mode'=>'On-site','salary_text'=>'','application_url'=>'','deadline'=>'','status'=>'draft','published_at'=>date('Y-m-d\TH:i')];
    if(!str_contains($job['published_at'],'T')) $job['published_at']=date('Y-m-d\TH:i',strtotime($job['published_at']));
    admin_header($job['id']?'Edit job':'New job','/admin/jobs'); ?>
    <section class="container admin-wrap"><div class="admin-heading"><div><h1><?=$job['id']?'Edit job posting':'Post a job'?></h1><p>Share accurate role information and keep the application process clear.</p></div><a class="text-link" href="/admin/jobs">All jobs</a></div><?php if($errors): ?><div class="error" role="alert"><?=e(implode(' ',$errors))?></div><?php endif; ?>
    <form method="post" action="/admin/jobs/save" class="admin-panel settings-form job-editor"><?=csrf()?><input type="hidden" name="id" value="<?=e($job['id'])?>"><div class="form-row"><label>Job title<input name="title" maxlength="190" required value="<?=e($job['title'])?>" placeholder="e.g. Computer Instructor"></label><label>URL slug<input name="slug" maxlength="190" value="<?=e($job['slug'])?>" placeholder="Generated from job title"></label></div>
    <label>Short summary<textarea name="summary" rows="3" maxlength="500" required><?=e($job['summary'])?></textarea><span class="field-help">Shown on the jobs listing and search results.</span></label><label>Job description<textarea name="description" rows="12" maxlength="30000" required><?=e($job['description'])?></textarea><span class="field-help">Plain text is supported. Use clear sections for responsibilities, qualifications, and how to apply.</span></label>
    <div class="form-row"><label>Location<input name="location" maxlength="190" required value="<?=e($job['location'])?>"></label><label>Employment type<select name="employment_type"><?php foreach(['FULL_TIME'=>'Full-time','PART_TIME'=>'Part-time','CONTRACT'=>'Contract','TEMPORARY'=>'Temporary','INTERN'=>'Internship','VOLUNTEER'=>'Volunteer'] as $value=>$label): ?><option value="<?=e($value)?>" <?=$job['employment_type']===$value?'selected':''?>><?=e($label)?></option><?php endforeach; ?></select></label></div>
    <div class="form-row"><label>Work arrangement<select name="work_mode"><?php foreach(['On-site','Hybrid','Remote'] as $mode): ?><option <?=$job['work_mode']===$mode?'selected':''?>><?=e($mode)?></option><?php endforeach; ?></select></label><label>Pay or salary information (optional)<input name="salary_text" maxlength="190" value="<?=e($job['salary_text'])?>" placeholder="e.g. Based on experience"></label></div>
    <div class="form-row"><label>Application link (optional)<input type="url" name="application_url" maxlength="500" value="<?=e($job['application_url'])?>" placeholder="https://..."><span class="field-help">Leave blank to direct applicants to the institute contact form.</span></label><label>Application deadline (optional)<input type="date" name="deadline" value="<?=e($job['deadline'])?>"></label></div>
    <div class="form-row"><label>Status<select name="status"><option value="draft" <?=$job['status']==='draft'?'selected':''?>>Draft</option><option value="published" <?=$job['status']==='published'?'selected':''?>>Published / scheduled</option><option value="closed" <?=$job['status']==='closed'?'selected':''?>>Closed · remove from public page</option></select></label><label>Publish date and time<input type="datetime-local" name="published_at" value="<?=e($job['published_at'])?>" required></label></div><button class="button">Save job</button></form></section><?php page_footer();
}
