<?php
// crawl.php
ini_set('memory_limit', -1);
ini_set('max_execution_time', 0);

$pdo = new PDO("mysql:host=localhost;dbname=test;charset=utf8mb4", "root", "");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$pdo->exec("
    CREATE TABLE IF NOT EXISTS crawled_pages (
        id INT AUTO_INCREMENT PRIMARY KEY,
        base_url TEXT,
        page_url TEXT,
        title TEXT,
        description TEXT,
        html LONGTEXT,
        metadata_json JSON,
        crawled_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )
");

$visited = [];
$downloadedAssets = [];
$maxPages = 10000;

// Normalize URLs and remove anchors
function normalizeUrl($url, $base) {
    $url = strtok($url, '#');
    if (!$url) return null;

    // If absolute URL, return as is
    if (preg_match('/^https?:\/\//i', $url)) {
        return $url;
    }

    // Parse base URL
    $baseParts = parse_url($base);
    $scheme = $baseParts['scheme'] ?? 'http';
    $host = $baseParts['host'] ?? '';
    $port = isset($baseParts['port']) ? ':' . $baseParts['port'] : '';
    $basePath = $baseParts['path'] ?? '/';

    // If URL starts with '/', it's relative to host root
    if (str_starts_with($url, '/')) {
        $path = $url;
    } else {
        // Relative path: resolve it against base path
        $dir = rtrim(dirname($basePath), '/');
        $path = $dir . '/' . $url;
    }

    // Normalize path to remove ../ and ./
    $path = preg_replace('#/\.?/#', '/', $path); // remove /./
    while (preg_match('#/(?!\.\.)[^/]+/\.\./#', $path)) {
        $path = preg_replace('#/(?!\.\.)[^/]+/\.\./#', '/', $path);
    }

    return $scheme . '://' . $host . $port . $path;
}

// Get local file path
function getLocalPath($url, $baseHost) {
    $parsed = parse_url($url);
    $path = $parsed['path'] ?? '/';
    $path = preg_replace('#/+#', '/', $path);
    $path = strtok($path, '?');

    if (substr($path, -1) === '/') {
        $path .= 'index.html';
    } elseif (!pathinfo($path, PATHINFO_EXTENSION)) {
        $path .= '/index.html';
    }

    return __DIR__ . '/downloads/' . ltrim($path, '/');
}

// Ensure directory exists
function ensureDirectory($filePath) {
    $dir = dirname($filePath);
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
}

// Save file content
function saveFile($filePath, $content) {
    ensureDirectory($filePath);
    file_put_contents($filePath, $content);
}

// Extract JS redirects
function extractJSLinks($html, $base) {
    $links = [];
    preg_match_all('/(window|document)\.location(?:\.href)?\s*=\s*[\'"]([^\'"]+)[\'"]/', $html, $matches);
    if (!empty($matches[2])) {
        foreach ($matches[2] as $href) {
            $fullUrl = normalizeUrl($href, $base);
            if ($fullUrl) $links[] = $fullUrl;
        }
    }
    return $links;
}

// Download and save a resource
function downloadResource($url, $baseHost, &$downloadedAssets) {
    if (isset($downloadedAssets[$url])) return;
    $host = parse_url($url, PHP_URL_HOST);
    if ($host !== $baseHost) return;

    $content = @file_get_contents($url);
    if ($content) {
        $localPath = getLocalPath($url, $baseHost);
        saveFile($localPath, $content);
        $downloadedAssets[$url] = true;

        // If CSS file, extract fonts or urls
        if (str_ends_with($localPath, '.css')) {
            extractUrlsFromCSS($content, $url, $baseHost, $downloadedAssets);
        }
    }
}

// Extract URLs from CSS content
function extractUrlsFromCSS($cssContent, $baseUrl, $baseHost, &$downloadedAssets) {
    preg_match_all('/url\((?:\'|")?(.*?)(?:\'|")?\)/i', $cssContent, $matches);
    if (!empty($matches[1])) {
        foreach ($matches[1] as $href) {
            $fullUrl = normalizeUrl($href, $baseUrl);
            if ($fullUrl) {
                downloadResource($fullUrl, $baseHost, $downloadedAssets);
            }
        }
    }
}

// Crawl a page
function crawl($url, $baseHost, $pdo, &$visited, &$downloadedAssets, $depth = 0) {
    if (isset($visited[$url]) || count($visited) >= $GLOBALS['maxPages']) return;
    echo "Crawling: $url<br>";
    $visited[$url] = true;

    $html = @file_get_contents($url);
    if (!$html) return;

    $doc = new DOMDocument();
    @$doc->loadHTML($html);
    $xpath = new DOMXPath($doc);

    // Title and metadata
    $title = $xpath->query('//title')->item(0)?->nodeValue ?? '';
    $description = '';
    $metadata = [];
    foreach ($xpath->query('//meta') as $tag) {
        if ($tag->hasAttribute('name')) {
            $n = $tag->getAttribute('name');
            $c = $tag->getAttribute('content');
            $metadata[$n] = $c;
            if (strtolower($n) === 'description') $description = $c;
        } elseif ($tag->hasAttribute('property')) {
            $p = $tag->getAttribute('property');
            $metadata[$p] = $tag->getAttribute('content');
        }
    }

    // Save to database
    $stmt = $pdo->prepare("INSERT INTO crawled_pages (base_url, page_url, title, description, html, metadata_json) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->execute([$GLOBALS['startUrl'], $url, $title, $description, $html, json_encode($metadata)]);

    // Process assets and links
    $allLinks = [];

    // <link>
    foreach ($doc->getElementsByTagName('link') as $tag) {
        if ($tag->hasAttribute('href')) {
            $href = normalizeUrl($tag->getAttribute('href'), $url);
            if ($href) {
                $allLinks[] = $href;
                downloadResource($href, $baseHost, $downloadedAssets);
            }
        }
    }

    // <script>
    foreach ($doc->getElementsByTagName('script') as $tag) {
        if ($tag->hasAttribute('src')) {
            $src = normalizeUrl($tag->getAttribute('src'), $url);
            if ($src) {
                $allLinks[] = $src;
                downloadResource($src, $baseHost, $downloadedAssets);
            }
        }
    }

    // <img>
    foreach ($doc->getElementsByTagName('img') as $tag) {
        if ($tag->hasAttribute('src')) {
            $src = normalizeUrl($tag->getAttribute('src'), $url);
            if ($src) {
                $allLinks[] = $src;
                downloadResource($src, $baseHost, $downloadedAssets);
            }
        }
    }

    // <video>
    foreach ($doc->getElementsByTagName('video') as $tag) {
        if ($tag->hasAttribute('src')) {
            $src = normalizeUrl($tag->getAttribute('src'), $url);
            if ($src) {
                $allLinks[] = $src;
                downloadResource($src, $baseHost, $downloadedAssets);
            }
        }
    }

    // <audio>
    foreach ($doc->getElementsByTagName('audio') as $tag) {
        if ($tag->hasAttribute('src')) {
            $src = normalizeUrl($tag->getAttribute('src'), $url);
            if ($src) {
                $allLinks[] = $src;
                downloadResource($src, $baseHost, $downloadedAssets);
            }
        }
    }

    // JS redirect links
    $jsLinks = extractJSLinks($html, $url);
    foreach ($jsLinks as $link) {
        $allLinks[] = $link;
    }

    // <a href="">
    foreach ($doc->getElementsByTagName('a') as $tag) {
        if ($tag->hasAttribute('href')) {
            $href = normalizeUrl($tag->getAttribute('href'), $url);
            if ($href) {
                $allLinks[] = $href;
            }
        }
    }

    // Save the HTML after downloading assets
    $localPath = getLocalPath($url, $baseHost);
    saveFile($localPath, $html);

    // Crawl internal links
    foreach (array_unique($allLinks) as $href) {
        if (!filter_var($href, FILTER_VALIDATE_URL)) continue;
        $host = parse_url($href, PHP_URL_HOST);
        if ($host === $baseHost) {
            crawl($href, $baseHost, $pdo, $visited, $downloadedAssets, $depth + 1);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['url'])) {
    $GLOBALS['startUrl'] = rtrim($_POST['url'], '/');
    $host = parse_url($GLOBALS['startUrl'], PHP_URL_HOST);
    crawl($GLOBALS['startUrl'], $host, $pdo, $visited, $downloadedAssets);
    echo "✅ Crawl complete: " . count($visited) . " pages saved.";
}
?>