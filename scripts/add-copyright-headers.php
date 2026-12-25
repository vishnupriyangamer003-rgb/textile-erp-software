<?php

/*
Copyright (c) 2026 Vishnupriyan R.
All Rights Reserved.
Developer: Vishnupriyan R
Website: https://vishnupriyanweb.free.nf/
Email: vishnupriyanrenganathan@gmail.com
Mobile: +91 9629760070
Unauthorized copying, redistribution, modification,
or commercial exploitation without written permission
is prohibited, except where permitted by applicable law.
*/

declare(strict_types=1);

$root = dirname(__DIR__);
$dirs = [
    'app',
    'bootstrap',
    'config',
    'database',
    'resources/js',
    'resources/css',
    'resources/views',
    'routes',
    'scripts',
    'tests',
    'docker',
];

$lines = [
    'Copyright (c) 2026 Vishnupriyan R.',
    'All Rights Reserved.',
    'Developer: Vishnupriyan R',
    'Website: https://vishnupriyanweb.free.nf/',
    'Email: vishnupriyanrenganathan@gmail.com',
    'Mobile: +91 9629760070',
    'Unauthorized copying, redistribution, modification,',
    'or commercial exploitation without written permission',
    'is prohibited, except where permitted by applicable law.',
];

$cBlock = "/*\n".implode("\n", $lines)."\n*/";
$bladeBlock = "{{--\n".implode("\n", $lines)."\n--}}";
$htmlBlock = "<!--\n".implode("\n", $lines)."\n-->";
$hashBlock = implode("\n", array_map(static fn (string $l): string => '# '.$l, $lines));
$sqlBlock = implode("\n", array_map(static fn (string $l): string => '-- '.$l, $lines));

$stats = [
    'updated' => 0,
    'skipped_existing' => 0,
    'skipped_other' => 0,
    'by_type' => [],
];

foreach ($dirs as $dir) {
    $fullDir = $root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $dir);
    if (! is_dir($fullDir)) {
        continue;
    }

    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fullDir));
    foreach ($it as $file) {
        if (! $file->isFile()) {
            continue;
        }

        $path = $file->getPathname();
        $norm = str_replace('\\', '/', $path);

        if (
            str_contains($norm, '/vendor/')
            || str_contains($norm, '/node_modules/')
            || str_contains($norm, '/public/build/')
            || str_contains($norm, '/storage/')
            || str_contains($norm, '/bootstrap/cache/')
            || str_ends_with($norm, '.min.js')
            || str_ends_with($norm, '.min.css')
        ) {
            $stats['skipped_other']++;

            continue;
        }

        $content = file_get_contents($path);
        if ($content === false) {
            continue;
        }

        $head = substr($content, 0, 1500);
        if (str_contains($head, 'Copyright (c) 2026 Vishnupriyan R.')) {
            $stats['skipped_existing']++;

            continue;
        }

        $eol = str_contains($content, "\r\n") ? "\r\n" : "\n";
        $newContent = null;
        $extType = null;

        if (str_ends_with($norm, '.blade.php')) {
            $extType = 'blade';
            $block = str_replace("\n", $eol, $bladeBlock).$eol;
            $newContent = $block.$content;
        } elseif (str_ends_with($norm, '.php')) {
            $extType = 'php';
            if (preg_match('/^\xEF?\xBB?\xBF?<\?php\b([ \t]*\r?\n)/', $content, $m, PREG_OFFSET_CAPTURE)) {
                $insertPos = strlen($m[0][0]);
                $block = $eol.str_replace("\n", $eol, $cBlock).$eol;
                $newContent = substr($content, 0, $insertPos).$block.substr($content, $insertPos);
            }
        } elseif (str_ends_with($norm, '.js') || str_ends_with($norm, '.mjs') || str_ends_with($norm, '.css')) {
            $extType = pathinfo($norm, PATHINFO_EXTENSION);
            $block = str_replace("\n", $eol, $cBlock).$eol.$eol;
            if (str_starts_with($content, '#!') && preg_match('/^#![^\r\n]*\r?\n/', $content, $m)) {
                $pos = strlen($m[0]);
                $newContent = substr($content, 0, $pos).$block.substr($content, $pos);
            } else {
                $newContent = $block.$content;
            }
        } elseif (str_ends_with($norm, '.html')) {
            $extType = 'html';
            $block = str_replace("\n", $eol, $htmlBlock).$eol;
            $newContent = $block.$content;
        } elseif (str_ends_with($norm, '.sh') || str_ends_with($norm, '.py')) {
            $extType = pathinfo($norm, PATHINFO_EXTENSION);
            $block = str_replace("\n", $eol, $hashBlock).$eol.$eol;
            if (str_starts_with($content, '#!') && preg_match('/^#![^\r\n]*\r?\n/', $content, $m)) {
                $pos = strlen($m[0]);
                $newContent = substr($content, 0, $pos).$block.substr($content, $pos);
            } else {
                $newContent = $block.$content;
            }
        } elseif (str_ends_with($norm, '.sql')) {
            $extType = 'sql';
            $block = str_replace("\n", $eol, $sqlBlock).$eol.$eol;
            $newContent = $block.$content;
        }

        if ($newContent !== null && $extType !== null) {
            file_put_contents($path, $newContent);
            $stats['updated']++;
            $stats['by_type'][$extType] = ($stats['by_type'][$extType] ?? 0) + 1;
        } else {
            $stats['skipped_other']++;
        }
    }
}

echo json_encode($stats, JSON_PRETTY_PRINT).PHP_EOL;
