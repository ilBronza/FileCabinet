<?php

namespace IlBronza\FileCabinet\Offline;

class OfflineAssets
{
    public function urls() : array
    {
        $manifestPath = public_path('mix-manifest.json');
        $manifest = is_file($manifestPath) ? json_decode(file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR) : [];
        $resolve = function (string $path) use ($manifest) : string {
            $path = '/' . ltrim($path, '/');
            $versioned = $manifest[$path] ?? $path;
            // Mix without .version() still writes a manifest. Version those files too,
            // so each worker release retains the matching bundle even after deployment.
            if ($versioned === $path && is_file(public_path($path)))
                $versioned .= '?id=' . substr(hash_file('sha256', public_path($path)), 0, 20);

            // Keep offline resources on the application's origin, even with ASSET_URL set.
            return url($versioned);
        };

        return [
            'scripts' => array_map($resolve, config('filecabinet.offline.assets.scripts', ['js/app.js'])),
            'styles' => array_map($resolve, config('filecabinet.offline.assets.styles', ['css/ilbronza.filecabinet.offline.css'])),
            'cache' => array_map($resolve, config('filecabinet.offline.assets.cache', [])),
        ];
    }

    public function versionedLocalAsset(string $url): ?string
    {
        $parts = parse_url($url);
        $root = parse_url(url('/'));
        if (isset($parts['host']) && $parts['host'] !== ($root['host'] ?? null)) return null;
        $path = '/'.ltrim($parts['path'] ?? '', '/');
        if (! preg_match('/\.(css|woff2?|ttf|eot|svg|png|jpe?g|gif|webp)$/i', $path) || ! is_file(public_path($path))) return null;
        return url($path).'?id='.substr(hash_file('sha256', public_path($path)), 0, 20);
    }

    /** Discover existing local assets and public imports declared by the native stylesheets. */
    public function dependencies(array $styles): array
    {
        $assets = []; $visited = [];
        $visit = function (string $address) use (&$visit, &$assets, &$visited): void {
            if (isset($visited[$address])) return;
            $visited[$address] = true;
            $path = parse_url($address, PHP_URL_PATH);
            if (!str_ends_with($path, '.css') || !is_file(public_path($path))) return;
            preg_match_all('/url\(\s*["\']?([^"\'\)]+)["\']?\s*\)|@import\s+["\']([^"\']+)["\']/', file_get_contents(public_path($path)), $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                $relative = trim($match[1] ?: ($match[2] ?? ''));
                if (str_starts_with($relative, 'data:') || str_starts_with($relative, '#')) continue;
                $uri = \GuzzleHttp\Psr7\UriResolver::resolve(new \GuzzleHttp\Psr7\Uri($address), new \GuzzleHttp\Psr7\Uri($relative));
                if ($uri->getScheme() === 'https' && $uri->getHost() !== parse_url(url('/'), PHP_URL_HOST)) {
                    $assets[(string) $uri] = (string) $uri;
                    continue;
                }
                if (!$this->versionedLocalAsset((string) $uri)) continue;
                $asset = url('/'.ltrim($uri->getPath(), '/')).($uri->getQuery() ? '?'.$uri->getQuery() : '');
                $assets[$asset] = $asset;
                $visit($asset);
            }
        };
        foreach ($styles as $style) $visit($style);
        return array_values($assets);
    }

    public function worker() : string
    {
        $assets = $this->urls();
        $source = file_get_contents(__DIR__ . '/../../resources/offline/sw.js');
        $settings = [
            'shell' => route(config('filecabinet.routePrefix') . 'offline.shell'),
            'assets' => array_values(array_unique(array_merge(...array_values($assets)))),
        ];
        $settings['version'] = hash('sha256', $source . json_encode($settings, JSON_THROW_ON_ERROR));

        return 'self.FILECABINET_OFFLINE = ' . json_encode($settings, JSON_THROW_ON_ERROR | JSON_HEX_TAG) . ";\n" . $source;
    }
}
