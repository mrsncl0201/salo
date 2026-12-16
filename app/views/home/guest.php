<?php
$discoverSlides = [
    [
        'slug' => 'venues',
        'label' => 'Venues',
        'search' => 'Venues',
        'headline' => 'Find the place where it all happens.',
        'body' => 'From garden pavilions to grand ballrooms, Salo helps you browse local venues by size, style, and budget, so the space fits your celebration, not the other way around.',
        'link_text' => 'Browse venues',
        'alt' => 'An event hall and venue being set up for a celebration',
    ],
    [
        'slug' => 'catering',
        'label' => 'Catering',
        'search' => 'Catering',
        'headline' => 'Good food, handled.',
        'body' => 'Salo connects you with caterers who bring the menu and the crew. Choose the style you love, compare packages and prices, and stay in control of every detail.',
        'link_text' => 'Find caterers',
        'alt' => 'A catering crew plating dishes for an event',
    ],
    [
        'slug' => 'photography',
        'label' => 'Photography',
        'search' => 'Photography',
        'headline' => 'Every once-in-a-lifetime moment, kept.',
        'body' => 'Salo helps you find the photographer you want for the day that happens only once. Browse services, compare packages, and send a request, with you in control the whole way.',
        'link_text' => 'Find photographers',
        'alt' => 'A photography crew shooting an event',
    ],
    [
        'slug' => 'decoration',
        'label' => 'Decoration',
        'search' => 'Decoration',
        'headline' => 'Make the room feel like yours.',
        'body' => 'Flowers, lighting, backdrops, and table styling from decorators who turn your theme into a real setup. Share your vision, pick a package, and watch the space come together.',
        'link_text' => 'Find decorators',
        'alt' => 'Decorators styling flowers and tables for an event',
    ],
    [
        'slug' => 'entertainment',
        'label' => 'Entertainment',
        'search' => 'Entertainment',
        'headline' => 'Let the celebration find its rhythm.',
        'body' => "Book live bands, solo acts, and performers who fit the mood of your event. See what's included, compare prices, and choose the sound that suits your guests.",
        'link_text' => 'Find entertainers',
        'alt' => 'A live band performing on stage at an event',
    ],
    [
        'slug' => 'cakes',
        'label' => 'Cakes & Desserts',
        'search' => 'Cakes & Desserts',
        'headline' => 'The sweet finish everyone remembers.',
        'body' => 'From tiered wedding cakes to dessert tables, Salo connects you with bakers who make it fresh and make it yours. Pick the flavors, the design, and the size.',
        'link_text' => 'Find bakers',
        'alt' => 'A baker decorating a custom celebration cake',
    ],
];
$discoverTotal = count($discoverSlides);
$publicRoot = dirname(__DIR__, 2) . '/public';
?>
<main>
    <!-- HERO -->
    <section class="hero">
        <div class="container hero-content">
            <div>
                <h1>
                    Plan your event. Find everything you need.
                    <span>In a breeze.</span>
                </h1>

                <p class="hero-description">
                    Salo brings your plans and trusted local services together, so planning feels easy.
                </p>

                <div class="hero-buttons">
                    <?php if ($currentUser && ($currentUser['role'] ?? '') === 'provider'): ?>
                        <a href="/provider/provider.php" class="btn btn-primary">Go to Provider Portal →</a>
                        <a href="/customer/services.php" class="btn btn-outline">Explore Services</a>
                    <?php elseif ($currentUser && ($currentUser['role'] ?? '') === 'admin'): ?>
                        <a href="/admin/admin.php" class="btn btn-primary">Go to Admin Portal →</a>
                        <a href="/customer/services.php" class="btn btn-outline">Explore Services</a>
                    <?php else: ?>
                        <a href="/auth/register.html" class="btn btn-primary">Start Planning →</a>
                        <a href="/customer/services.php" class="btn btn-outline">Explore Services</a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="hero-image"></div>
        </div>
    </section>

    <!-- DISCOVER -->
    <section id="discover" data-reveal>
        <div class="container">
            <div class="section-heading">
                <h2>Discover Salo</h2>
            </div>

            <div
                class="discover-stack-wrap"
                role="region"
                aria-roledescription="carousel"
                aria-label="Discover Salo"
                tabindex="0"
            >
                <div class="discover-stage" aria-live="off">
                    <?php foreach ($discoverSlides as $idx => $slide):
                        $imgRelative = 'assets/images/discover/' . $slide['slug'] . '.jpg';
                        $hasPhoto = is_file($publicRoot . '/' . $imgRelative);
                        $isMirrored = ($idx % 2) === 1;
                        $initialState = match ($idx) {
                            0 => 'active',
                            1 => 'next',
                            2 => 'far',
                            default => 'hidden',
                        };
                    ?>
                        <article
                            class="discover-card<?= $isMirrored ? ' discover-card--mirrored' : '' ?>"
                            role="group"
                            aria-roledescription="slide"
                            aria-label="<?= ($idx + 1) ?> of <?= $discoverTotal ?>"
                            data-index="<?= $idx ?>"
                            data-state="<?= $initialState ?>"
                            <?= $idx !== 0 ? 'inert aria-hidden="true"' : '' ?>
                        >
                            <div class="discover-media">
                                <?php if ($hasPhoto): ?>
                                    <img
                                        src="/<?= h($imgRelative) ?>"
                                        alt="<?= h($slide['alt']) ?>"
                                        width="1200"
                                        height="800"
                                        decoding="async"
                                    >
                                <?php else: ?>
                                    <div class="discover-media-fallback" aria-hidden="true">
                                        <span><?= h($slide['label']) ?></span>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="discover-body">
                                <span class="discover-eyebrow"><?= h($slide['label']) ?></span>
                                <h3 class="discover-headline"><?= h($slide['headline']) ?></h3>
                                <p class="discover-copy"><?= h($slide['body']) ?></p>
                                <a href="/customer/services.php?q=<?= rawurlencode($slide['search']) ?>" class="discover-cta">
                                    <?= h($slide['link_text']) ?> <span aria-hidden="true">&rarr;</span>
                                </a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

                <div class="discover-controls">
                    <button type="button" class="discover-arrow" data-discover-prev aria-label="Previous category">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>
                    </button>

                    <div class="discover-dots" role="group" aria-label="Choose a category">
                        <?php foreach ($discoverSlides as $idx => $slide): ?>
                            <button
                                type="button"
                                class="discover-dot<?= $idx === 0 ? ' is-active' : '' ?>"
                                data-discover-dot="<?= $idx ?>"
                                aria-label="Show <?= h($slide['label']) ?>"
                                <?= $idx === 0 ? 'aria-current="true"' : '' ?>
                            >
                                <span class="discover-dot-track" aria-hidden="true">
                                    <span class="discover-dot-fill"></span>
                                </span>
                            </button>
                        <?php endforeach; ?>
                    </div>

                    <button type="button" class="discover-arrow" data-discover-next aria-label="Next category">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg>
                    </button>

                    <button type="button" class="discover-pause" data-discover-pause aria-pressed="false" aria-label="Pause autoplay">
                        <svg class="discover-icon-pause" viewBox="0 0 24 24" aria-hidden="true">
                            <rect x="6" y="5" width="4" height="14" rx="1"/>
                            <rect x="14" y="5" width="4" height="14" rx="1"/>
                        </svg>
                        <svg class="discover-icon-play" viewBox="0 0 24 24" aria-hidden="true" hidden>
                            <polygon points="7 5 19 12 7 19 7 5"/>
                        </svg>
                    </button>
                </div>
            </div>
        </div>
    </section>

    <!-- FEATURED -->
    <section class="featured" id="featured">
        <div class="container">
            <div class="section-heading">
                <h2>Featured Services</h2>
            </div>

            <?php if (count($featuredListings) > 3): ?>
                <div class="featured-rail-controls">
                    <div class="featured-rail-buttons">
                        <button class="featured-scroll-button" type="button" data-service-scroll="previous" aria-label="Scroll to previous services" aria-controls="featured-service-list" disabled>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                        </button>
                        <button class="featured-scroll-button" type="button" data-service-scroll="next" aria-label="Scroll to more services" aria-controls="featured-service-list">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                        </button>
                    </div>
                </div>
            <?php endif; ?>

            <div id="featured-service-list" class="listing-grid featured-service-rail" data-service-rail role="region" aria-label="Featured services" tabindex="0">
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
                                <a href="/customer/service.php?id=<?= (int) $listing['listing_id'] ?>" class="view-link">View Details →</a>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
                <?php if (!$featuredListings): ?>
                    <div class="panel empty-state-block">
                        <h3>Services are coming soon</h3>
                        <p>Approved provider services will appear here as they become available.</p>
                        <a class="btn btn-outline" href="/customer/services.php">Browse all services</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- HOW IT WORKS (static HTML partial) -->
    <?php readfile(dirname(__DIR__) . '/partials/how_it_works.html'); ?>

    <!-- PROVIDER CTA -->
    <section class="provider-cta">
        <div class="container">
            <?php if ($currentUser && ($currentUser['role'] ?? '') === 'provider'): ?>
                <h2>Manage your service listings</h2>
                <p>Update your offerings, track pending booking requests, and respond to upcoming events.</p>
                <a href="/provider/provider.php" class="btn">Open Provider Portal →</a>
            <?php elseif ($currentUser && ($currentUser['role'] ?? '') === 'admin'): ?>
                <h2>Review providers and listings</h2>
                <p>Approve pending provider applications, moderate active listings, and oversee marketplace quality.</p>
                <a href="/admin/admin.php" class="btn">Open Admin Portal →</a>
            <?php else: ?>
                <h2>Are you an event service provider?</h2>
                <p>Showcase your services and connect with people planning their next celebration.</p>
                <a href="/auth/register.html?role=provider" class="btn">Become a Provider →</a>
            <?php endif; ?>
        </div>
    </section>
</main>
