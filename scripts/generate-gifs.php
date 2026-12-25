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

/**
 * Generates the project's animated GIFs locally with GD.
 *
 * Why generate instead of download: every mainstream GIF source (Giphy, Tenor,
 * etc.) hot-links under a licence that does not permit redistribution, so a
 * committed GIF would be a licensing liability. GD writes single-frame GIFs
 * only, so this script renders each frame separately and stitches them into a
 * real GIF89a by hand.
 *
 * The trick: GD's palette encoder emits a byte-identical header + global colour
 * table for every frame drawn with the same allocation order (verified at the
 * bottom of render()). We therefore keep each frame's image block, prepend our
 * own Graphic Control Extension to carry the frame delay, and concatenate.
 *
 * Every colour in the palette is painted in every frame, which is what keeps
 * GD from pruning the table differently per frame.
 *
 * Usage:  php scripts/generate-gifs.php
 * Output: public/assets/gif/*.gif   (see ASSETS.txt for provenance)
 */
const OUT_DIR = __DIR__.'/../public/assets/gif';

// ---------------------------------------------------------------- helpers --

/**
 * Split one single-frame GIF from GD into its reusable parts.
 *
 * @return array{header: string, gce: ?string, images: list<string>}
 */
function parseGif(string $gif): array
{
    if (substr($gif, 0, 6) !== 'GIF89a' && substr($gif, 0, 6) !== 'GIF87a') {
        throw new RuntimeException('Not a GIF: '.bin2hex(substr($gif, 0, 6)));
    }

    $len = strlen($gif);
    $packed = ord($gif[10]);
    $hasGct = ($packed & 0x80) !== 0;
    $gctEntries = 2 << ($packed & 0x07);

    $header = substr($gif, 0, 13);
    $p = 13;

    if ($hasGct) {
        $header .= substr($gif, $p, $gctEntries * 3);
        $p += $gctEntries * 3;
    }

    $gce = null;
    $images = [];

    while ($p < $len) {
        $block = ord($gif[$p]);

        if ($block === 0x21) {                       // extension
            $label = ord($gif[$p + 1]);
            $start = $p;
            $p += 2;

            while ($p < $len && ord($gif[$p]) !== 0) {
                $p += 1 + ord($gif[$p]);
            }
            $p++;                                    // block terminator

            $slice = substr($gif, $start, $p - $start);

            if ($label === 0xF9) {
                $gce = $slice;
            }
        } elseif ($block === 0x2C) {                 // image descriptor
            $start = $p;
            $descriptorPacked = ord($gif[$start + 9]);
            $p += 10;

            if (($descriptorPacked & 0x80) !== 0) {   // local colour table
                $p += (2 << ($descriptorPacked & 0x07)) * 3;
            }

            $p++;                                    // LZW minimum code size

            while ($p < $len && ord($gif[$p]) !== 0) {
                $p += 1 + ord($gif[$p]);
            }
            $p++;                                    // block terminator

            $images[] = substr($gif, $start, $p - $start);
        } elseif ($block === 0x3B) {                 // trailer
            break;
        } else {
            throw new RuntimeException(sprintf('Unexpected block 0x%02X at offset %d', $block, $p));
        }
    }

    return ['header' => $header, 'gce' => $gce, 'images' => $images];
}

/**
 * Graphic Control Extension: carries the per-frame delay and transparency.
 *
 * packed bits — 0: transparent flag, 2-4: disposal method (2 = restore to
 * background, required so frames do not smear over each other).
 */
function graphicControlExtension(int $delayCs, int $transparentIndex): string
{
    $packed = (2 << 2) | 1;

    return "\x21\xF9\x04"
        .chr($packed)
        .chr($delayCs & 0xFF)
        .chr(($delayCs >> 8) & 0xFF)
        .chr($transparentIndex)
        ."\x00";
}

/** NETSCAPE2.0 application block — tells the browser to loop forever. */
function loopExtension(): string
{
    return "\x21\xFF\x0BNETSCAPE2.0\x03\x01\x00\x00\x00";
}

/**
 * Render $count frames via $draw and stitch them into one animated GIF.
 *
 * When $previewDir is given, every frame is also written out as a PNG and a
 * contact sheet is assembled, so the animation can be eyeballed statically —
 * GD only ever exposes frame 0 of an animated GIF.
 *
 * @param  callable(int, GdImage, array<int, int>): void  $draw
 */
function render(callable $draw, int $width, int $height, int $count, int $delayCs, array $palette, ?string $previewDir = null): string
{
    $frames = [];
    $images = [];

    for ($i = 0; $i < $count; $i++) {
        $im = imagecreate($width, $height);

        // Fixed allocation order — this is what makes the global colour table
        // byte-identical across frames.
        $indexes = [];
        foreach ($palette as $name => [$r, $g, $b]) {
            $indexes[$name] = imagecolorallocate($im, $r, $g, $b);
        }

        imagecolortransparent($im, $indexes['transparent']);

        $draw($i, $im, $indexes);

        $images[] = $im;

        ob_start();
        imagegif($im);
        $frames[] = ob_get_clean();
    }

    if ($previewDir !== null) {
        writePreview($previewDir, $images, $width, $height);
    }

    foreach ($images as $im) {
        imagedestroy($im);
    }

    $parsed = array_map(parseGif(...), $frames);
    $header = $parsed[0]['header'];

    foreach ($parsed as $i => $part) {
        if ($part['header'] !== $header) {
            throw new RuntimeException(
                "Frame $i produced a different header/palette — GD pruned the table. "
                .'Ensure every palette colour is painted in every frame.'
            );
        }
        if (count($part['images']) !== 1) {
            throw new RuntimeException("Frame $i produced ".count($part['images']).' image blocks, expected 1.');
        }
    }

    $out = $header.loopExtension();

    foreach ($parsed as $part) {
        $out .= graphicControlExtension($delayCs, 0).$part['images'][0];
    }

    return $out."\x3B";
}

/**
 * Dump frames as PNG plus a scaled-up contact sheet for visual inspection.
 *
 * Frames are composited over a mid-grey checkerboard so the transparent
 * regions read as transparent rather than white.
 *
 * @param  list<GdImage>  $images
 */
function writePreview(string $dir, array $images, int $width, int $height): void
{
    if (! is_dir($dir)) {
        mkdir($dir, 0775, true);
    }

    $scale = 4;
    $cols = count($images);
    $gap = 8;
    $sheetW = ($cols * (($width * $scale) + $gap)) + $gap;
    $sheetH = ($height * $scale) + ($gap * 2);

    $sheet = imagecreatetruecolor($sheetW, $sheetH);
    $bg = imagecolorallocate($sheet, 40, 44, 52);
    imagefilledrectangle($sheet, 0, 0, $sheetW, $sheetH, $bg);

    foreach ($images as $i => $im) {
        $x = $gap + ($i * (($width * $scale) + $gap));

        // Checkerboard behind the frame so transparency is visible.
        for ($cy = 0; $cy < $height * $scale; $cy += 8) {
            for ($cx = 0; $cx < $width * $scale; $cx += 8) {
                $shade = ((intdiv($cx, 8) + intdiv($cy, 8)) % 2) === 0 ? 60 : 74;
                $c = imagecolorallocate($sheet, $shade, $shade, $shade);
                imagefilledrectangle($sheet, $x + $cx, $gap + $cy, $x + $cx + 7, $gap + $cy + 7, $c);
            }
        }

        // Nearest-neighbour upscale keeps pixel edges crisp. imagecolorat()
        // returns a palette index here, so expand it through the colour table.
        $transparentIndex = imagecolortransparent($im);

        for ($sy = 0; $sy < $height; $sy++) {
            for ($sx = 0; $sx < $width; $sx++) {
                $index = imagecolorat($im, $sx, $sy);

                if ($transparentIndex >= 0 && $index === $transparentIndex) {
                    continue; // leave the checkerboard showing through
                }

                $rgb = imagecolorsforindex($im, $index);
                $to = imagecolorallocate($sheet, $rgb['red'], $rgb['green'], $rgb['blue']);

                imagefilledrectangle(
                    $sheet,
                    $x + ($sx * $scale),
                    $gap + ($sy * $scale),
                    $x + ($sx * $scale) + $scale - 1,
                    $gap + ($sy * $scale) + $scale - 1,
                    $to,
                );
            }
        }

        imagepng($im, sprintf('%s/frame-%02d.png', $dir, $i));
    }

    imagepng($sheet, $dir.'/contact-sheet.png');
    imagedestroy($sheet);
}

// ----------------------------------------------------------------- draws --

/** Rotating arc — the general purpose busy indicator. */
function drawSpinner(int $i, GdImage $im, array $c): void
{
    $cx = 24;
    $cy = 24;
    $start = -90 + ($i * (360 / 12));

    imagesetthickness($im, 4);
    imagearc($im, $cx, $cy, 36, 36, $start, $start + 90, $c['brand']);
    imagesetthickness($im, 1);
}

/** Ring sweeps closed, then a tick is drawn through it. */
function drawCheck(int $i, GdImage $im, array $c): void
{
    $cx = 24;
    $cy = 24;

    // Phase 1 — ring closes over frames 0..8. GD treats start == end as a
    // FULL circle, so frame 0 draws a 1° stub instead of nothing; that stub
    // also keeps the accent colour present in every frame, which is what stops
    // GD from pruning it from the palette of frame 0 only.
    $ringT = min(1, $i / 8);
    $sweep = max(1, 360 * $ringT);

    imagesetthickness($im, 3);
    imagearc($im, $cx, $cy, 40, 40, -90, -90 + $sweep, $c['accent']);
    imagesetthickness($im, 1);

    // Phase 2 — tick strokes on over frames 8..14, then holds.
    if ($i <= 8) {
        return;
    }

    $progress = min(1, ($i - 8) / 6);

    $points = [[15, 25], [21, 31], [33, 19]];
    $lengths = [
        sqrt(($points[1][0] - $points[0][0]) ** 2 + ($points[1][1] - $points[0][1]) ** 2),
        sqrt(($points[2][0] - $points[1][0]) ** 2 + ($points[2][1] - $points[1][1]) ** 2),
    ];
    $total = $lengths[0] + $lengths[1];
    $target = $total * $progress;

    // Walk the polyline up to $target and draw only what exists so far.
    $drawn = [$points[0]];
    $remaining = $target;

    for ($s = 0; $s < 2; $s++) {
        if ($remaining <= 0) {
            break;
        }

        $seg = min($lengths[$s], $remaining);
        $ratio = $seg / $lengths[$s];
        $from = $drawn[count($drawn) - 1];
        $to = $points[$s + 1];

        $drawn[] = [
            $from[0] + (($to[0] - $from[0]) * $ratio),
            $from[1] + (($to[1] - $from[1]) * $ratio),
        ];

        $remaining -= $seg;
    }

    imagesetthickness($im, 4);

    for ($s = 0; $s < count($drawn) - 1; $s++) {
        imageline(
            $im,
            (int) round($drawn[$s][0]),
            (int) round($drawn[$s][1]),
            (int) round($drawn[$s + 1][0]),
            (int) round($drawn[$s + 1][1]),
            $c['accent'],
        );
    }

    imagesetthickness($im, 1);
}

/**
 * Plain weave with a ripple running through it: every cell holds both a warp
 * and a weft thread, and which one sits on top follows a travelling sine wave,
 * so the fabric appears to breathe. Period divides evenly into the frame count
 * so the loop is seamless.
 */
function drawWeave(int $i, GdImage $im, array $c): void
{
    $cells = 6;
    $cell = 16;
    $phase = $i * (6 / 12);

    for ($x = 0; $x < $cells; $x++) {
        for ($y = 0; $y < $cells; $y++) {
            $cx = ($x * $cell) + (int) ($cell / 2);
            $cy = ($y * $cell) + (int) ($cell / 2);

            $wave = sin((($x + $y) - $phase) * (M_PI / 3));

            // Paint both threads every cell so the palette is identical in
            // every frame; the conditional pass decides which one sits on top.
            imagefilledrectangle($im, $cx - 7, $cy - 2, $cx + 7, $cy + 2, $c['weft']);
            imagefilledrectangle($im, $cx - 2, $cy - 7, $cx + 2, $cy + 7, $c['warp']);

            if ($wave > 0) {
                imagefilledrectangle($im, $cx - 7, $cy - 2, $cx + 7, $cy + 2, $c['weft']);
            } else {
                imagefilledrectangle($im, $cx - 2, $cy - 7, $cx + 2, $cy + 7, $c['warp']);
            }
        }
    }
}

// ------------------------------------------------------------------ main ---

if (! function_exists('imagegif')) {
    fwrite(STDERR, "GD with GIF support is required.\n");
    exit(1);
}

if (! is_dir(OUT_DIR)) {
    mkdir(OUT_DIR, 0775, true);
}

$jobs = [
    'spinner.gif' => [
        'draw' => 'drawSpinner',
        'w' => 48,
        'h' => 48,
        'frames' => 12,
        'delay' => 4, // 40 ms → 25 fps
        'palette' => [
            'transparent' => [255, 0, 255],
            'brand' => [99, 102, 241],
        ],
    ],
    // Same spinner in white — sits on the brand-coloured primary button,
    // where the indigo version would be invisible.
    'spinner-light.gif' => [
        'draw' => 'drawSpinner',
        'w' => 48,
        'h' => 48,
        'frames' => 12,
        'delay' => 4,
        'palette' => [
            'transparent' => [255, 0, 255],
            'brand' => [255, 255, 255],
        ],
    ],
    'check.gif' => [
        'draw' => 'drawCheck',
        'w' => 48,
        'h' => 48,
        'frames' => 16,
        'delay' => 5,
        'palette' => [
            'transparent' => [255, 0, 255],
            'accent' => [16, 185, 129],
        ],
    ],
    'weave.gif' => [
        'draw' => 'drawWeave',
        'w' => 96,
        'h' => 96,
        'frames' => 12,
        'delay' => 6,
        'palette' => [
            'transparent' => [255, 0, 255],
            'warp' => [99, 102, 241],
            'weft' => [13, 148, 136],
        ],
    ],
];

foreach ($jobs as $file => $job) {
    $preview = in_array('--preview', $argv, true)
        ? sys_get_temp_dir().'/gif-preview/'.pathinfo($file, PATHINFO_FILENAME)
        : null;

    $gif = render($job['draw'], $job['w'], $job['h'], $job['frames'], $job['delay'], $job['palette'], $preview);
    $path = OUT_DIR.'/'.$file;
    file_put_contents($path, $gif);

    printf(
        "%-14s %4d B  %2d frames  %dx%d  loop=%s%s\n",
        $file,
        strlen($gif),
        $job['frames'],
        $job['w'],
        $job['h'],
        (substr($gif, 0, 6) === 'GIF89a' && str_contains($gif, 'NETSCAPE2.0')) ? 'yes' : 'NO',
        $preview !== null ? "  preview=$preview" : '',
    );
}
