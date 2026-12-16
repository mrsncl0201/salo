<?php

require_once dirname(__DIR__, 2) . '/includes/functions.php';

$user = $_SESSION['user'] ?? null;
$errorMessage = getFlash('error');
$successMessage = getFlash('success');
$warningMessage = getFlash('warning');
$events = [];
$selectedEvent = null;
$listings = [];
$categories = [];
$trayServices = [];
$bookedListingIds = [];
$selectedListingIds = [];
$search = trim((string) ($_GET['q'] ?? $_GET['search'] ?? $_GET['category_name'] ?? ''));
$selectedCategoryId = filter_var($_GET['category_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
$perPage = 12;
$showLimit = filter_var($_GET['show'] ?? null, FILTER_VALIDATE_INT);
$showLimit = $showLimit && $showLimit > $perPage ? $showLimit : $perPage;
$sort = trim((string) ($_GET['sort'] ?? ''));
$dir = strtolower(trim((string) ($_GET['dir'] ?? 'asc')));
if (!in_array($sort, ['', 'location', 'price'], true)) {
    $sort = '';
}
if (!in_array($dir, ['asc', 'desc'], true)) {
    $dir = 'asc';
}
$hasEventParam = array_key_exists('event_id', $_GET);
$eventId = $hasEventParam ? filter_var($_GET['event_id'], FILTER_VALIDATE_INT) : null;
$replaceBookingId = filter_var($_GET['replace_booking_id'] ?? null, FILTER_VALIDATE_INT);
$returnToEditor = ($_GET['return_to_editor'] ?? '') === '1' && $eventId;
$returnQuery = http_build_query(array_filter([
    'q' => $search !== '' ? $search : null,
    'category_id' => $selectedCategoryId ?: null,
    'sort' => $sort !== '' ? $sort : null,
    'dir' => $sort === 'price' ? $dir : null,
    'return_to_editor' => $returnToEditor ? '1' : null,
    'edit_id' => $returnToEditor ? (int) $eventId : null,
]));

try {
    $pdo = getDbConnection();
    $categories = $pdo->query(
        'SELECT c.category_id, c.category_name, COUNT(l.listing_id) AS listing_count
         FROM LISTING_CATEGORY c
         INNER JOIN LISTING l ON l.category_id = c.category_id AND l.listing_status = \'active\'
         INNER JOIN PROVIDER p ON p.provider_id = l.provider_id AND p.registration_status = \'approved\'
         INNER JOIN ACCOUNT a ON a.user_id = p.user_id AND a.account_status = \'active\'
         GROUP BY c.category_id, c.category_name
         ORDER BY c.category_name'
    )->fetchAll();

    if ($user && $user['role'] === 'customer') {
        $eventsStmt = $pdo->prepare(
            'SELECT event_id, event_name, event_date, event_location, guest_count,
                    event_status, type_name
             FROM `EVENT` e
             INNER JOIN EVENT_TYPE et ON et.event_type_id = e.event_type_id
             WHERE customer_user_id = :user_id
               AND deleted_at IS NULL
               AND event_status IN (\'planning\', \'booked\')
               AND event_date >= :today
             ORDER BY event_date'
        );
        $eventsStmt->execute([
            ':user_id' => $user['user_id'],
            ':today' => date('Y-m-d'),
        ]);
        $events = $eventsStmt->fetchAll();

        if ($hasEventParam) {
            if (!$eventId || $eventId < 1) {
                $errorMessage = 'Choose a valid event.';
            } else {
                $selectedEvent = getOwnedCustomerEvent($pdo, (int) $eventId, (int) $user['user_id']);
                if (
                    !$selectedEvent
                    || !in_array($selectedEvent['event_status'], ['planning', 'booked'], true)
                    || $selectedEvent['event_date'] < date('Y-m-d')
                ) {
                    $errorMessage = 'That event is not available for new service requests.';
                    $selectedEvent = null;
                    $eventId = null;
                }

                if ($replaceBookingId && $selectedEvent) {
                    $replaceStmt = $pdo->prepare(
                        'SELECT b.booking_id, b.listing_id, b.booking_status, l.listing_name
                         FROM BOOKING b
                         INNER JOIN `EVENT` e ON e.event_id = b.event_id
                         INNER JOIN LISTING l ON l.listing_id = b.listing_id
                         WHERE b.booking_id = :booking_id
                           AND b.event_id = :event_id
                           AND e.customer_user_id = :user_id
                         LIMIT 1'
                    );
                    $replaceStmt->execute([
                        ':booking_id' => $replaceBookingId,
                        ':event_id' => $eventId,
                        ':user_id' => $user['user_id'],
                    ]);
                    $replaceBooking = $replaceStmt->fetch();
                    if (!$replaceBooking || !in_array($replaceBooking['booking_status'], ['pending', 'pending_changes_requested', 'confirmed'], true)) {
                        $errorMessage = 'That booking is not available to replace.';
                        $replaceBookingId = null;
                    }
                } elseif ($replaceBookingId) {
                    $errorMessage = 'Choose an event before replacing a booking.';
                    $replaceBookingId = null;
                }
            }
        }

        if ($selectedEvent) {
            $eventKey = (string) $selectedEvent['event_id'];
            $selectedListingIds = array_map(
                'intval',
                array_keys($_SESSION['service_selection'][$eventKey] ?? [])
            );
            $bookedStmt = $pdo->prepare(
                'SELECT listing_id FROM BOOKING
                 WHERE event_id = :event_id
                   AND booking_status IN (\'pending\', \'pending_changes_requested\', \'confirmed\')'
            );
            $bookedStmt->execute([':event_id' => $selectedEvent['event_id']]);
            $bookedListingIds = array_map('intval', $bookedStmt->fetchAll(PDO::FETCH_COLUMN));

            if ($selectedListingIds) {
                $placeholders = implode(',', array_fill(0, count($selectedListingIds), '?'));
                $trayStmt = $pdo->prepare(
                    'SELECT l.listing_id, l.listing_name, l.price, l.pricing_type,
                            l.listing_status, p.business_name, p.registration_status, a.account_status
                     FROM LISTING l
                     INNER JOIN PROVIDER p ON p.provider_id = l.provider_id
                     INNER JOIN ACCOUNT a ON a.user_id = p.user_id
                     WHERE l.listing_id IN (' . $placeholders . ')
                     ORDER BY l.listing_name'
                );
                $trayStmt->execute($selectedListingIds);
                $trayServices = $trayStmt->fetchAll();
            }
        }
    } elseif ($hasEventParam && $user) {
        $errorMessage = 'Only customer accounts can add services to an event.';
    } elseif ($hasEventParam && !$user) {
        $errorMessage = 'Sign in as a customer to select an event.';
    }

    $sql = 'SELECT l.listing_id, l.listing_name, l.description, l.price, l.pricing_type,
                   l.location, l.image_path, c.category_name, c.category_id, p.business_name,
                   p.business_description
            FROM LISTING l
            INNER JOIN LISTING_CATEGORY c ON c.category_id = l.category_id
            INNER JOIN PROVIDER p ON p.provider_id = l.provider_id
            INNER JOIN ACCOUNT a ON a.user_id = p.user_id
            WHERE l.listing_status = \'active\'
              AND p.registration_status = \'approved\'
              AND a.account_status = \'active\'';
    $params = [];
    if ($selectedCategoryId) {
        $sql .= ' AND c.category_id = :category_id';
        $params[':category_id'] = $selectedCategoryId;
    }
    if ($search !== '') {
        $sql .= ' AND (l.listing_name LIKE :search_name
                    OR l.description LIKE :search_description
                    OR p.business_name LIKE :search_business
                    OR c.category_name LIKE :search_category
                    OR l.location LIKE :search_location)';
        $needle = '%' . $search . '%';
        $params[':search_name'] = $needle;
        $params[':search_description'] = $needle;
        $params[':search_business'] = $needle;
        $params[':search_category'] = $needle;
        $params[':search_location'] = $needle;
    }

    if ($sort === 'location') {
        $sql .= ' ORDER BY (l.location IS NULL OR l.location = \'\') ASC, l.location ASC, l.listing_name ASC';
    } elseif ($sort === 'price') {
        $sql .= $dir === 'desc'
            ? ' ORDER BY l.price DESC, l.listing_name ASC'
            : ' ORDER BY l.price ASC, l.listing_name ASC';
    } else {
        $sql .= ' ORDER BY l.created_at DESC, l.listing_name ASC';
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $listings = arrangeListingsInCategoryPairs($stmt->fetchAll());
} catch (PDOException $e) {
    error_log('Service browsing database error: ' . $e->getMessage());
    $categories = [];
    $events = [];
    $listings = [];
    $trayServices = [];
    $errorMessage = $errorMessage ?: 'Services are temporarily unavailable. Please try again.';
}

$trayEstimate = calculateSelectionEstimate($trayServices, (int) ($selectedEvent['guest_count'] ?? 0));
$pageTitle = APP_NAME . ' | Explore Services';
$bodyClass = 'dashboard-body';

require dirname(__DIR__, 2) . '/includes/layout/header.php';
?>

    <main id="services" class="dashboard-page<?= $selectedEvent && $trayServices ? ' has-selection-tray' : '' ?>">
        <div class="container page-stack">
            <?php renderBreadcrumbs([['label' => 'Home', 'href' => '/index.html'], ['label' => 'Explore Services']]); ?>
            <?php if ($successMessage): ?><div class="flash-message success" role="status"><?= h($successMessage) ?></div><?php endif; ?>
            <?php if ($errorMessage): ?><div class="flash-message error" role="alert"><?= h($errorMessage) ?></div><?php endif; ?>
            <?php if ($warningMessage): ?><div class="flash-message warning" role="status"><?= h($warningMessage) ?></div><?php endif; ?>
            <div data-service-feedback aria-live="polite"></div>

            <div class="dashboard-hero discovery-hero">
                <div>
                    <h2>Explore services</h2>
                </div>
                <?php if (!$user || $user['role'] !== 'customer'): ?>
                    <a href="events.php#create-event" class="btn btn-outline">Plan an event</a>
                <?php endif; ?>
            </div>

            <?php if ($user && $user['role'] === 'customer' && $selectedEvent): ?>
                <div class="slim-event-bar">
                    <div class="slim-event-pill">
                        <span>
                            <strong><?= $replaceBookingId ? 'Replacing service for:' : 'Booking for:' ?></strong>
                            <?= h($selectedEvent['event_name']) ?> · <?= h(date('M j, Y', strtotime($selectedEvent['event_date']))) ?>
                            <?php if ($replaceBookingId && !empty($replaceBooking)): ?>
                                (replacing <?= h($replaceBooking['listing_name']) ?>)
                            <?php endif; ?>
                        </span>
                        <?php if (!$replaceBookingId): ?>
                            <a class="view-link" href="services.php<?= $search !== '' ? '?q=' . rawurlencode($search) : '' ?>">Change</a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <form method="GET" class="single-search-bar discovery-search-bar">
                <?php if ($selectedEvent): ?><input type="hidden" name="event_id" value="<?= (int) $selectedEvent['event_id'] ?>"><?php endif; ?>
                <?php if ($replaceBookingId): ?><input type="hidden" name="replace_booking_id" value="<?= (int) $replaceBookingId ?>"><?php endif; ?>
                <?php if ($returnToEditor): ?><input type="hidden" name="return_to_editor" value="1"><?php endif; ?>
                <?php if ($selectedCategoryId): ?><input type="hidden" name="category_id" value="<?= (int) $selectedCategoryId ?>"><?php endif; ?>
                <?php if ($sort !== ''): ?><input type="hidden" name="sort" value="<?= h($sort) ?>"><?php endif; ?>
                <?php if ($sort === 'price'): ?><input type="hidden" name="dir" value="<?= h($dir) ?>"><?php endif; ?>
                <input id="search" name="q" type="search" value="<?= h($search) ?>" placeholder="Search services, providers, or places" aria-label="Search services, providers, or places">
                <button class="btn btn-primary" type="submit">Search</button>
            </form>

            <?php
            $baseFilterParams = array_filter([
                'event_id' => $selectedEvent ? (int) $selectedEvent['event_id'] : null,
                'replace_booking_id' => $replaceBookingId ?: null,
                'return_to_editor' => $returnToEditor ? '1' : null,
            ]);
            $clearUrl = 'services.php' . ($baseFilterParams ? '?' . http_build_query($baseFilterParams) : '');
            $activeCategoryName = null;
            foreach ($categories as $catRow) {
                if ((int) $catRow['category_id'] === $selectedCategoryId) {
                    $activeCategoryName = $catRow['category_name'];
                    break;
                }
            }
            $totalListings = count($listings);
            $visibleLimit = min($showLimit, $totalListings);

            $featuredSpotlight = [];
            if ($search === '' && !$selectedCategoryId && $listings) {
                $seenFeaturedCats = [];
                foreach ($listings as $candidate) {
                    $catKey = (int) $candidate['category_id'];
                    if (!isset($seenFeaturedCats[$catKey])) {
                        $seenFeaturedCats[$catKey] = true;
                        $featuredSpotlight[] = $candidate;
                        if (count($featuredSpotlight) >= 3) {
                            break;
                        }
                    }
                }
            }
            ?>

            <?php if ($categories): ?>
                <section class="discovery-categories" aria-label="Browse by category">
                    <div class="discovery-section-head">
                        <h3>Browse by category</h3>
                        <?php if ($selectedCategoryId || $search !== ''): ?>
                            <a class="view-link" href="<?= h($clearUrl) ?>">Show all services</a>
                        <?php endif; ?>
                    </div>
                    <div class="discovery-category-rail">
                        <a href="<?= h($clearUrl) ?>" class="discovery-category-tile discovery-category-tile--all<?= !$selectedCategoryId && $search === '' ? ' is-active' : '' ?>">
                            <span class="discovery-category-overlay"></span>
                            <span class="discovery-category-meta">
                                <strong>All services</strong>
                                <small>Explore full catalog</small>
                            </span>
                        </a>
                        <?php foreach ($categories as $cat):
                            $catImg = categoryImagePath($cat['category_name']);
                            $catUrl = 'services.php?' . http_build_query(array_merge($baseFilterParams, [
                                'category_id' => (int) $cat['category_id'],
                            ]));
                            $isCatActive = $selectedCategoryId === (int) $cat['category_id'];
                        ?>
                            <a href="<?= h($catUrl) ?>" class="discovery-category-tile<?= $isCatActive ? ' is-active' : '' ?>">
                                <?php if ($catImg): ?>
                                    <img src="<?= h($catImg) ?>" alt="<?= h($cat['category_name']) ?>" loading="lazy">
                                <?php endif; ?>
                                <span class="discovery-category-overlay"></span>
                                <span class="discovery-category-meta">
                                    <strong><?= h($cat['category_name']) ?></strong>
                                    <small><?= (int) $cat['listing_count'] ?> service<?= (int) $cat['listing_count'] === 1 ? '' : 's' ?></small>
                                </span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>

            <?php if ($featuredSpotlight): ?>
                <section class="discovery-featured" aria-label="Featured services">
                    <div class="discovery-section-head">
                        <div>
                            <span class="editorial-band-kicker">Editor's picks</span>
                            <h3>Featured services</h3>
                        </div>
                    </div>
                    <div class="listing-grid discovery-featured-grid">
                        <?php foreach ($featuredSpotlight as $listing):
                            $isBooked = in_array((int) $listing['listing_id'], $bookedListingIds, true);
                            $isSelected = in_array((int) $listing['listing_id'], $selectedListingIds, true);
                            $imagePath = categoryImagePath($listing['category_name'], $listing['image_path'], (int) $listing['listing_id']);
                        ?>
                            <article class="listing-card service-card service-card--featured">
                                <?php if ($imagePath): ?>
                                    <img class="listing-image" src="<?= h($imagePath) ?>" alt="<?= h(categoryImageAlt($listing['category_name'])) ?>">
                                <?php else: ?>
                                    <div class="listing-image image-placeholder" aria-hidden="true"></div>
                                <?php endif; ?>
                                <div class="listing-info">
                                    <span class="listing-category"><?= h($listing['category_name']) ?></span>
                                    <h3><?= h($listing['listing_name']) ?></h3>
                                    <p class="service-provider"><?= h($listing['business_name']) ?></p>
                                    <p class="service-description"><?= h($listing['description'] ?: 'Contact this provider for more details.') ?></p>
                                    <p class="listing-location"><?= h($listing['location'] ?: 'Location available on request') ?></p>
                                    <div class="listing-bottom">
                                        <span class="listing-price"><?= h(formatPrice($listing['price'], $listing['pricing_type'])) ?></span>
                                        <div class="service-card-actions">
                                            <a class="btn btn-outline" href="service.php?id=<?= (int) $listing['listing_id'] ?><?= $selectedEvent ? '&event_id=' . (int) $selectedEvent['event_id'] : '' ?><?= $replaceBookingId ? '&replace_booking_id=' . (int) $replaceBookingId : '' ?><?= $returnToEditor ? '&return_to_editor=1' : '' ?>">View details</a>
                                            <?php if ($user && $user['role'] === 'customer'): ?>
                                                <?php if ($isBooked): ?>
                                                    <span class="status-badge status-confirmed" aria-label="Already requested">Already requested</span>
                                                <?php elseif ($replaceBookingId): ?>
                                                    <a class="btn btn-primary" href="book.php?listing_id=<?= (int) $listing['listing_id'] ?>&amp;event_id=<?= (int) $selectedEvent['event_id'] ?>&amp;replace_booking_id=<?= (int) $replaceBookingId ?>">Replace with this service</a>
                                                <?php elseif ($selectedEvent): ?>
                                                    <a class="btn btn-primary" href="book.php?listing_id=<?= (int) $listing['listing_id'] ?>&amp;event_id=<?= (int) $selectedEvent['event_id'] ?>">Request this service</a>
                                                    <?php if ($isSelected): ?>
                                                        <span class="status-badge status-pending" aria-label="Saved selection">Saved selection</span>
                                                    <?php else: ?>
                                                        <form method="POST" action="service-selection.php" data-service-add-form data-event-name="<?= h($selectedEvent['event_name']) ?>">
                                                            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                                            <input type="hidden" name="action" value="add">
                                                            <input type="hidden" name="event_id" value="<?= (int) $selectedEvent['event_id'] ?>">
                                                            <input type="hidden" name="listing_id" value="<?= (int) $listing['listing_id'] ?>">
                                                            <input type="hidden" name="return_page" value="services.php">
                                                            <input type="hidden" name="return_query" value="<?= h($returnQuery) ?>">
                                                            <button class="btn btn-outline" type="submit">Save selection</button>
                                                        </form>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <a class="btn btn-primary"
                                                       href="book.php?listing_id=<?= (int) $listing['listing_id'] ?>"
                                                       data-request-service
                                                       data-listing-id="<?= (int) $listing['listing_id'] ?>"
                                                       data-listing-name="<?= h($listing['listing_name']) ?>">Request this service</a>
                                                    <button class="btn btn-outline"
                                                            type="button"
                                                            data-open-add-to-event
                                                            data-listing-id="<?= (int) $listing['listing_id'] ?>"
                                                            data-listing-name="<?= h($listing['listing_name']) ?>">Save selection</button>
                                                <?php endif; ?>
                                            <?php elseif (!$user): ?>
                                                <a class="btn btn-primary" href="../auth/login.html?next=<?= rawurlencode('/customer/book.php?listing_id=' . (int) $listing['listing_id']) ?>">Log in to request</a>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>

            <section class="discovery-catalog" aria-label="Service catalog">
                <div class="sort-by-bar discovery-catalog-bar">
                    <div>
                        <h3><?= $activeCategoryName ? h($activeCategoryName) : ($search !== '' ? 'Search results' : 'All services') ?></h3>
                        <span class="sort-count" data-catalog-count data-total="<?= $totalListings ?>">
                            Showing <?= $visibleLimit ?> of <?= $totalListings ?> service<?= $totalListings === 1 ? '' : 's' ?>
                        </span>
                    </div>
                    <?php if ($search !== '' || $selectedCategoryId): ?>
                        <a class="view-link" href="<?= h($clearUrl) ?>">Clear filters</a>
                    <?php endif; ?>
                </div>

            <?php if ($listings): ?>
                <div class="listing-grid" data-catalog-grid>
                    <?php foreach ($listings as $index => $listing):
                        $isBooked = in_array((int) $listing['listing_id'], $bookedListingIds, true);
                        $isSelected = in_array((int) $listing['listing_id'], $selectedListingIds, true);
                        $isExtra = $index >= $showLimit;
                    ?>
                        <article class="listing-card service-card"<?= $isExtra ? ' data-catalog-extra hidden' : '' ?>>
                            <?php $imagePath = categoryImagePath($listing['category_name'], $listing['image_path'], (int) $listing['listing_id']); ?>
                            <?php if ($imagePath): ?>
                                <img class="listing-image" src="<?= h($imagePath) ?>" alt="<?= h(categoryImageAlt($listing['category_name'])) ?>">
                            <?php else: ?>
                                <div class="listing-image image-placeholder" aria-hidden="true"></div>
                            <?php endif; ?>
                            <div class="listing-info">
                                <span class="listing-category"><?= h($listing['category_name']) ?></span>
                                <h3><?= h($listing['listing_name']) ?></h3>
                                <p class="service-provider"><?= h($listing['business_name']) ?></p>
                                <p class="service-description"><?= h($listing['description'] ?: 'Contact this provider for more details.') ?></p>
                                <p class="listing-location"><?= h($listing['location'] ?: 'Location available on request') ?></p>
                                <div class="listing-bottom">
                                    <span class="listing-price"><?= h(formatPrice($listing['price'], $listing['pricing_type'])) ?></span>
                                    <div class="service-card-actions">
                                        <a class="btn btn-outline" href="service.php?id=<?= (int) $listing['listing_id'] ?><?= $selectedEvent ? '&event_id=' . (int) $selectedEvent['event_id'] : '' ?><?= $replaceBookingId ? '&replace_booking_id=' . (int) $replaceBookingId : '' ?><?= $returnToEditor ? '&return_to_editor=1' : '' ?>">View details</a>
                                        <?php if ($user && $user['role'] === 'customer'): ?>
                                            <?php if ($isBooked): ?>
                                                <span class="status-badge status-confirmed" aria-label="Already requested">Already requested</span>
                                            <?php elseif ($replaceBookingId): ?>
                                                <a class="btn btn-primary" href="book.php?listing_id=<?= (int) $listing['listing_id'] ?>&amp;event_id=<?= (int) $selectedEvent['event_id'] ?>&amp;replace_booking_id=<?= (int) $replaceBookingId ?>">Replace with this service</a>
                                            <?php elseif ($selectedEvent): ?>
                                                <a class="btn btn-primary" href="book.php?listing_id=<?= (int) $listing['listing_id'] ?>&amp;event_id=<?= (int) $selectedEvent['event_id'] ?>">Request this service</a>
                                                <?php if ($isSelected): ?>
                                                    <span class="status-badge status-pending" aria-label="Saved selection">Saved selection</span>
                                                <?php else: ?>
                                                    <form method="POST" action="service-selection.php" data-service-add-form data-event-name="<?= h($selectedEvent['event_name']) ?>">
                                                        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                                        <input type="hidden" name="action" value="add">
                                                        <input type="hidden" name="event_id" value="<?= (int) $selectedEvent['event_id'] ?>">
                                                        <input type="hidden" name="listing_id" value="<?= (int) $listing['listing_id'] ?>">
                                                        <input type="hidden" name="return_page" value="services.php">
                                                        <input type="hidden" name="return_query" value="<?= h($returnQuery) ?>">
                                                        <button class="btn btn-outline" type="submit">Save selection</button>
                                                    </form>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <a class="btn btn-primary"
                                                   href="book.php?listing_id=<?= (int) $listing['listing_id'] ?>"
                                                   data-request-service
                                                   data-listing-id="<?= (int) $listing['listing_id'] ?>"
                                                   data-listing-name="<?= h($listing['listing_name']) ?>">Request this service</a>
                                                <button class="btn btn-outline"
                                                        type="button"
                                                        data-open-add-to-event
                                                        data-listing-id="<?= (int) $listing['listing_id'] ?>"
                                                        data-listing-name="<?= h($listing['listing_name']) ?>">Save selection</button>
                                            <?php endif; ?>
                                        <?php elseif (!$user): ?>
                                            <a class="btn btn-primary" href="../auth/login.html?next=<?= rawurlencode('/customer/book.php?listing_id=' . (int) $listing['listing_id']) ?>">Log in to request</a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
                <?php if ($totalListings > $showLimit):
                    $nextShowHref = 'services.php?' . http_build_query(array_filter([
                        'event_id' => $selectedEvent ? (int) $selectedEvent['event_id'] : null,
                        'replace_booking_id' => $replaceBookingId ?: null,
                        'return_to_editor' => $returnToEditor ? '1' : null,
                        'q' => $search !== '' ? $search : null,
                        'category_id' => $selectedCategoryId ?: null,
                        'sort' => $sort !== '' ? $sort : null,
                        'dir' => $sort === 'price' ? $dir : null,
                        'show' => $showLimit + $perPage,
                    ]));
                ?>
                    <div class="discovery-load-more-wrap" data-load-more-wrap>
                        <a href="<?= h($nextShowHref) ?>" class="btn btn-outline discovery-load-more" data-load-more-btn data-step="<?= $perPage ?>">
                            Load more services
                        </a>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <div class="panel empty-state-block">
                    <h3>No services match your search</h3>
                    <p>Try a different keyword or clear your filters to view all active services.</p>
                    <?php if ($search !== '' || $sort !== '' || $selectedCategoryId): ?><a class="btn btn-outline" href="<?= h($clearUrl) ?>">Clear filters</a><?php endif; ?>
                </div>
            <?php endif; ?>
            </section>
        </div>
    </main>

    <?php if ($user && $user['role'] === 'customer'): ?>
        <?php
        require_once dirname(__DIR__, 2) . '/includes/components/add_to_event_modal.php';
        renderAddToEventModal([
            'action_url' => 'service-selection.php',
            'events_endpoint' => 'available-events.php',
            'plan_event_url' => 'events.php#create-event',
            'return_page' => 'services.php',
            'return_query' => $returnQuery,
        ]);
        require_once dirname(__DIR__, 2) . '/includes/components/request_service_modal.php';
        renderRequestServiceModal([
            'book_url' => 'book.php',
            'events_endpoint' => 'available-events.php',
            'plan_event_url' => 'events.php#create-event',
        ]);
        ?>
    <?php endif; ?>
    <?php if ($selectedEvent): ?>
        <aside class="selected-service-tray panel" aria-label="Selected services for this event" data-selected-service-tray<?= $trayServices ? '' : ' hidden' ?>>
            <div class="selected-service-tray-items" data-tray-items>
                <strong>Selected for this event <span class="status-badge status-pending" data-tray-count><?= count($trayServices) ?></span></strong>
                <?php foreach ($trayServices as $service): ?>
                    <span><?= h($service['listing_name']) ?> · <?= h(formatPrice($service['price'], $service['pricing_type'])) ?>
                        <?php if ($service['listing_status'] !== 'active' || $service['registration_status'] !== 'approved' || ($service['account_status'] ?? 'active') !== 'active'): ?><span class="status-badge status-inactive">Unavailable</span><?php endif; ?>
                        <form method="POST" action="service-selection.php" class="selected-service-remove-form">
                            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                            <input type="hidden" name="action" value="remove">
                            <input type="hidden" name="event_id" value="<?= (int) $selectedEvent['event_id'] ?>">
                            <input type="hidden" name="listing_id" value="<?= (int) $service['listing_id'] ?>">
                            <input type="hidden" name="return_page" value="services.php">
                            <input type="hidden" name="return_query" value="<?= h($returnQuery) ?>">
                            <button type="submit" aria-label="Remove <?= h($service['listing_name']) ?> from selection">×</button>
                        </form>
                    </span>
                <?php endforeach; ?>
            </div>
            <strong>Estimated total: <span data-tray-total><?= h($trayEstimate['formatted']) ?></span></strong>
            <form method="POST" action="service-selection.php">
                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                <input type="hidden" name="action" value="done">
                <input type="hidden" name="event_id" value="<?= (int) $selectedEvent['event_id'] ?>">
                <input type="hidden" name="return_page" value="<?= $returnToEditor ? 'events.php' : 'event-detail.php' ?>">
                <input type="hidden" name="return_query" value="<?= h($returnQuery) ?>">
                <button class="btn btn-primary" type="submit">Done</button>
            </form>
        </aside>
    <?php endif; ?>

<?php require dirname(__DIR__, 2) . '/includes/layout/footer.php'; ?>
