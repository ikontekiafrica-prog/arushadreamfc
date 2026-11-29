<?php
/**
 * Arusha Dream Football Centre - Dynamic SEO XML Sitemap (Clean Extensionless URLs + Images)
 *
 * Served cleanly at /sitemap.xml via .htaccess rewrite.
 */

declare(strict_types=1);

header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=300');

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443')
    || (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
$host    = $_SERVER['HTTP_HOST'] ?? 'www.arushadreamfc.com';
$isLocal = (bool) preg_match('/^(localhost|127\.0\.0\.1|.*\.test|.*\.local)(:[0-9]+)?$/i', $host);
$baseUrl = $isLocal ? (($isHttps ? 'https://' : 'http://') . $host) : 'https://www.arushadreamfc.com';

// Core active public pages with clean extensionless canonical URLs
$staticPages = [
    ['file' => 'index.html',                   'path' => '/',                       'changefreq' => 'daily',   'priority' => '1.0', 'img' => '/images/client/stadium-full-academy.jpg', 'img_title' => 'Arusha Dream Football Centre Squad at Sheikh Amri Abeid Stadium'],
    ['file' => 'about.html',                   'path' => '/about',                  'changefreq' => 'weekly',  'priority' => '0.9', 'img' => '/images/client/nsc-registration-certificate.jpg', 'img_title' => 'Arusha Dream Football Centre National Sports Council Registration Certificate'],
    ['file' => 'programs.html',                'path' => '/programs',               'changefreq' => 'weekly',  'priority' => '0.9', 'img' => '/images/client/squad-orange-grassroots.jpg', 'img_title' => 'Youth Football Programs Under 5 to 20+Above in Arusha'],
    ['file' => 'matches.html',                 'path' => '/matches',                'changefreq' => 'daily',   'priority' => '0.9', 'img' => '/images/client/match-live-action.jpg', 'img_title' => 'Arusha Dream FC Friendly Matches and Fixtures'],
    ['file' => 'sponsors.html',                'path' => '/sponsors',               'changefreq' => 'weekly',  'priority' => '0.9', 'img' => '/images/client/sponsorship-handover.jpg', 'img_title' => 'Support and Sponsor Arusha Dream Football Centre'],
    ['file' => 'equipment.html',               'path' => '/equipment',              'changefreq' => 'weekly',  'priority' => '0.8', 'img' => '/images/client/gear-match-football.jpg', 'img_title' => 'Football Training Equipment and Uniforms'],
    ['file' => 'join.html',                    'path' => '/join',                   'changefreq' => 'weekly',  'priority' => '0.9', 'img' => '/images/client/squad-blue-u17.jpg', 'img_title' => 'Free Youth Football Enrollment in Arusha Tanzania'],
    ['file' => 'team.html',                    'path' => '/team',                   'changefreq' => 'weekly',  'priority' => '0.8', 'img' => '/images/client/stadium-coaches-lineup.jpg', 'img_title' => 'Arusha Dream Football Centre Leadership and Coaches'],
    ['file' => 'news.html',                    'path' => '/news',                   'changefreq' => 'daily',   'priority' => '0.9', 'img' => '/images/client/squad-yellow-u12-ground.jpg', 'img_title' => 'Arusha Dream FC Latest News and Bulletins'],
    ['file' => 'gallery.html',                 'path' => '/gallery',                'changefreq' => 'weekly',  'priority' => '0.8', 'img' => '/images/client/stadium-full-academy.jpg', 'img_title' => 'Arusha Dream FC Photo Gallery'],
    ['file' => 'safeguarding.html',            'path' => '/safeguarding',           'changefreq' => 'monthly', 'priority' => '0.7', 'img' => '/images/client/logo-official.png', 'img_title' => 'Child Safeguarding and Protection Policy'],
    ['file' => 'visit-tanzania.html',          'path' => '/visit-tanzania',         'changefreq' => 'weekly',  'priority' => '0.8', 'img' => '/images/tourism/kilimanjaro-signature.jpg', 'img_title' => 'Visit Tanzania Mount Kilimanjaro and Northern Safari Circuit'],
    ['file' => 'contact.html',                 'path' => '/contact',                'changefreq' => 'monthly', 'priority' => '0.8', 'img' => '/images/logo.png', 'img_title' => 'Contact Arusha Dream Football Centre'],
    ['file' => 'news-65-players.html',         'path' => '/news-65-players',        'changefreq' => 'monthly', 'priority' => '0.7', 'img' => '/images/client/squad-yellow-u12-ground.jpg', 'img_title' => 'Over 65 Active Young Footballers Enrolled in Arusha'],
    ['file' => 'news-charity-model.html',      'path' => '/news-charity-model',     'changefreq' => 'monthly', 'priority' => '0.7', 'img' => '/images/client/sponsorship-kit-presentation.jpg', 'img_title' => '100% Free Charity Football Model in Arusha'],
    ['file' => 'news-education-football.html', 'path' => '/news-education-football','changefreq' => 'monthly', 'priority' => '0.7', 'img' => '/images/client/stadium-coaches-lineup.jpg', 'img_title' => 'Education-First Youth Football Mentorship'],
    ['file' => 'news-girls-football.html',     'path' => '/news-girls-football',    'changefreq' => 'monthly', 'priority' => '0.7', 'img' => '/images/client/women-team-official.jpg', 'img_title' => 'Empowering Girls and Women in Arusha Football'],
];

$urls = [];
$latestMatchMod = null;
$latestNewsMod  = null;
$dynamicNews    = [];

try {
    require_once __DIR__ . '/portal/config/database.php';
    $pdo = getDB();

    $newsRows = $pdo->query(
        'SELECT slug, title, image_url, published_date, updated_at
         FROM news_articles
         WHERE is_published = 1
         ORDER BY published_date DESC, id DESC'
    )->fetchAll();

    foreach ($newsRows as $row) {
        $slug = trim((string) ($row['slug'] ?? ''));
        if ($slug === '') {
            continue;
        }
        $ts  = strtotime((string) ($row['updated_at'] ?: $row['published_date']));
        $mod = $ts ? date('Y-m-d', $ts) : date('Y-m-d');
        if ($latestNewsMod === null || $mod > $latestNewsMod) {
            $latestNewsMod = $mod;
        }
        $imgPath = ltrim((string) ($row['image_url'] ?? ''), './');
        $dynamicNews[] = [
            'loc'        => $baseUrl . '/news-detail?slug=' . rawurlencode($slug),
            'lastmod'    => $mod,
            'changefreq' => 'monthly',
            'priority'   => '0.7',
            'img'        => $imgPath !== '' ? ($baseUrl . '/' . $imgPath) : '',
            'img_title'  => (string) ($row['title'] ?? 'Arusha Dream FC News'),
        ];
    }

    $mDate = $pdo->query("SELECT MAX(DATE(created_at)) FROM matches WHERE status != 'cancelled'")->fetchColumn();
    if ($mDate) {
        $latestMatchMod = (string) $mDate;
    }
} catch (Throwable $e) {
    // Graceful fallback if DB is temporarily unavailable
}

foreach ($staticPages as $page) {
    $fullPath = __DIR__ . DIRECTORY_SEPARATOR . $page['file'];
    if (!is_file($fullPath)) {
        continue;
    }
    $lastmod = date('Y-m-d', (int) filemtime($fullPath));
    if ($page['file'] === 'index.html') {
        if ($latestMatchMod && $latestMatchMod > $lastmod) $lastmod = $latestMatchMod;
        if ($latestNewsMod && $latestNewsMod > $lastmod) $lastmod = $latestNewsMod;
    } elseif ($page['file'] === 'matches.html' && $latestMatchMod && $latestMatchMod > $lastmod) {
        $lastmod = $latestMatchMod;
    } elseif ($page['file'] === 'news.html' && $latestNewsMod && $latestNewsMod > $lastmod) {
        $lastmod = $latestNewsMod;
    }

    $urls[] = [
        'loc'        => $baseUrl . $page['path'],
        'lastmod'    => $lastmod,
        'changefreq' => $page['changefreq'],
        'priority'   => $page['priority'],
        'img'        => !empty($page['img']) ? ($baseUrl . $page['img']) : '',
        'img_title'  => (string) ($page['img_title'] ?? ''),
    ];
}

foreach ($dynamicNews as $item) {
    $urls[] = $item;
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
foreach ($urls as $u) {
    echo "  <url>\n";
    echo '    <loc>' . htmlspecialchars($u['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</loc>\n";
    echo '    <lastmod>' . htmlspecialchars($u['lastmod'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</lastmod>\n";
    echo '    <changefreq>' . htmlspecialchars($u['changefreq'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</changefreq>\n";
    echo '    <priority>' . htmlspecialchars($u['priority'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</priority>\n";
    if (!empty($u['img'])) {
        echo "    <image:image>\n";
        echo '      <image:loc>' . htmlspecialchars($u['img'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</image:loc>\n";
        if (!empty($u['img_title'])) {
            echo '      <image:title>' . htmlspecialchars($u['img_title'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</image:title>\n";
        }
        echo "    </image:image>\n";
    }
    echo "  </url>\n";
}
echo "</urlset>\n";
