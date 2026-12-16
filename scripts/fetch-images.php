<?php
declare(strict_types=1);

/**
 * Fetches missing hero and category photos from Unsplash.
 * Usage: UNSPLASH_ACCESS_KEY=xxxx php scripts/fetch-images.php
 */

$root = dirname(__DIR__);
$envFile = $root . '/.env';
$accessKey = getenv('UNSPLASH_ACCESS_KEY') ?: '';

if ($accessKey === '' && is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        if (trim($k) === 'UNSPLASH_ACCESS_KEY') {
            $accessKey = trim($v, " \t\n\r\0\x0B\"'");
            break;
        }
    }
}

$targets = [
    ['dest' => 'public/assets/images/discover/venues.jpg', 'query' => 'event venue hall setup', 'orientation' => 'landscape', 'slot' => 0],
    ['dest' => 'public/assets/images/discover/catering.jpg', 'query' => 'catering team plating food', 'orientation' => 'landscape', 'slot' => 0],
    ['dest' => 'public/assets/images/discover/photography.jpg', 'query' => 'event photographer team', 'orientation' => 'landscape', 'slot' => 0],
    ['dest' => 'public/assets/images/discover/decoration.jpg', 'query' => 'wedding decorators flowers', 'orientation' => 'landscape', 'slot' => 0],
    ['dest' => 'public/assets/images/discover/entertainment.jpg', 'query' => 'live band stage performance', 'orientation' => 'landscape', 'slot' => 0],
    ['dest' => 'public/assets/images/discover/cakes.jpg', 'query' => 'baker decorating cake', 'orientation' => 'landscape', 'slot' => 0],
    ['dest' => 'public/assets/images/hero/wedding.jpg', 'query' => 'wedding couple bouquet', 'orientation' => 'portrait', 'slot' => 0],
    ['dest' => 'public/assets/images/hero/dinner.jpg', 'query' => 'elegant dinner table candles', 'orientation' => 'portrait', 'slot' => 0],
    ['dest' => 'public/assets/images/hero/party.jpg', 'query' => 'birthday party balloons confetti', 'orientation' => 'portrait', 'slot' => 0],
    ['dest' => 'public/assets/images/categories/venues/1.jpg', 'query' => 'event hall banquet', 'orientation' => 'landscape', 'slot' => 0],
    ['dest' => 'public/assets/images/categories/venues/2.jpg', 'query' => 'event hall banquet', 'orientation' => 'landscape', 'slot' => 1],
    ['dest' => 'public/assets/images/categories/venues/3.jpg', 'query' => 'event hall banquet', 'orientation' => 'landscape', 'slot' => 2],
    ['dest' => 'public/assets/images/categories/catering/1.jpg', 'query' => 'buffet catering food', 'orientation' => 'landscape', 'slot' => 0],
    ['dest' => 'public/assets/images/categories/catering/2.jpg', 'query' => 'buffet catering food', 'orientation' => 'landscape', 'slot' => 1],
    ['dest' => 'public/assets/images/categories/catering/3.jpg', 'query' => 'buffet catering food', 'orientation' => 'landscape', 'slot' => 2],
    ['dest' => 'public/assets/images/categories/photography/1.jpg', 'query' => 'photographer wedding camera', 'orientation' => 'landscape', 'slot' => 0],
    ['dest' => 'public/assets/images/categories/photography/2.jpg', 'query' => 'photographer wedding camera', 'orientation' => 'landscape', 'slot' => 1],
    ['dest' => 'public/assets/images/categories/photography/3.jpg', 'query' => 'photographer wedding camera', 'orientation' => 'landscape', 'slot' => 2],
    ['dest' => 'public/assets/images/categories/decor-styling/1.jpg', 'query' => 'wedding flowers table decor', 'orientation' => 'landscape', 'slot' => 0],
    ['dest' => 'public/assets/images/categories/decor-styling/2.jpg', 'query' => 'wedding flowers table decor', 'orientation' => 'landscape', 'slot' => 1],
    ['dest' => 'public/assets/images/categories/decor-styling/3.jpg', 'query' => 'wedding flowers table decor', 'orientation' => 'landscape', 'slot' => 2],
    ['dest' => 'public/assets/images/categories/music-entertainment/1.jpg', 'query' => 'live band stage performance', 'orientation' => 'landscape', 'slot' => 0],
    ['dest' => 'public/assets/images/categories/music-entertainment/2.jpg', 'query' => 'live band stage performance', 'orientation' => 'landscape', 'slot' => 1],
    ['dest' => 'public/assets/images/categories/music-entertainment/3.jpg', 'query' => 'live band stage performance', 'orientation' => 'landscape', 'slot' => 2],
    ['dest' => 'public/assets/images/categories/cakes-desserts/1.jpg', 'query' => 'wedding cake dessert table', 'orientation' => 'landscape', 'slot' => 0],
    ['dest' => 'public/assets/images/categories/cakes-desserts/2.jpg', 'query' => 'wedding cake dessert table', 'orientation' => 'landscape', 'slot' => 1],
    ['dest' => 'public/assets/images/categories/cakes-desserts/3.jpg', 'query' => 'wedding cake dessert table', 'orientation' => 'landscape', 'slot' => 2],
    ['dest' => 'public/assets/images/categories/beauty-services/1.jpg', 'query' => 'makeup artist bridal', 'orientation' => 'landscape', 'slot' => 0],
    ['dest' => 'public/assets/images/categories/beauty-services/2.jpg', 'query' => 'makeup artist bridal', 'orientation' => 'landscape', 'slot' => 1],
    ['dest' => 'public/assets/images/categories/beauty-services/3.jpg', 'query' => 'makeup artist bridal', 'orientation' => 'landscape', 'slot' => 2],
    ['dest' => 'public/assets/images/categories/party-rentals/1.jpg', 'query' => 'banquet tables chairs event rental', 'orientation' => 'landscape', 'slot' => 0],
    ['dest' => 'public/assets/images/categories/party-rentals/2.jpg', 'query' => 'banquet tables chairs event rental', 'orientation' => 'landscape', 'slot' => 1],
    ['dest' => 'public/assets/images/categories/party-rentals/3.jpg', 'query' => 'banquet tables chairs event rental', 'orientation' => 'landscape', 'slot' => 2],
    ['dest' => 'public/assets/images/categories/lights-sound/1.jpg', 'query' => 'stage lighting speakers dj', 'orientation' => 'landscape', 'slot' => 0],
    ['dest' => 'public/assets/images/categories/lights-sound/2.jpg', 'query' => 'stage lighting speakers dj', 'orientation' => 'landscape', 'slot' => 1],
    ['dest' => 'public/assets/images/categories/lights-sound/3.jpg', 'query' => 'stage lighting speakers dj', 'orientation' => 'landscape', 'slot' => 2],
    ['dest' => 'public/assets/images/categories/coordination/1.jpg', 'query' => 'event planner clipboard', 'orientation' => 'landscape', 'slot' => 0],
    ['dest' => 'public/assets/images/categories/coordination/2.jpg', 'query' => 'event planner clipboard', 'orientation' => 'landscape', 'slot' => 1],
    ['dest' => 'public/assets/images/categories/coordination/3.jpg', 'query' => 'event planner clipboard', 'orientation' => 'landscape', 'slot' => 2],
    ['dest' => 'public/assets/images/categories/graduation/2.jpg', 'query' => 'graduation celebration cap', 'orientation' => 'landscape', 'slot' => 0],
    ['dest' => 'public/assets/images/categories/other/1.jpg', 'query' => 'celebration sparklers evening', 'orientation' => 'landscape', 'slot' => 0],
    ['dest' => 'public/assets/images/categories/other/2.jpg', 'query' => 'festive string lights outdoor party', 'orientation' => 'landscape', 'slot' => 0],
    ['dest' => 'public/assets/images/categories/other/3.jpg', 'query' => 'champagne toast celebration', 'orientation' => 'landscape', 'slot' => 0],
];

/**
 * Performs an HTTP GET request and returns body + failure reason.
 *
 * @return array{body: ?string, error: ?string}
 */
function httpGet(string $url, array $headers = []): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_USERAGENT => 'Salo-ImageFetcher/1.0',
        CURLOPT_HTTPHEADER => $headers,
    ]);
    $body = curl_exec($ch);
    $curlError = curl_error($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($body === false) {
        return ['body' => null, 'error' => $curlError ?: 'Network request failed'];
    }
    if ($code < 200 || $code >= 300) {
        return ['body' => null, 'error' => "HTTP {$code}"];
    }

    return ['body' => $body, 'error' => null];
}

function isValidJpeg(string $path): bool
{
    if (!is_file($path) || filesize($path) <= 10240) {
        return false;
    }
    $info = @getimagesize($path);
    return is_array($info) && ($info[2] ?? 0) === IMAGETYPE_JPEG;
}

$credits = [];
$failed = [];
$downloaded = 0;
$skipped = 0;
$queryCache = [];
$lastError = null;

foreach ($targets as $item) {
    $fullDest = $root . '/' . $item['dest'];
    if (isValidJpeg($fullDest)) {
        $skipped++;
        continue;
    }
    @mkdir(dirname($fullDest), 0755, true);

    if ($accessKey === '') {
        $failed[] = $item['dest'];
        $lastError ??= 'UNSPLASH_ACCESS_KEY is not set';
        continue;
    }

    $cacheKey = $item['query'] . '|' . $item['orientation'];
    if (!array_key_exists($cacheKey, $queryCache)) {
        $apiUrl = 'https://api.unsplash.com/search/photos?query=' . rawurlencode($item['query'])
            . '&orientation=' . $item['orientation'] . '&per_page=5';
        $res = httpGet($apiUrl, ['Authorization: Client-ID ' . $accessKey, 'Accept-Version: v1']);
        if ($res['body'] === null) {
            $queryCache[$cacheKey] = null;
            $lastError = $res['error'];
            $failed[] = $item['dest'];
            if ($downloaded === 0) {
                break;
            }
            continue;
        }
        $data = json_decode($res['body'], true);
        $queryCache[$cacheKey] = is_array($data['results'] ?? null) ? $data['results'] : [];
    }

    $results = $queryCache[$cacheKey];
    if (!$results) {
        $failed[] = $item['dest'];
        $lastError ??= 'Empty Unsplash search results';
        continue;
    }

    $photo = $results[$item['slot']] ?? $results[0];
    $saved = false;
    if (!empty($photo['urls']['regular'])) {
        $imgUrl = $photo['urls']['regular'] . (str_contains($photo['urls']['regular'], '?') ? '&' : '?') . 'w=900&q=80';
        $imgRes = httpGet($imgUrl);
        if ($imgRes['body'] !== null) {
            file_put_contents($fullDest, $imgRes['body']);
            if (isValidJpeg($fullDest)) {
                $saved = true;
                $downloaded++;
                if (!empty($photo['links']['download_location'])) {
                    httpGet($photo['links']['download_location'], ['Authorization: Client-ID ' . $accessKey]);
                }
                $credits[] = sprintf(
                    '- `%s` — Photo by %s (%s)',
                    $item['dest'],
                    $photo['user']['name'] ?? 'Unsplash Photographer',
                    $photo['links']['html'] ?? 'https://unsplash.com'
                );
            } else {
                @unlink($fullDest);
                $lastError = 'Downloaded file was not a valid JPEG';
            }
        } else {
            $lastError = $imgRes['error'];
        }
    }

    if (!$saved) {
        $failed[] = $item['dest'];
        if ($downloaded === 0) {
            break;
        }
    }
}

if ($credits) {
    $creditsPath = $root . '/public/assets/images/CREDITS.md';
    file_put_contents($creditsPath, "\n## Downloaded Unsplash Photos\n" . implode("\n", $credits) . "\n", FILE_APPEND);
}

$missingCount = count(array_filter(
    $targets,
    static fn (array $t): bool => !isValidJpeg($root . '/' . $t['dest'])
));

echo "Summary: downloaded {$downloaded}, skipped {$skipped} existing JPEGs, remaining missing {$missingCount}.\n";
if ($lastError) {
    echo "Cause: {$lastError}.\n";
}
if ($missingCount > 0) {
    echo "One-time setup:\n";
    echo "1. Sign in or register at https://unsplash.com/developers and create a free demo app.\n";
    echo "2. Copy the Access Key from your app dashboard.\n";
    echo "3. Add UNSPLASH_ACCESS_KEY=your_key_here to .env in the project root (or pass it inline).\n";
    echo "Run: UNSPLASH_ACCESS_KEY=xxxx php scripts/fetch-images.php\n";
}
