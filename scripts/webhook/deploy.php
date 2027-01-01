#!/usr/bin/env php
<?php

declare(strict_types=1);

putenv('BACKEND_DEPLOY_SECRET');
putenv('FRONTEND_DEPLOY_SECRET');

$state     = getenv('STATE_DIRECTORY');
$target    = $argv[1] ?? '';
$tag       = $argv[2] ?? '';
$timestamp = $argv[3] ?? '';
$digest    = $argv[4] ?? '';

// 目标由 hooks.yaml 固定，后端校验提交，前端校验压缩包。
if (! $state || ! in_array($target, ['backend', 'frontend'], true)
             || ! preg_match('/^v[0-9]+\.[0-9]+\.[0-9]+$/D', $tag)
             || ! preg_match('/^[1-9][0-9]{9}$/D', $timestamp) || abs(time() - (int) $timestamp) > 300
             || ! preg_match($target === 'backend' ? '/^[a-f0-9]{40}$/D' : '/^[a-f0-9]{64}$/D', $digest)) {
    exit(1);
}

// 两个仓库分别加锁。即使部署失败也消费时间戳，重试需要重新签名。
$lock = fopen("$state/$target.last-request", 'c+');
if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB) || (int) $timestamp <= (int) fgets($lock)) {
    exit(1);
}
if (! rewind($lock) || fwrite($lock, $timestamp) !== strlen($timestamp) || ! fflush($lock)) {
    exit(1);
}

$log = fopen("$state/$target.log", 'w');
if (! $log) {
    exit(1);
}
$process = proc_open([__DIR__."/deploy-$target.sh", $tag, $digest], [1 => $log, 2 => $log], $pipes);
if (! $process || proc_close($process) !== 0) {
    exit(1);
}

echo "Deployed $target $tag\n";
