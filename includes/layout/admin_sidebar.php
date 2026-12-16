<?php
$adminSidebarUser = $_SESSION['user'] ?? [];
$adminSidebarIsSuperadmin = ($adminSidebarUser['role'] ?? '') === 'admin'
    && ($adminSidebarUser['admin_level'] ?? '') === 'superadmin';
$adminSidebarPage = basename((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH));
if ($adminSidebarPage === '') {
    $adminSidebarPage = 'admin.php';
}

$pendingProvBadge = isset($pendingProviders) && is_array($pendingProviders) ? count($pendingProviders) : null;
$pendingListBadge = isset($pendingListings) && is_array($pendingListings) ? count($pendingListings) : null;
if ($pendingProvBadge === null || $pendingListBadge === null) {
    try {
        $sidebarPdo = getDbConnection();
        if ($pendingProvBadge === null) {
            $pendingProvBadge = (int) $sidebarPdo->query('SELECT COUNT(*) FROM PROVIDER WHERE registration_status = \'pending\'')->fetchColumn();
        }
        if ($pendingListBadge === null) {
            $pendingListBadge = (int) $sidebarPdo->query('SELECT COUNT(*) FROM LISTING WHERE listing_status = \'pending\'')->fetchColumn();
        }
    } catch (PDOException $e) {
        $pendingProvBadge = $pendingProvBadge ?? 0;
        $pendingListBadge = $pendingListBadge ?? 0;
    }
}

$adminNavItems = [
    [
        'href' => '/admin/admin.php',
        'page' => 'admin.php',
        'label' => 'Dashboard',
        'tooltip' => 'Dashboard',
        'badge' => 0,
        'icon' => '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>',
    ],
    [
        'href' => '/admin/providers.php',
        'page' => 'providers.php',
        'label' => 'Providers',
        'tooltip' => 'Providers',
        'badge' => $pendingProvBadge,
        'icon' => '<path d="M3 21h18"/><path d="M5 21V7l7-4 7 4v14"/><path d="M9 21v-6h6v6"/>',
    ],
    [
        'href' => '/admin/listings.php',
        'page' => 'listings.php',
        'label' => 'Listings',
        'tooltip' => 'Listings',
        'badge' => $pendingListBadge,
        'icon' => '<path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="m9 14 2 2 4-4"/>',
    ],
    [
        'href' => '/admin/users.php',
        'page' => 'users.php',
        'label' => 'Users',
        'tooltip' => 'Users',
        'badge' => 0,
        'icon' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
    ],
    [
        'href' => '/admin/events-bookings.php',
        'page' => 'events-bookings.php',
        'label' => 'Events & Bookings',
        'tooltip' => 'Events & Bookings',
        'badge' => 0,
        'icon' => '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
    ],
    [
        'href' => '/admin/payments.php',
        'page' => 'payments.php',
        'label' => 'Payments',
        'tooltip' => 'Payments',
        'badge' => 0,
        'icon' => '<rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/>',
    ],
    [
        'href' => '/admin/reviews.php',
        'page' => 'reviews.php',
        'label' => 'Reviews',
        'tooltip' => 'Reviews',
        'badge' => 0,
        'icon' => '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>',
    ],
    [
        'href' => '/admin/activity.php',
        'page' => 'activity.php',
        'label' => 'Activity Log',
        'tooltip' => 'Activity Log',
        'badge' => 0,
        'icon' => '<path d="M12 8v4l3 3"/><circle cx="12" cy="12" r="9"/>',
    ],
];
?>
<button type="button" class="admin-sidebar-backdrop" data-admin-sidebar-backdrop aria-label="Close admin navigation" hidden></button>
<aside class="admin-sidebar" id="admin-sidebar" data-admin-sidebar aria-label="Admin navigation">
    <div class="admin-sidebar-top">
        <span class="admin-sidebar-heading">Workspace</span>
        <button type="button"
                class="admin-sidebar-collapse"
                data-admin-sidebar-collapse
                aria-expanded="true"
                aria-label="Collapse navigation sidebar"
                title="Collapse sidebar">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M15 18l-6-6 6-6"/>
            </svg>
        </button>
        <button type="button"
                class="admin-sidebar-mobile-close"
                data-admin-sidebar-close
                aria-label="Close admin navigation">
            <span aria-hidden="true">&times;</span>
        </button>
    </div>

    <nav class="admin-sidebar-nav" aria-label="Admin sections">
        <?php foreach ($adminNavItems as $item):
            $isActive = $adminSidebarPage === $item['page'];
        ?>
            <a href="<?= h($item['href']) ?>"
               class="admin-sidebar-link"
               <?= $isActive ? 'aria-current="page"' : '' ?>
               aria-label="<?= h($item['label']) ?>"
               data-tooltip="<?= h($item['tooltip']) ?>"
               title="<?= h($item['label']) ?>">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <?= $item['icon'] ?>
                </svg>
                <span class="admin-sidebar-label"><?= h($item['label']) ?></span>
                <?php if ($item['badge'] > 0): ?>
                    <span class="admin-sidebar-badge"><?= (int) $item['badge'] ?></span>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>

        <?php if ($adminSidebarIsSuperadmin): ?>
            <div class="admin-sidebar-divider" role="separator"></div>
            <a href="/admin/admin-management.php"
               class="admin-sidebar-link"
               <?= $adminSidebarPage === 'admin-management.php' ? 'aria-current="page"' : '' ?>
               aria-label="Admin Management"
               data-tooltip="Admin Management"
               title="Admin Management">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                </svg>
                <span class="admin-sidebar-label">Admin Management</span>
            </a>
        <?php endif; ?>

        <div class="admin-sidebar-divider" role="separator"></div>
        <a href="/account/profile.php"
           class="admin-sidebar-link"
           <?= $adminSidebarPage === 'profile.php' ? 'aria-current="page"' : '' ?>
           aria-label="My Profile"
           data-tooltip="My Profile"
           title="My Profile">
            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="8" r="4"/>
                <path d="M4.5 20a7.5 7.5 0 0 1 15 0"/>
            </svg>
            <span class="admin-sidebar-label">My Profile</span>
        </a>
    </nav>
</aside>
