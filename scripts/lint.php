<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$directories = ['src', 'tests', 'examples', 'scripts'];
$files = [];

foreach ($directories as $directory) {
    $path = $root . DIRECTORY_SEPARATOR . $directory;
    if (!is_dir($path)) {
        continue;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
    );
    foreach ($iterator as $file) {
        if ($file->isFile() && strtolower($file->getExtension()) === 'php') {
            $files[] = $file->getPathname();
        }
    }
}

sort($files, SORT_STRING);
$failures = 0;
foreach ($files as $file) {
    passthru(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file), $exitCode);
    if ($exitCode !== 0) {
        $failures++;
    }
}

if ($failures !== 0) {
    fwrite(STDERR, "PHP lint failed for {$failures} file(s).\n");
    exit(1);
}

fwrite(STDOUT, 'PHP lint passed for ' . count($files) . " file(s).\n");
