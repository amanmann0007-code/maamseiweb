<?php
declare(strict_types=1);

function active_offer(): ?array {
    static $loaded = false;
    static $offer = null;
    if ($loaded) return $offer;
    $loaded = true;
    $now = date('Y-m-d H:i:s');
    $offer = query("SELECT * FROM mmsei_offers WHERE active=1 AND starts_at<=? AND ends_at>=? ORDER BY starts_at DESC,id DESC LIMIT 1", [$now, $now])->fetch() ?: null;
    return $offer;
}

function offer_marquee(array $offer): void {
    $label = trim($offer['badge'].' · '.$offer['title'].' · '.$offer['message'].' · '.$offer['button_label']); ?>
    <div class="offer-marquee" role="region" aria-label="Current special offer">
        <a class="offer-marquee-link" href="/contact" aria-label="<?=e($label)?> — view the offer and contact MAAN">
            <span class="offer-marquee-track"><span class="offer-marquee-copy"><b><?=e($offer['badge'])?></b><span><?=e($offer['title'])?></span><span><?=e($offer['message'])?></span><strong><?=e($offer['button_label'])?> <span aria-hidden="true">↗</span></strong></span><span class="offer-marquee-copy" aria-hidden="true"><b><?=e($offer['badge'])?></b><span><?=e($offer['title'])?></span><span><?=e($offer['message'])?></span><strong><?=e($offer['button_label'])?> <span aria-hidden="true">↗</span></strong></span></span>
        </a>
    </div>
    <?php
}

function offer_popup(array $offer): void {
    if (empty($offer['popup_enabled'])) return; ?>
    <dialog class="offer-popup" data-offer-popup data-offer-id="<?=(int)$offer['id']?>" aria-labelledby="offer-popup-title" aria-describedby="offer-popup-message">
        <button class="offer-popup-close" type="button" data-offer-close aria-label="Close offer">×</button>
        <div class="offer-popup-content"><span class="offer-popup-badge"><?=e($offer['badge'])?></span><span class="eyebrow">A SPECIAL WELCOME FROM MAAN</span><h2 id="offer-popup-title"><?=e($offer['title'])?></h2><p id="offer-popup-message"><?=e($offer['message'])?></p><a class="button button-gold" href="/contact" data-offer-cta><?=e($offer['button_label'])?> <span aria-hidden="true">↗</span></a><small>Offer valid until <?=e(date('j M Y, g:i A',strtotime($offer['ends_at'])))?>.</small></div>
    </dialog>
    <?php
}

function admin_offers(): void {
    $offers = query('SELECT * FROM mmsei_offers ORDER BY starts_at DESC,id DESC')->fetchAll();
    $now = date('Y-m-d H:i:s');
    admin_header('Offers & popups','/admin/offers'); ?>
    <section class="container admin-wrap"><div class="admin-heading"><div><h1>Offers & popups</h1><p>Schedule promotions for the top marquee and homepage popup. Offers run from their start time through their end time.</p></div><a class="button" href="/admin/offers/new">Create an offer</a></div>
    <div class="admin-panel table-wrap"><p class="field-help">Only one offer appears at a time. If offers overlap, the one with the latest start time is shown. The popup appears on the homepage once per browser tab session.</p>
    <?php if(!$offers): ?><div class="empty-state"><h2>No offers yet.</h2><p>Create a promotion and choose when it should run.</p></div><?php else: ?><table><thead><tr><th>Offer</th><th>Schedule</th><th>Status</th><th>Popup</th><th>Actions</th></tr></thead><tbody><?php foreach($offers as $item): $state=!(int)$item['active']?'Paused':($item['starts_at']>$now?'Scheduled':($item['ends_at']<$now?'Expired':'Active')); ?><tr><td><a href="/admin/offers/edit?id=<?=(int)$item['id']?>"><?=e($item['title'])?></a><div class="muted"><?=e($item['badge'])?></div></td><td><?=e(date('j M Y, g:i A',strtotime($item['starts_at'])))?><div class="muted">to <?=e(date('j M Y, g:i A',strtotime($item['ends_at'])))?></div></td><td><span class="status <?=e(strtolower($state))?>"><?=e($state)?></span></td><td><?=((int)$item['popup_enabled'])?'Enabled':'Marquee only'?></td><td><a href="/admin/offers/edit?id=<?=(int)$item['id']?>">Edit</a> <form method="post" action="/admin/offers/delete" class="inline-form" data-confirm="Delete this offer? This removes it from the public site."><?=csrf()?><input type="hidden" name="id" value="<?=(int)$item['id']?>"><button>Delete</button></form></td></tr><?php endforeach; ?></tbody></table><?php endif; ?></div></section>
    <?php page_footer();
}

function offer_editor(?array $offer = null, array $errors = []): void {
    $offer = $offer ?: ['id'=>0,'badge'=>'FIRST 50 CUSTOMERS','title'=>'50% off your enrolment','message'=>'Get 50% off when you are among our first 50 customers. Enrol now and ask our team how to claim this limited offer.','button_label'=>'Enrol now','active'=>1,'popup_enabled'=>1,'starts_at'=>date('Y-m-d H:i:s'),'ends_at'=>date('Y-m-d H:i:s',strtotime('+14 days'))];
    admin_header($offer['id']?'Edit offer':'Create an offer','/admin/offers'); ?>
    <section class="container admin-wrap"><div class="admin-heading"><div><h1><?=$offer['id']?'Edit your offer':'Create an offer'?></h1><p>Use the same offer in the top marquee and the homepage popup.</p></div><a class="text-link" href="/admin/offers">All offers</a></div>
    <?php if($errors): ?><div class="error" role="alert"><ul><?php foreach($errors as $error): ?><li><?=e($error)?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <form class="admin-panel settings-form offer-editor" method="post" action="/admin/offers/save"><?=csrf()?><input type="hidden" name="id" value="<?=(int)$offer['id']?>">
        <label>Offer badge<input name="badge" maxlength="80" required value="<?=e($offer['badge'])?>" placeholder="FIRST 50 CUSTOMERS"></label>
        <label>Offer headline<input name="title" maxlength="190" required value="<?=e($offer['title'])?>" placeholder="50% off your enrolment"></label>
        <label>Offer details<textarea name="message" rows="4" maxlength="500" required><?=e($offer['message'])?></textarea><span class="field-help">Keep the terms clear and accurate. The offer text appears in the marquee and popup.</span></label>
        <label>Button label<input name="button_label" maxlength="80" required value="<?=e($offer['button_label'])?>" placeholder="Enrol now"><span class="field-help">The button opens the Contact page.</span></label>
        <div class="form-row"><label>Starts at<input type="datetime-local" name="starts_at" required value="<?=e(date('Y-m-d\TH:i',strtotime($offer['starts_at'])))?>"><span class="field-help">India time.</span></label><label>Ends at<input type="datetime-local" name="ends_at" required value="<?=e(date('Y-m-d\TH:i',strtotime($offer['ends_at'])))?>"><span class="field-help">The marquee and popup disappear after this time.</span></label></div>
        <div class="offer-toggles"><label class="checkbox-label"><input type="checkbox" name="active" value="1" <?=((int)$offer['active'])?'checked':''?>>Offer is active during its scheduled dates</label><label class="checkbox-label"><input type="checkbox" name="popup_enabled" value="1" <?=((int)$offer['popup_enabled'])?'checked':''?>>Show the popup on the homepage</label></div>
        <button class="button" type="submit">Save offer</button>
    </form></section>
    <?php page_footer();
}

function save_offer_request(): never {
    $offer = post_fields(['badge','title','message','button_label','starts_at','ends_at']);
    $offer['id'] = (int)($_POST['id']??0);
    $offer['active'] = isset($_POST['active'])?1:0;
    $offer['popup_enabled'] = isset($_POST['popup_enabled'])?1:0;
    $errors = [];
    foreach (['badge'=>80,'title'=>190,'message'=>500,'button_label'=>80] as $key=>$max) {
        if ($offer[$key]==='' || mb_strlen($offer[$key])>$max) $errors[]='Complete the offer text within the allowed character limits.';
    }
    $start = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$offer['starts_at']);
    $end = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$offer['ends_at']);
    if (!$start || $start->format('Y-m-d\TH:i')!==$offer['starts_at']) $errors[]='Choose a valid offer start date and time.';
    if (!$end || $end->format('Y-m-d\TH:i')!==$offer['ends_at']) $errors[]='Choose a valid offer end date and time.';
    if ($start && $end && $end <= $start) $errors[]='The offer end time must be after its start time.';
    if ($offer['id'] && !query('SELECT id FROM mmsei_offers WHERE id=?',[$offer['id']])->fetch()) { not_found(); exit; }
    if ($errors) { http_response_code(422); offer_editor($offer,$errors); exit; }
    $offer['starts_at']=$start->format('Y-m-d H:i:s');
    $offer['ends_at']=$end->format('Y-m-d H:i:s');
    $offer['updated_at']=date('Y-m-d H:i:s');
    $id=$offer['id']; unset($offer['id']);
    if ($id) {
        query('UPDATE mmsei_offers SET badge=?,title=?,message=?,button_label=?,active=?,popup_enabled=?,starts_at=?,ends_at=?,updated_at=? WHERE id=?',[$offer['badge'],$offer['title'],$offer['message'],$offer['button_label'],$offer['active'],$offer['popup_enabled'],$offer['starts_at'],$offer['ends_at'],$offer['updated_at'],$id]);
    } else {
        $offer['created_at']=$offer['updated_at'];
        query('INSERT INTO mmsei_offers (badge,title,message,button_label,active,popup_enabled,starts_at,ends_at,updated_at,created_at) VALUES (?,?,?,?,?,?,?,?,?,?)',[$offer['badge'],$offer['title'],$offer['message'],$offer['button_label'],$offer['active'],$offer['popup_enabled'],$offer['starts_at'],$offer['ends_at'],$offer['updated_at'],$offer['created_at']]);
        $id=(int)db()->lastInsertId();
    }
    flash('Offer saved. It will appear during its scheduled dates when active.');
    redirect('/admin/offers/edit?id='.$id);
}
