<?php
/**
 * Shared HTML document head and top navigation header.
 *
 * Expected optional variables before requiring this file:
 * - string $pageTitle  Document <title> (defaults to APP_NAME)
 * - string $bodyClass  Optional <body> class (e.g. 'dashboard-body')
 * - string $navMode    'auto' | 'guest-home' | 'guest' | 'auth' (defaults to 'auto')
 * - array  $authAction Optional ['href' => string, 'label' => string] for auth header button
 */

$pageTitle = $pageTitle ?? APP_NAME;
$bodyClass = trim((string) ($bodyClass ?? ''));
$navMode = $navMode ?? 'auto';
$headerUser = $_SESSION['user'] ?? null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h($pageTitle) ?></title>

    <link rel="icon" type="image/svg+xml" href="/assets/images/favicon.svg">
    <link rel="preload" href="/assets/fonts/runtime/Runtime-Regular.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;500;600;700&family=Fraunces:ital,opsz,SOFT,wght@0,9..144,0,500;1,9..144,0,500&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="/assets/css/style.css">
    <script src="/assets/js/main.js" defer></script>
    <?php if ($navMode === 'guest-home' || !empty($loadDiscoverScript)): ?>
        <script src="/assets/js/discover.js" defer></script>
    <?php endif; ?>
    <?php if ($navMode === 'auth'): ?>
        <script src="/assets/js/auth.js" defer></script>
    <?php endif; ?>
</head>
<body<?= $bodyClass !== '' ? ' class="' . h($bodyClass) . '"' : '' ?>>
<?php if ($navMode === 'auth'): ?>
    <header>
        <div class="container">
            <nav aria-label="Authentication navigation">
                <a href="/index.html" class="logo"><?= renderBrandWordmark() ?></a>
                <?php if (!empty($authAction['href']) && !empty($authAction['label'])): ?>
                    <div class="nav-buttons">
                        <a href="<?= h($authAction['href']) ?>" class="btn btn-outline"><?= h($authAction['label']) ?></a>
                    </div>
                <?php endif; ?>
            </nav>
        </div>
    </header>
<?php elseif ($headerUser): ?>
    <?php require __DIR__ . '/navbar_customer.php'; ?>
<?php elseif ($navMode === 'guest-home'): ?>
    <header>
        <div class="container">
            <nav class="guest-nav" aria-label="Main navigation">
                <button class="guest-menu-toggle" type="button" aria-label="Open navigation menu"
                        aria-expanded="false" aria-controls="guest-mobile-menu"
                        data-open-label="Open navigation menu" data-close-label="Close navigation menu">
                    <span></span><span></span><span></span>
                </button>
                <a href="/index.html" class="logo"><?= renderBrandWordmark() ?></a>
                <div class="nav-links">
                    <a href="/index.html">Home</a>
                    <a href="#discover">Discover</a>
                    <a href="#featured">Explore Services</a>
                    <a href="#how-it-works">How It Works</a>
                </div>
                <div class="nav-buttons">
                    <a href="/auth/login.html" class="btn btn-outline">Log In</a>
                    <a href="/auth/register.html" class="btn btn-primary">Get Started</a>
                </div>
            </nav>
            <div class="guest-mobile-menu" id="guest-mobile-menu" hidden>
                <a href="/index.html">Home</a>
                <a href="#discover">Discover</a>
                <a href="#featured">Explore Services</a>
                <a href="#how-it-works">How It Works</a>
                <a href="/auth/login.html">Log In</a>
                <a href="/auth/register.html">Get Started</a>
            </div>
        </div>
    </header>
<?php else: ?>
    <header>
        <div class="container">
            <nav class="guest-nav" aria-label="Main navigation">
                <button class="guest-menu-toggle" type="button" aria-label="Open navigation menu"
                        aria-expanded="false" aria-controls="guest-mobile-menu"
                        data-open-label="Open navigation menu" data-close-label="Close navigation menu">
                    <span></span><span></span><span></span>
                </button>
                <a href="/index.html" class="logo"><?= renderBrandWordmark() ?></a>
                <div class="nav-links">
                    <a href="/index.html">Home</a>
                    <a href="/customer/services.php">Explore Services</a>
                    <a href="/customer/browse-events.php">Browse Events</a>
                </div>
                <div class="nav-buttons">
                    <a href="/auth/login.html" class="btn btn-outline">Log In</a>
                    <a href="/auth/register.html" class="btn btn-primary">Get Started</a>
                </div>
            </nav>
            <div class="guest-mobile-menu" id="guest-mobile-menu" hidden>
                <a href="/index.html">Home</a>
                <a href="/customer/services.php">Explore Services</a>
                <a href="/customer/browse-events.php">Browse Events</a>
                <a href="/auth/login.html">Log In</a>
                <a href="/auth/register.html">Get Started</a>
            </div>
        </div>
    </header>
<?php endif; ?>
