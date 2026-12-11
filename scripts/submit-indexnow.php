<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__).'/app/bootstrap.php';
require dirname(__DIR__).'/app/sitemap.php';
require dirname(__DIR__).'/app/indexnow.php';

$urls = array_column(sitemap_entries(), 'loc');
$batches = array_chunk($urls, 10000);
$submitted = 0;
$failed = 0;

foreach ($batches as $batch) {
    $result = indexnow_submit_urls($batch);
    if ($result['success']) {
        $submitted += $result['count'];
        fwrite(STDOUT, 'IndexNow accepted '.$result['count'].' sitemap URLs. HTTP status: '.$result['status'].PHP_EOL);
    } else {
        $failed += count($batch);
        fwrite(STDERR, 'IndexNow could not accept the sitemap URLs. HTTP status: '.$result['status'].PHP_EOL);
    }
}

fwrite(STDOUT, 'Total accepted: '.$submitted.'; not accepted: '.$failed.'.'.PHP_EOL);
exit($failed === 0 ? 0 : 1);
