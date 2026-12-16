<?php

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/../config/database.php';

if (!defined('APP_NAME')) {
    define('APP_NAME', 'Salo');
}

function h(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function renderBrandWordmark(): string
{
    return h(APP_NAME) . '<span>.</span>';
}

function renderBreadcrumbs(array $items): void
{
    if (!$items) {
        return;
    }

    $role = $_SESSION['user']['role'] ?? null;
    $breadcrumbRoot = match ($role) {
        'customer' => ['label' => 'Home', 'href' => '/index.html'],
        'provider' => ['label' => 'Provider Portal', 'href' => '/provider/provider.php'],
        'admin' => ['label' => 'Admin', 'href' => '/admin/admin.php'],
        default => null,
    };

    if ($breadcrumbRoot !== null) {
        $firstLabel = $items[0]['label'] ?? null;
        if ($firstLabel === 'Home') {
            $items[0] = $breadcrumbRoot;
        } elseif ($firstLabel === $breadcrumbRoot['label']) {
            $items[0]['href'] = $breadcrumbRoot['href'];
        } else {
            array_unshift($items, $breadcrumbRoot);
        }

        if (
            $role === 'customer'
            && ($items[array_key_last($items)]['label'] ?? null) === $breadcrumbRoot['label']
        ) {
            $items = [end($items)];
        }
    }

    echo '<nav class="workflow-breadcrumbs" aria-label="Breadcrumb"><ol>';
    $lastIndex = count($items) - 1;
    foreach ($items as $index => $item) {
        echo '<li>';
        if ($index === $lastIndex) {
            echo '<span aria-current="page">' . h($item['label']) . '</span>';
        } else {
            echo '<a href="' . h($item['href']) . '">' . h($item['label']) . '</a>';
        }
        echo '</li>';
    }
    echo '</ol></nav>';
}

function redirect(string $path): never
{
    header('Location: ' . $path, true, 302);
    exit;
}

function setFlash(string $type, string $message): void
{
    $_SESSION['flash'][$type] = $message;
}

function getFlash(string $type): ?string
{
    if (!isset($_SESSION['flash'][$type])) {
        return null;
    }

    $message = (string) $_SESSION['flash'][$type];
    unset($_SESSION['flash'][$type]);

    return $message;
}

function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verifyCsrfToken(): bool
{
    $submittedToken = $_POST['csrf_token'] ?? '';

    return is_string($submittedToken)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $submittedToken);
}

function roleHome(string $role): string
{
    return match ($role) {
        'provider' => '/provider/provider.php',
        'admin' => '/admin/admin.php',
        default => '/index.html',
    };
}

function getActualRole(?array $user = null): string
{
    $user ??= $_SESSION['user'] ?? null;
    if (!is_array($user)) {
        return '';
    }

    return (string) ($user['actual_role'] ?? $user['role'] ?? '');
}

function canSwitchToRegularView(?array $user = null): bool
{
    return in_array(getActualRole($user), ['provider', 'admin'], true);
}

function isViewingAsRegular(?array $user = null): bool
{
    $user ??= $_SESSION['user'] ?? null;
    if (!is_array($user)) {
        return false;
    }

    return canSwitchToRegularView($user) && (($user['role'] ?? '') === 'customer');
}

function switchUserView(string $targetView): string
{
    $user = requireAuth();
    $actualRole = getActualRole($user);

    if (!canSwitchToRegularView($user)) {
        throw new RuntimeException('Only providers and administrators can switch views.');
    }

    if ($targetView === 'customer') {
        $_SESSION['user']['view_role'] = 'customer';
        $_SESSION['user']['role'] = 'customer';
        return '/index.html';
    }

    unset($_SESSION['user']['view_role']);
    $_SESSION['user']['role'] = $actualRole;
    return roleHome($actualRole);
}

function requireAuth(): array
{
    if (empty($_SESSION['user']['user_id'])) {
        setFlash('error', 'Please sign in to continue.');
        redirect('/auth/login.html');
    }

    try {
        $stmt = getDbConnection()->prepare(
            'SELECT a.account_status, a.role, a.email, u.first_name, u.last_name
             FROM ACCOUNT a
             INNER JOIN `USER` u ON u.user_id = a.user_id
             WHERE a.user_id = :user_id
             LIMIT 1'
        );
        $stmt->execute([':user_id' => $_SESSION['user']['user_id']]);
        $account = $stmt->fetch();
    } catch (PDOException $e) {
        error_log('Session account check failed: ' . $e->getMessage());
        setFlash('error', 'We could not verify your account. Please sign in again.');
        logoutCurrentUser();
        redirect('/auth/login.html');
    }

    if (!$account || $account['account_status'] !== 'active') {
        logoutCurrentUser();
        setFlash('error', 'This account is suspended or no longer active.');
        redirect('/auth/login.html');
    }

    if ($account['role'] === 'admin') {
        try {
            $adminCheck = getDbConnection()->prepare(
                'SELECT admin_level FROM ADMIN WHERE user_id = :user_id LIMIT 1'
            );
            $adminCheck->execute([':user_id' => $_SESSION['user']['user_id']]);
            $adminLevel = $adminCheck->fetchColumn();
            if (!$adminLevel) {
                logoutCurrentUser();
                setFlash('error', 'This administrator account is not configured correctly.');
                redirect('/auth/login.html');
            }
            $_SESSION['user']['admin_level'] = $adminLevel;
        } catch (PDOException $e) {
            error_log('Administrator profile check failed: ' . $e->getMessage());
            logoutCurrentUser();
            setFlash('error', 'We could not verify your administrator access. Please sign in again.');
            redirect('/auth/login.html');
        }
    }

    $_SESSION['user']['actual_role'] = $account['role'];
    if (
        in_array($account['role'], ['provider', 'admin'], true)
        && ($_SESSION['user']['view_role'] ?? null) === 'customer'
    ) {
        $_SESSION['user']['role'] = 'customer';
    } else {
        unset($_SESSION['user']['view_role']);
        $_SESSION['user']['role'] = $account['role'];
    }
    $_SESSION['user']['email'] = $account['email'];
    $_SESSION['user']['first_name'] = $account['first_name'];
    $_SESSION['user']['last_name'] = $account['last_name'];

    return $_SESSION['user'];
}

function requireRole(array $allowedRoles): array
{
    $user = requireAuth();

    if (!in_array($user['role'], $allowedRoles, true)) {
        setFlash('error', 'You do not have permission to view that page.');
        redirect(roleHome($user['role']));
    }

    return $user;
}

function requireSuperadmin(): array
{
    $user = requireRole(['admin']);

    try {
        $stmt = getDbConnection()->prepare(
            'SELECT a.admin_id, a.admin_level
             FROM ADMIN a
             INNER JOIN ACCOUNT ac ON ac.user_id = a.user_id
             WHERE a.user_id = :user_id
               AND ac.role = \'admin\'
               AND ac.account_status = \'active\'
             LIMIT 1'
        );
        $stmt->execute([':user_id' => $user['user_id']]);
        $admin = $stmt->fetch();
    } catch (PDOException $e) {
        error_log('Superadmin permission check failed: ' . $e->getMessage());
        setFlash('error', 'Administrator permissions are temporarily unavailable.');
        redirect('/admin/admin.php');
    }

    if (!$admin || $admin['admin_level'] !== 'superadmin') {
        setFlash('error', 'Only Superadmins can manage administrator accounts.');
        redirect('/admin/admin.php');
    }

    $user['admin_id'] = (int) $admin['admin_id'];
    $user['admin_level'] = $admin['admin_level'];

    return $user;
}

function getOwnedCustomerEvent(PDO $pdo, int $eventId, int $userId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT e.event_id, e.customer_user_id, e.event_type_id, e.event_name,
                e.event_description, e.event_date, e.event_location, e.guest_count,
                e.event_status, e.visibility, e.requires_approval, et.type_name
         FROM `EVENT` e
         INNER JOIN EVENT_TYPE et ON et.event_type_id = e.event_type_id
         WHERE e.event_id = :event_id
           AND e.customer_user_id = :user_id
           AND e.deleted_at IS NULL
         LIMIT 1'
    );
    $stmt->execute([
        ':event_id' => $eventId,
        ':user_id' => $userId,
    ]);

    return $stmt->fetch() ?: null;
}

function logoutCurrentUser(): void
{
    $_SESSION = [];
    session_regenerate_id(true);
    unset($_SESSION['user'], $_SESSION['csrf_token']);
}

function ensureLookupData(PDO $pdo): void
{
    $eventTypes = [
        'Wedding',
        'Birthday',
        'Anniversary',
        'Private Dinner',
        'Baby Shower',
        'Family Gathering',
        'Debut',
        'Reunion',
        'Listening Party',
        'Concert',
        'Org Anniversary',
        'Organization Event',
        'Community Event',
        'Corporate Event',
        'Networking',
        'Fundraiser',
        'Graduation',
        'Other',
    ];
    $categories = [
        'Venues',
        'Catering',
        'Photography',
        'Decoration',
        'Entertainment',
        'Cakes & Desserts',
        'Other',
    ];

    $eventStmt = $pdo->prepare(
        'INSERT INTO EVENT_TYPE (type_name) VALUES (:name)
         ON DUPLICATE KEY UPDATE type_name = VALUES(type_name)'
    );
    foreach ($eventTypes as $eventType) {
        $eventStmt->execute([':name' => $eventType]);
    }

    $categoryStmt = $pdo->prepare(
        'INSERT INTO LISTING_CATEGORY (category_name) VALUES (:name)
         ON DUPLICATE KEY UPDATE category_name = VALUES(category_name)'
    );
    foreach ($categories as $category) {
        $categoryStmt->execute([':name' => $category]);
    }
}

function formatPrice(mixed $price, string $pricingType): string
{
    $suffixes = [
        'fixed' => ' / event',
        'per_hour' => ' / hour',
        'per_guest' => ' / guest',
        'custom' => ' (est.)',
    ];

    return '₱' . number_format((float) $price, 2) . ($suffixes[$pricingType] ?? '');
}

function formatBookingPrice(mixed $agreedPrice, string $pricingType): string
{
    $formatted = '₱' . number_format((float) $agreedPrice, 2);
    if ($pricingType === 'custom' || $pricingType === 'per_guest') {
        return $formatted . ' (est.)';
    }

    return $formatted;
}

/**
 * Compute an estimated total for a list of selected/booked services.
 *
 * @param array<int, array<string, mixed>> $items
 * @return array{total: float, has_variable_rates: bool, formatted: string}
 */
function calculateSelectionEstimate(array $items, int $guestCount = 0): array
{
    $total = 0.0;
    $hasVariableRates = false;

    foreach ($items as $item) {
        $price = (float) ($item['agreed_price'] ?? $item['price'] ?? 0);
        $pricingType = (string) ($item['pricing_type'] ?? 'fixed');

        if (isset($item['agreed_price'])) {
            $total += $price;
            if (in_array($pricingType, ['custom', 'per_guest'], true)) {
                $hasVariableRates = true;
            }
            continue;
        }

        if ($pricingType === 'fixed') {
            $total += $price;
        } elseif ($pricingType === 'per_guest' && $guestCount > 0) {
            $total += $price * $guestCount;
            $hasVariableRates = true;
        } else {
            // per_hour without chosen hours, per_guest without guest count, or custom
            $total += $price;
            $hasVariableRates = true;
        }
    }

    $formatted = '₱' . number_format($total, 2) . ($hasVariableRates ? ' (est.)' : '');

    return [
        'total' => $total,
        'has_variable_rates' => $hasVariableRates,
        'formatted' => $formatted,
    ];
}

function categoryImageMap(): array
{
    return [
        // Service categories
        'photography' => ['photography/1.jpg', 'photography/2.jpg', 'photography/3.jpg'],
        'catering' => ['catering/1.jpg', 'catering/2.jpg', 'catering/3.jpg'],
        'music' => ['music-entertainment/1.jpg', 'music-entertainment/2.jpg', 'music-entertainment/3.jpg'],
        'entertainment' => ['music-entertainment/1.jpg', 'music-entertainment/2.jpg', 'music-entertainment/3.jpg'],
        'beauty' => ['beauty-services/1.jpg', 'beauty-services/2.jpg', 'beauty-services/3.jpg'],
        'venue' => ['venues/1.jpg', 'venues/2.jpg', 'venues/3.jpg'],
        'decor' => ['decor-styling/1.jpg', 'decor-styling/2.jpg', 'decor-styling/3.jpg'],
        'decoration' => ['decor-styling/1.jpg', 'decor-styling/2.jpg', 'decor-styling/3.jpg'],
        'cake' => ['cakes-desserts/1.jpg', 'cakes-desserts/2.jpg', 'cakes-desserts/3.jpg'],
        'cakes & desserts' => ['cakes-desserts/1.jpg', 'cakes-desserts/2.jpg', 'cakes-desserts/3.jpg'],
        'cakes and desserts' => ['cakes-desserts/1.jpg', 'cakes-desserts/2.jpg', 'cakes-desserts/3.jpg'],
        'dessert' => ['cakes-desserts/1.jpg', 'cakes-desserts/2.jpg', 'cakes-desserts/3.jpg'],
        'light' => ['lights-sound/1.jpg', 'lights-sound/2.jpg', 'lights-sound/3.jpg'],
        'sound' => ['lights-sound/1.jpg', 'lights-sound/2.jpg', 'lights-sound/3.jpg'],
        'party rental' => ['party-rentals/1.jpg', 'party-rentals/2.jpg', 'party-rentals/3.jpg'],
        'coordination' => ['coordination/1.jpg', 'coordination/2.jpg', 'coordination/3.jpg'],
        // Event types
        'birthday' => ['birthday/1.jpg', 'birthday/2.jpg', 'birthday/3.jpg'],
        'wedding' => ['wedding/1.jpg', 'wedding/2.jpg', 'wedding/3.jpg'],
        'anniversary' => ['anniversary/1.jpg', 'anniversary/2.jpg', 'anniversary/3.jpg'],
        'private dinner' => ['private-dinner/1.jpg', 'private-dinner/2.jpg', 'private-dinner/3.jpg'],
        'baby shower' => ['baby-shower/1.jpg', 'baby-shower/2.jpg', 'baby-shower/3.jpg'],
        'family gathering' => ['family-gathering/1.jpg', 'family-gathering/2.jpg', 'family-gathering/3.jpg'],
        'corporate event' => ['corporate-event/1.jpg', 'corporate-event/2.jpg', 'corporate-event/3.jpg'],
        'graduation' => ['graduation/1.jpg', 'graduation/2.jpg', 'graduation/3.jpg'],
        'debut' => ['debut/1.jpg', 'debut/2.jpg', 'debut/3.jpg'],
        'reunion' => ['family-gathering/1.jpg', 'family-gathering/2.jpg', 'family-gathering/3.jpg'],
        'listening party' => ['music-entertainment/1.jpg', 'music-entertainment/2.jpg', 'music-entertainment/3.jpg'],
        'concert' => ['music-entertainment/1.jpg', 'music-entertainment/2.jpg', 'music-entertainment/3.jpg'],
        'org anniversary' => ['corporate-event/1.jpg', 'corporate-event/2.jpg', 'corporate-event/3.jpg'],
        'organization' => ['corporate-event/1.jpg', 'corporate-event/2.jpg', 'corporate-event/3.jpg'],
        'community' => ['other/1.jpg', 'other/2.jpg', 'other/3.jpg'],
        'networking' => ['corporate-event/1.jpg', 'corporate-event/2.jpg', 'corporate-event/3.jpg'],
        'fundraiser' => ['other/1.jpg', 'other/2.jpg', 'other/3.jpg'],
        'other' => ['other/1.jpg', 'other/2.jpg', 'other/3.jpg'],
    ];
}

function categoryImagePath(string $category, ?string $customPath = null, int $itemId = 0): ?string
{
    $legacyDefaults = [
        'assets/images/categories/venue.jpg',
        'assets/images/categories/catering.jpg',
        'assets/images/categories/photography.jpg',
        'assets/images/categories/decor.jpg',
        'assets/images/categories/entertainment.jpg',
        'assets/images/categories/cakes-desserts.jpg',
        'assets/images/categories/beauty.jpg',
        'assets/images/categories/birthday.jpg',
        'assets/images/categories/wedding.jpg',
        'assets/images/categories/private-dinner.jpg',
        'assets/images/categories/graduation.jpg',
    ];
    $normalizedCustom = $customPath !== null ? ltrim(trim($customPath), '/') : '';

    if (
        $normalizedCustom !== ''
        && !in_array(strtolower($normalizedCustom), $legacyDefaults, true)
        && preg_match('#^assets/images/[a-z0-9][a-z0-9._-]*(?:/[a-z0-9][a-z0-9._-]*)*\.(?:jpg|jpeg|png|webp)$#i', $normalizedCustom)
        && is_file(__DIR__ . '/../public/' . $normalizedCustom)
    ) {
        return '/' . $normalizedCustom;
    }

    $categoryKey = strtolower(trim($category));
    foreach (categoryImageMap() as $term => $images) {
        if (str_contains($categoryKey, $term)) {
            $count = count($images);
            $start = abs($itemId) % $count;
            for ($offset = 0; $offset < $count; $offset++) {
                $path = $images[($start + $offset) % $count];
                if (is_file(__DIR__ . '/../public/assets/images/categories/' . $path)) {
                    return '/assets/images/categories/' . $path;
                }
            }
            for ($offset = 0; $offset < $count; $offset++) {
                $path = $images[($start + $offset) % $count];
                $svgPath = preg_replace('/\.jpg$/i', '.svg', $path);
                if ($svgPath && is_file(__DIR__ . '/../public/assets/images/categories/' . $svgPath)) {
                    return '/assets/images/categories/' . $svgPath;
                }
            }
        }
    }

    foreach (['other/1.jpg', 'other/1.svg'] as $fallback) {
        if (is_file(__DIR__ . '/../public/assets/images/categories/' . $fallback)) {
            return '/assets/images/categories/' . $fallback;
        }
    }

    return null;
}

function heroImagePath(string $name): ?string
{
    foreach ([$name . '.jpg', $name . '.svg'] as $candidate) {
        if (is_file(__DIR__ . '/../public/assets/images/hero/' . $candidate)) {
            return '/assets/images/hero/' . $candidate;
        }
    }

    return null;
}

function categoryImageAlt(string $category): string
{
    return trim($category) . ' service';
}

function eventImagePath(string $type, int $eventId = 0): ?string
{
    return categoryImagePath($type, null, $eventId);
}

function eventImageAlt(string $type): string
{
    return trim($type) . ' celebration';
}

function bookingStatusLabel(string $status): string
{
    return match ($status) {
        'pending' => 'Booking request sent',
        'pending_changes_requested' => 'Booking request sent (changes requested)',
        'confirmed' => 'Confirmed by provider',
        'rejected' => 'Declined',
        'cancelled' => 'Cancelled',
        'completed' => 'Completed',
        default => ucfirst($status),
    };
}

function bookingStatusClass(string $status): string
{
    return $status === 'pending_changes_requested' ? 'pending' : $status;
}

function paymentStatusLabel(string $status): string
{
    return match ($status) {
        'cash_due' => 'Due at meetup',
        'proof_submitted' => 'Proof submitted (awaiting review)',
        'pending' => 'Pending',
        'paid' => 'Paid',
        'rejected' => 'Proof rejected',
        'failed' => 'Failed',
        'refunded' => 'Refunded',
        default => ucfirst($status),
    };
}

function paymentStatusClass(string $status): string
{
    return match ($status) {
        'paid' => 'confirmed',
        'cash_due', 'proof_submitted', 'pending' => 'pending',
        'rejected', 'failed' => 'cancelled',
        'refunded' => 'inactive',
        default => 'inactive',
    };
}

function paymentMethodLabel(?string $method): string
{
    return match ($method) {
        'Cash on Meetup', 'Cash' => 'Cash on meetup',
        'GCash' => 'GCash (manual verification)',
        null, '' => '—',
        default => $method,
    };
}

function paymentProofStorageDir(): string
{
    return dirname(__DIR__) . '/storage/uploads/payment_proofs';
}

/**
 * Validate and store an uploaded GCash payment proof screenshot outside public/.
 *
 * @param array<string, mixed> $file
 * @return array{ok: bool, filename?: string, error?: string}
 */
function storePaymentProofUpload(array $file, int $bookingId): array
{
    $errorCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errorCode === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => 'Please upload a screenshot of your GCash payment receipt.'];
    }
    if ($errorCode === UPLOAD_ERR_INI_SIZE || $errorCode === UPLOAD_ERR_FORM_SIZE) {
        return ['ok' => false, 'error' => 'The proof screenshot exceeds the maximum allowed size (5 MB).'];
    }
    if ($errorCode !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'The proof screenshot could not be uploaded. Please try again.'];
    }

    $tmpPath = (string) ($file['tmp_name'] ?? '');
    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        return ['ok' => false, 'error' => 'Invalid file upload.'];
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > 5 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Proof screenshot must be between 1 byte and 5 MB.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmpPath);
    $allowedMimes = [
        'image/jpeg' => ['ext' => 'jpg', 'type' => IMAGETYPE_JPEG],
        'image/png' => ['ext' => 'png', 'type' => IMAGETYPE_PNG],
        'image/webp' => ['ext' => 'webp', 'type' => IMAGETYPE_WEBP],
    ];
    if (!is_string($mime) || !isset($allowedMimes[$mime])) {
        return ['ok' => false, 'error' => 'Only JPG, PNG, or WebP screenshots are allowed.'];
    }

    $imageInfo = @getimagesize($tmpPath);
    if (!$imageInfo || (int) ($imageInfo[2] ?? 0) !== $allowedMimes[$mime]['type']) {
        return ['ok' => false, 'error' => 'The uploaded file is not a valid JPG, PNG, or WebP image.'];
    }

    $dir = paymentProofStorageDir();
    if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
        return ['ok' => false, 'error' => 'Upload storage is unavailable. Please try again later.'];
    }

    $filename = sprintf('proof_%d_%s.%s', $bookingId, bin2hex(random_bytes(16)), $allowedMimes[$mime]['ext']);
    $destination = $dir . '/' . $filename;
    if (!move_uploaded_file($tmpPath, $destination)) {
        return ['ok' => false, 'error' => 'Failed to save the uploaded proof screenshot.'];
    }
    @chmod($destination, 0640);

    return ['ok' => true, 'filename' => $filename];
}

function deletePaymentProofFile(?string $filename): void
{
    if ($filename === null || trim($filename) === '') {
        return;
    }

    $safeName = basename(trim($filename));
    if ($safeName === '' || !preg_match('/^proof_\d+_[a-f0-9]{32}\.(?:jpg|png|webp)$/', $safeName)) {
        return;
    }

    $fullPath = paymentProofStorageDir() . '/' . $safeName;
    if (is_file($fullPath)) {
        @unlink($fullPath);
    }
}

function notifyActiveAdmins(
    PDO $pdo,
    string $title,
    string $message,
    string $type = 'payment',
    ?string $linkUrl = null
): void {
    $stmt = $pdo->query(
        'SELECT a.user_id
         FROM ADMIN ad
         INNER JOIN ACCOUNT a ON a.user_id = ad.user_id
         WHERE a.role = \'admin\'
           AND a.account_status = \'active\''
    );
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $adminUserId) {
        createNotification($pdo, (int) $adminUserId, $title, $message, $type, $linkUrl);
    }
}

function createNotification(
    PDO $pdo,
    int $userId,
    string $title,
    string $message,
    string $type = 'system',
    ?string $linkUrl = null
): void {
    if ($userId <= 0 || trim($title) === '' || trim($message) === '') {
        return;
    }

    $title = mb_substr(trim($title), 0, 150);
    $message = trim($message);
    $type = mb_substr(trim($type), 0, 50);
    $linkUrl = $linkUrl !== null && trim($linkUrl) !== '' ? mb_substr(trim($linkUrl), 0, 255) : null;

    // Avoid duplicate unread notifications on accidental retries.
    $dupStmt = $pdo->prepare(
        'SELECT notification_id FROM NOTIFICATION
         WHERE user_id = :user_id
           AND title = :title
           AND message = :message
           AND is_read = 0
           AND created_at >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)
         LIMIT 1'
    );
    $dupStmt->execute([
        ':user_id' => $userId,
        ':title' => $title,
        ':message' => $message,
    ]);
    if ($dupStmt->fetchColumn()) {
        return;
    }

    $stmt = $pdo->prepare(
        'INSERT INTO NOTIFICATION (user_id, title, message, notification_type, link_url, is_read)
         VALUES (:user_id, :title, :message, :notification_type, :link_url, 0)'
    );
    $stmt->execute([
        ':user_id' => $userId,
        ':title' => $title,
        ':message' => $message,
        ':notification_type' => $type,
        ':link_url' => $linkUrl,
    ]);
}

function getUnreadNotificationCount(PDO $pdo, int $userId): int
{
    if ($userId <= 0) {
        return 0;
    }

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM NOTIFICATION WHERE user_id = :user_id AND is_read = 0');
    $stmt->execute([':user_id' => $userId]);

    return (int) $stmt->fetchColumn();
}

function getUserNotifications(PDO $pdo, int $userId, int $limit = 25): array
{
    if ($userId <= 0) {
        return [];
    }

    $stmt = $pdo->prepare(
        'SELECT notification_id, title, message, notification_type, link_url, is_read, created_at
         FROM NOTIFICATION
         WHERE user_id = :user_id
         ORDER BY is_read ASC, created_at DESC, notification_id DESC
         LIMIT :limit'
    );
    $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':limit', max(1, min(100, $limit)), PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}

function defaultEventVisibility(string $typeName): string
{
    $openTypes = [
        'listening party',
        'concert',
        'org anniversary',
        'organization event',
        'community event',
        'corporate event',
        'corporate',
        'networking',
        'fundraiser',
        'other',
    ];

    return in_array(strtolower(trim($typeName)), $openTypes, true) ? 'open' : 'private';
}

function getEventGoingCount(PDO $pdo, int $eventId): int
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM event_participants
         WHERE event_id = :event_id AND status = \'going\''
    );
    $stmt->execute([':event_id' => $eventId]);

    return (int) $stmt->fetchColumn();
}

function findInviteByToken(PDO $pdo, string $token, ?int $expectedEventId = null): ?array
{
    $token = trim($token);
    if ($token === '' || !preg_match('/^[a-f0-9]{32,64}$/i', $token)) {
        return null;
    }

    $sql = 'SELECT id, event_id, invited_user_id, invited_email, token, status, created_at, responded_at
            FROM event_invites
            WHERE token = :token';
    $params = [':token' => $token];
    if ($expectedEventId !== null) {
        $sql .= ' AND event_id = :event_id';
        $params[':event_id'] = $expectedEventId;
    }
    $sql .= ' LIMIT 1';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetch() ?: null;
}

function userHasEventInviteOrParticipation(PDO $pdo, int $eventId, ?array $user): bool
{
    if (!$user || empty($user['user_id'])) {
        return false;
    }

    $userId = (int) $user['user_id'];
    $userEmail = strtolower(trim((string) ($user['email'] ?? '')));

    $partStmt = $pdo->prepare(
        'SELECT 1 FROM event_participants
         WHERE event_id = :event_id AND user_id = :user_id
           AND status IN (\'going\', \'pending_approval\')
         LIMIT 1'
    );
    $partStmt->execute([':event_id' => $eventId, ':user_id' => $userId]);
    if ($partStmt->fetchColumn()) {
        return true;
    }

    $invStmt = $pdo->prepare(
        'SELECT 1 FROM event_invites
         WHERE event_id = :event_id
           AND status IN (\'pending\', \'accepted\')
           AND (invited_user_id = :user_id OR LOWER(invited_email) = :email)
         LIMIT 1'
    );
    $invStmt->execute([
        ':event_id' => $eventId,
        ':user_id' => $userId,
        ':email' => $userEmail,
    ]);

    return (bool) $invStmt->fetchColumn();
}

function inviteMatchesUser(array $invite, ?array $user): bool
{
    if (!$user || empty($user['user_id'])) {
        return false;
    }

    if (!empty($invite['invited_user_id']) && (int) $invite['invited_user_id'] === (int) $user['user_id']) {
        return true;
    }

    $inviteEmail = strtolower(trim((string) ($invite['invited_email'] ?? '')));
    $userEmail = strtolower(trim((string) ($user['email'] ?? '')));

    return $inviteEmail !== '' && $userEmail !== '' && hash_equals($inviteEmail, $userEmail);
}

function acceptInviteForUser(PDO $pdo, array $invite, int $userId, ?string $userEmail = null): array
{
    if ($userEmail === null) {
        $emailStmt = $pdo->prepare('SELECT email FROM ACCOUNT WHERE user_id = :user_id LIMIT 1');
        $emailStmt->execute([':user_id' => $userId]);
        $userEmail = (string) ($emailStmt->fetchColumn() ?: '');
    }

    if (!inviteMatchesUser($invite, ['user_id' => $userId, 'email' => $userEmail])) {
        return ['ok' => false, 'message' => 'This invitation was sent to a different email address.'];
    }

    $eventId = (int) $invite['event_id'];
    $lockEvent = $pdo->prepare(
        'SELECT event_id, customer_user_id, guest_count, event_status, event_date
         FROM `EVENT` WHERE event_id = :event_id AND deleted_at IS NULL FOR UPDATE'
    );
    $lockEvent->execute([':event_id' => $eventId]);
    $event = $lockEvent->fetch();

    if (!$event || !in_array($event['event_status'], ['planning', 'booked'], true) || $event['event_date'] < date('Y-m-d')) {
        return ['ok' => false, 'message' => 'This event is no longer accepting guests.'];
    }
    if ((int) $event['customer_user_id'] === $userId) {
        return ['ok' => false, 'message' => 'You are the organizer of this event.'];
    }
    if ($invite['status'] === 'revoked') {
        return ['ok' => false, 'message' => 'This invitation has been revoked.'];
    }

    $existingPart = $pdo->prepare(
        'SELECT id, status FROM event_participants WHERE event_id = :event_id AND user_id = :user_id LIMIT 1 FOR UPDATE'
    );
    $existingPart->execute([':event_id' => $eventId, ':user_id' => $userId]);
    $participant = $existingPart->fetch();

    $alreadyGoing = $participant && $participant['status'] === 'going';
    if (!$alreadyGoing) {
        $goingCount = getEventGoingCount($pdo, $eventId);
        if ($goingCount >= (int) $event['guest_count']) {
            return ['ok' => false, 'message' => 'This event has reached its guest capacity.'];
        }
    }

    if ($participant) {
        $pdo->prepare(
            'UPDATE event_participants SET status = \'going\', joined_at = CURRENT_TIMESTAMP WHERE id = :id'
        )->execute([':id' => $participant['id']]);
    } else {
        $pdo->prepare(
            'INSERT INTO event_participants (event_id, user_id, status) VALUES (:event_id, :user_id, \'going\')'
        )->execute([':event_id' => $eventId, ':user_id' => $userId]);
    }

    $pdo->prepare(
        'UPDATE event_invites
         SET status = \'accepted\', invited_user_id = :user_id, responded_at = CURRENT_TIMESTAMP
         WHERE id = :invite_id'
    )->execute([
        ':user_id' => $userId,
        ':invite_id' => $invite['id'],
    ]);

    return ['ok' => true, 'message' => 'Invitation accepted! You are going to this event.'];
}

/**
 * Arrange service listings into pairs by category, ensuring no more than two
 * consecutive cards share the same category whenever other categories remain.
 *
 * @param array<int, array<string, mixed>> $listings
 * @return array<int, array<string, mixed>>
 */
function arrangeListingsInCategoryPairs(array $listings): array
{
    if (count($listings) <= 2) {
        return $listings;
    }

    $queues = [];
    $categoryOrder = [];

    foreach ($listings as $listing) {
        $key = isset($listing['category_id'])
            ? 'id:' . (int) $listing['category_id']
            : 'name:' . strtolower(trim((string) ($listing['category_name'] ?? '')));

        if (!isset($queues[$key])) {
            $queues[$key] = [];
            $categoryOrder[] = $key;
        }
        $queues[$key][] = $listing;
    }

    if (count($queues) <= 1) {
        return $listings;
    }

    $arranged = [];
    $lastCategoryKey = null;

    while (true) {
        $chosenKey = null;
        $maxRemaining = 0;

        foreach ($categoryOrder as $key) {
            if ($key === $lastCategoryKey || empty($queues[$key])) {
                continue;
            }
            $remaining = count($queues[$key]);
            if ($remaining > $maxRemaining) {
                $maxRemaining = $remaining;
                $chosenKey = $key;
            }
        }

        if ($chosenKey === null) {
            // Only the previous category has remaining items.
            if ($lastCategoryKey !== null && !empty($queues[$lastCategoryKey])) {
                foreach ($queues[$lastCategoryKey] as $item) {
                    $arranged[] = $item;
                }
            }
            break;
        }

        $pair = array_splice($queues[$chosenKey], 0, 2);
        foreach ($pair as $item) {
            $arranged[] = $item;
        }
        $lastCategoryKey = $chosenKey;
    }

    return $arranged;
}
