<?php
$heroPhotos = [
    ['name' => 'wedding', 'alt' => 'Bride and groom holding a floral wedding bouquet', 'center' => false],
    ['name' => 'dinner', 'alt' => 'Plated dinner dish and wine glasses on a candlelit table', 'center' => true],
    ['name' => 'party', 'alt' => 'Styled event table with fresh floral centerpieces and glassware', 'center' => false],
];
$serviceCategories = [
    'Venues' => 'Venues',
    'Catering' => 'Catering',
    'Photography' => 'Photography',
    'Decoration' => 'Decoration',
    'Entertainment' => 'Entertainment',
    'Cakes & Desserts' => 'Cakes & Desserts',
];
?>
<main class="logged-home-main">
    <section class="logged-hero">
        <div class="container logged-hero-content">
            <div class="logged-hero-text">
                <p class="logged-hero-greeting">Welcome back, <?= h($currentUser['first_name'] ?? 'there') ?></p>
                <h1>The special beginning <span>starts here:</span></h1>
                <div class="hero-buttons">
                    <a href="/customer/events.php#create-event" class="btn btn-primary logged-hero-cta">Plan an event</a>
                    <a href="/customer/services.php" class="btn btn-outline">Explore services</a>
                </div>
            </div>
            <div class="logged-hero-gallery">
                <?php foreach ($heroPhotos as $photo):
                    $heroSrc = heroImagePath($photo['name']);
                ?>
                    <!-- Hero photos & Unsplash credits documented in public/assets/images/CREDITS.md -->
                    <div class="logged-hero-arch<?= $photo['center'] ? ' logged-hero-arch--center' : '' ?>">
                        <?php if ($heroSrc): ?>
                            <img src="<?= h($heroSrc) ?>" alt="<?= h($photo['alt']) ?>" loading="eager" decoding="async" width="600" height="800">
                        <?php else: ?>
                            <div class="image-placeholder logged-hero-placeholder" role="img" aria-label="<?= h($photo['alt']) ?>"></div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <div class="logged-home-bands">
        <div class="container">
            <div data-service-feedback class="service-feedback-toast" aria-live="polite"></div>
        </div>

        <!-- Band 1: Your events -->
        <section class="editorial-band editorial-band--ivory" data-reveal>
            <div class="container">
                <div class="editorial-band-header">
                    <div>
                        <span class="editorial-band-kicker">Your celebrations</span>
                        <h2>Your events</h2>
                    </div>
                    <a href="/customer/events.php" class="view-link">View all →</a>
                </div>
                <?php if ($customerUpcomingEvents): ?>
                    <div class="event-card-grid editorial-event-grid">
                        <?php foreach ($customerUpcomingEvents as $cardEvent):
                            $evBookings = $customerEventBookings[(int) $cardEvent['event_id']] ?? [];
                            $pendingCnt = count(array_filter(
                                $evBookings,
                                static fn (array $b): bool => in_array($b['booking_status'], ['pending', 'pending_changes_requested'], true)
                            ));
                            $confirmedCnt = count(array_filter(
                                $evBookings,
                                static fn (array $b): bool => $b['booking_status'] === 'confirmed'
                            ));
                            $cardMode = 'owner';
                            $cardBasePath = '/customer/';
                            $cardActiveBookingCount = count($evBookings);
                            $cardServicesSummary = $evBookings
                                ? count($evBookings) . ' services: ' . $pendingCnt . ' pending, ' . $confirmedCnt . ' confirmed'
                                : 'No services yet';
                            require dirname(__DIR__, 2) . '/includes/components/event_card.php';
                        endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state-block editorial-empty">
                        <p>No events yet. Plan your first one</p>
                        <a href="/customer/events.php#create-event" class="btn btn-primary">Plan an event</a>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <!-- Band 2: Available services -->
        <section class="editorial-band editorial-band--blush" data-reveal>
            <div class="container">
                <div class="editorial-band-header">
                    <div>
                        <span class="editorial-band-kicker">Curated providers</span>
                        <h2>Available services</h2>
                    </div>
                    <a href="/customer/services.php" class="view-link">Explore all services →</a>
                </div>
                <div class="category-chips" aria-label="Service categories">
                    <?php foreach ($serviceCategories as $queryValue => $chipLabel): ?>
                        <a href="/customer/services.php?category_name=<?= rawurlencode($queryValue) ?>" class="category-chip"><?= h($chipLabel) ?></a>
                    <?php endforeach; ?>
                </div>
                <?php if ($featuredListings): ?>
                    <div class="listing-grid home-services-grid editorial-services-grid">
                        <?php foreach ($featuredListings as $listing): ?>
                            <?php $imagePath = categoryImagePath($listing['category_name'], $listing['image_path'], (int) $listing['listing_id']); ?>
                            <article class="listing-card">
                                <?php if ($imagePath): ?>
                                    <img class="listing-image" src="<?= h($imagePath) ?>" alt="<?= h(categoryImageAlt($listing['category_name'])) ?>">
                                <?php else: ?>
                                    <div class="listing-image image-placeholder" aria-hidden="true"></div>
                                <?php endif; ?>
                                <div class="listing-info">
                                    <div class="listing-category"><?= h($listing['category_name']) ?></div>
                                    <h3><?= h($listing['listing_name']) ?></h3>
                                    <p class="listing-provider-name"><?= h($listing['business_name']) ?></p>
                                    <p class="listing-location">
                                        <svg viewBox="0 0 24 24" aria-hidden="true">
                                            <path d="M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11z"/>
                                            <circle cx="12" cy="10" r="2.5"/>
                                        </svg>
                                        <?= h($listing['location'] ?: 'Location available on request') ?>
                                    </p>
                                    <div class="listing-bottom">
                                        <div class="listing-price"><?= h(formatPrice($listing['price'], $listing['pricing_type'])) ?></div>
                                        <div class="service-card-actions">
                                            <a href="/customer/service.php?id=<?= (int) $listing['listing_id'] ?>" class="btn btn-outline">View details</a>
                                            <a href="/customer/book.php?listing_id=<?= (int) $listing['listing_id'] ?>" class="btn btn-primary">Request this service</a>
                                            <button type="button"
                                                    class="btn btn-outline"
                                                    data-open-add-to-event
                                                    data-listing-id="<?= (int) $listing['listing_id'] ?>"
                                                    data-listing-name="<?= h($listing['listing_name']) ?>">Save selection</button>
                                        </div>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="empty-state">Approved provider services will appear here as they become available.</p>
                <?php endif; ?>
            </div>
        </section>

        <!-- Band 3: Events you can join -->
        <section class="editorial-band editorial-band--warm" data-reveal>
            <div class="container">
                <div class="editorial-band-header">
                    <div>
                        <span class="editorial-band-kicker">Community &amp; invitations</span>
                        <h2>Events you can join</h2>
                    </div>
                    <a href="/customer/browse-events.php" class="view-link">Browse all →</a>
                </div>
                <?php if ($joinableEvents): ?>
                    <div class="event-card-grid editorial-event-grid">
                        <?php foreach ($joinableEvents as $cardEvent):
                            $cardMode = 'discover';
                            $cardBasePath = '/customer/';
                            require dirname(__DIR__, 2) . '/includes/components/event_card.php';
                        endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="empty-state">No invitations or open events right now.</p>
                <?php endif; ?>
            </div>
        </section>
    </div>

    <?php
    require_once dirname(__DIR__, 2) . '/includes/components/add_to_event_modal.php';
    renderAddToEventModal([
        'action_url' => '/customer/service-selection.php',
        'events_endpoint' => '/customer/available-events.php',
        'plan_event_url' => '/customer/events.php#create-event',
        'return_page' => 'index.php',
        'return_query' => '',
    ]);
    ?>
</main>
