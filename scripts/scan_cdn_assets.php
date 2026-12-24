<?php

/**
 * Build-time CDN/external-asset guard.
 * Scans production Blade/CSS/JS/PWA outputs for runtime external resources.
 * Ordinary <a href> links and JSON-LD vocabulary URLs are intentionally ignored.
 * Exits 1 when any unapproved external runtime asset is found.
 */
$root = dirname(__DIR__);
$findings = [];
$scanned = 0;

$addFinding = function (string $file, string $kind, string $value) use (&$findings, $root) {
    $findings[] = str_replace($root.'/', '', $file)." [{$kind}] {$value}";
};

$isExternal = function (string $url): bool {
    $url = trim($url);
    if ($url === '' || str_starts_with($url, '#') || str_starts_with($url, 'data:') || str_starts_with($url, '{{') || str_starts_with($url, '{!!')) {
        return false;
    }
    if (str_starts_with($url, '//')) {
        return true;
    }

    return (bool) preg_match('#^https?://#i', $url);
};

$scanCss = function (string $file, string $content) use ($addFinding, $isExternal, &$scanned) {
    $scanned++;
    $content = preg_replace('#/\*.*?\*/#s', '', $content) ?? $content;
    if (preg_match_all('/@import\s+(?:url\(\s*)?["\']?([^"\')\s;]+)/i', $content, $m)) {
        foreach ($m[1] as $u) {
            if ($isExternal($u)) {
                $addFinding($file, '@import', $u);
            }
        }
    }
    if (preg_match_all('/url\(\s*["\']?([^"\')\s]+)["\']?\s*\)/i', $content, $m)) {
        foreach ($m[1] as $u) {
            if ($isExternal($u)) {
                $addFinding($file, 'css url()', $u);
            }
        }
    }
};

$scanJs = function (string $file, string $content) use ($addFinding, &$scanned) {
    $scanned++;
    $patterns = [
        '/fetch\s*\(\s*["\'`](https?:\/\/[^"\'`]+)/i' => 'fetch()',
        '/import\s+(?:[^;]*?\s+from\s+)?["\'`](https?:\/\/[^"\'`]+)/i' => 'module import',
        '/importScripts\s*\(\s*["\'`](https?:\/\/[^"\'`]+)/i' => 'importScripts()',
        '/new\s+Worker\s*\(\s*["\'`](https?:\/\/[^"\'`]+)/i' => 'Worker()',
        '/new\s+WebSocket\s*\(\s*["\'`](wss?:\/\/[^"\'`]+)/i' => 'WebSocket()',
        '/axios\.(?:get|post|put|patch|delete)\s*\(\s*["\'`](https?:\/\/[^"\'`]+)/i' => 'axios',
    ];
    foreach ($patterns as $pattern => $kind) {
        if (preg_match_all($pattern, $content, $m)) {
            foreach ($m[1] as $u) {
                $addFinding($file, $kind, $u);
            }
        }
    }
};

$scanHtml = function (string $file, string $content) use ($addFinding, $isExternal, &$scanned) {
    $scanned++;
    // Runtime tags only. Ordinary <a href> links are user-clicked and allowed.
    if (preg_match_all('/<(script|img|source|iframe|video|audio|embed|object)\b[^>]*\bsrc\s*=\s*["\']([^"\']+)["\']/i', $content, $m, PREG_SET_ORDER)) {
        foreach ($m as $match) {
            if ($isExternal($match[2])) {
                $addFinding($file, '<'.$match[1].' src>', $match[2]);
            }
        }
    }
    if (preg_match_all('/<link\b[^>]*>/i', $content, $m)) {
        foreach ($m[0] as $tag) {
            if (! preg_match('/\brel\s*=\s*["\']([^"\']+)["\']/i', $tag, $rel)) {
                continue;
            }
            if (! preg_match('/\b(stylesheet|preload|modulepreload|icon|shortcut|apple-touch-icon|manifest)\b/i', $rel[1])) {
                continue;
            }
            if (preg_match('/\bhref\s*=\s*["\']([^"\']+)["\']/i', $tag, $href) && $isExternal($href[1])) {
                $addFinding($file, '<link rel="'.$rel[1].'">', $href[1]);
            }
        }
    }
    // Inline CSS/style blocks inside Blade/HTML.
    $scanCssInline = null;
    if (preg_match_all('/url\(\s*["\']?([^"\')\s]+)["\']?\s*\)/i', $content, $um)) {
        foreach ($um[1] as $u) {
            if ($isExternal($u)) {
                $addFinding($file, 'inline url()', $u);
            }
        }
    }
    if (preg_match_all('/@import\s+(?:url\(\s*)?["\']?([^"\')\s;]+)/i', $content, $im)) {
        foreach ($im[1] as $u) {
            if ($isExternal($u)) {
                $addFinding($file, 'inline @import', $u);
            }
        }
    }
    // Inline scripts must not fetch external origins either.
    if (preg_match_all('/<script\b(?![^>]*\bsrc\s*=)[^>]*>(.*?)<\/script>/is', $content, $sm)) {
        foreach ($sm[1] as $inline) {
            if (preg_match_all('/(?:fetch|importScripts)\s*\(\s*["\'`](https?:\/\/[^"\'`]+)/i', $inline, $fm)) {
                foreach ($fm[1] as $u) {
                    $addFinding($file, 'inline script fetch', $u);
                }
            }
        }
    }
};

// Blade views.
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/resources/views'));
foreach ($it as $file) {
    if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')) {
        $scanHtml($file->getPathname(), file_get_contents($file->getPathname()));
    }
}

// CSS and JS source and build outputs.
foreach (['resources/css', 'resources/js', 'public/build/assets'] as $dir) {
    if (! is_dir($root.'/'.$dir)) {
        continue;
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$dir)) as $file) {
        if (! $file->isFile()) {
            continue;
        }
        $ext = strtolower($file->getExtension());
        if ($ext === 'css') {
            $scanCss($file->getPathname(), file_get_contents($file->getPathname()));
        } elseif (in_array($ext, ['js', 'mjs'], true)) {
            $scanJs($file->getPathname(), file_get_contents($file->getPathname()));
        }
    }
}

// Public PWA/static runtime files.
foreach (['public/sw.js', 'public/offline.html', 'public/manifest.webmanifest'] as $rel) {
    if (! is_file($root.'/'.$rel)) {
        continue;
    }
    $path = $root.'/'.$rel;
    if ($rel === 'public/sw.js') {
        $scanJs($path, file_get_contents($path));
    } elseif ($rel === 'public/manifest.webmanifest') {
        $scanned++;
        $manifest = json_decode(file_get_contents($path), true);
        foreach (($manifest['icons'] ?? []) as $icon) {
            $src = (string) ($icon['src'] ?? '');
            if ($isExternal($src) || (! str_starts_with($src, '/') && ! str_starts_with($src, './'))) {
                $addFinding($path, 'manifest icon', $src);
            }
        }
    } else {
        $scanHtml($path, file_get_contents($path));
    }
}

if ($findings) {
    fwrite(STDERR, "External runtime asset references found:\n- ".implode("\n- ", $findings)."\n");
    exit(1);
}
echo "CDN asset guard passed: {$scanned} production files scanned, 0 external runtime assets.\n";
exit(0);
