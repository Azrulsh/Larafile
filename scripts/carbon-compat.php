<?php

// Remove when Carbon is upgraded. PHP 8.2+ returns false for error-free dates.
require __DIR__.'/../vendor/autoload.php';

if (Composer\InstalledVersions::getVersion('nesbot/carbon') !== '2.58.0.0') {
    exit(0);
}

$path = Composer\InstalledVersions::getInstallPath('nesbot/carbon').'/src/Carbon/Traits/Creator.php';
$source = file_get_contents($path);
$original = 'private static function setLastErrors(array $lastErrors)';
$patched = 'private static function setLastErrors(array|false $lastErrors)';
if (str_contains($source, $patched)) {
    exit(0);
}

if (hash('sha256', str_replace("\r\n", "\n", $source)) !== 'e8dd98c138d05352e60544f4a44fe6d59e53d3d84826eab07c88530a205a77de') {
    throw new RuntimeException('Unexpected Carbon source. Review the compatibility patch.');
}

$source = str_replace(
    [$original, 'static::$lastErrors = $lastErrors;'],
    [$patched, <<<'PHP'
static::$lastErrors = $lastErrors === false
            ? ['warning_count' => 0, 'warnings' => [], 'error_count' => 0, 'errors' => []]
            : $lastErrors;
PHP
    ],
    $source
);
if (file_put_contents($path, $source, LOCK_EX) !== strlen($source)) {
    throw new RuntimeException('Could not apply the Carbon compatibility patch.');
}
