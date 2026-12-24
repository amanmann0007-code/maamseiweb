<?php
declare(strict_types=1);

function sitemap_entries(): array {
    $entries = [];
    foreach (['/','/courses','/about','/blog','/jobs','/faq','/contact','/verify-certificate','/privacy'] as $path) {
        $entries[] = ['loc' => url($path), 'lastmod' => null];
    }
    foreach (course_list() as $course) {
        $entries[] = ['loc' => url('/courses/'.$course['slug']), 'lastmod' => $course['updated_at']];
    }
    foreach (published_posts(10000) as $post) {
        $entries[] = ['loc' => url('/blog/'.$post['slug']), 'lastmod' => max($post['published_at'], $post['updated_at'])];
    }
    foreach (published_jobs(10000) as $job) {
        $entries[] = ['loc' => url('/jobs/'.$job['slug']), 'lastmod' => $job['updated_at']];
    }
    return $entries;
}
