<?php
declare(strict_types=1);

function contact_captcha_challenge(): array {
    $challenges=array_filter($_SESSION['contact_captchas']??[],fn($challenge)=>($challenge['expires']??0)>time());
    $challenges=array_slice($challenges,-9,null,true);
    $id=bin2hex(random_bytes(16));$left=random_int(1,9);$right=random_int(1,9);
    $challenges[$id]=['answer'=>$left+$right,'expires'=>time()+1200];
    $_SESSION['contact_captchas']=$challenges;
    return ['id'=>$id,'left'=>$left,'right'=>$right];
}
function verify_contact_captcha(mixed $id,mixed $answer): bool {
    if(!is_string($id)||!preg_match('/\A[a-f0-9]{32}\z/',$id)) return false;
    $challenge=$_SESSION['contact_captchas'][$id]??null;
    // Each challenge is single-use, including unsuccessful attempts.
    unset($_SESSION['contact_captchas'][$id]);
    if(!$challenge||$challenge['expires']<time()||!is_string($answer)) return false;
    $answer=trim($answer);
    return preg_match('/\A[0-9]{1,2}\z/',$answer) && (int)$answer===$challenge['answer'];
}
