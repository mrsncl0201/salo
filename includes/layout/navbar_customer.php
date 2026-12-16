<?php
$navUser = $_SESSION['user'] ?? [];
$navRole = (string) ($navUser['role'] ?? '');
$navPage = basename((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH));
if ($navPage === '') {
    $navPage = 'index.php';
}
$navIsLoggedIn = $navRole !== '';
$navHome = $navIsLoggedIn ? roleHome($navRole) : '/index.html';
$navIsSuperadmin = $navRole === 'admin' && ($navUser['admin_level'] ?? '') === 'superadmin';
$navActualRole = getActualRole($navUser);
$navActualRoleLabel = $navActualRole === 'admin'
    ? (($navUser['admin_level'] ?? '') === 'superadmin' ? 'Superadmin' : 'Admin')
    : ucfirst($navActualRole);
$navCanSwitchView = canSwitchToRegularView($navUser);
$navIsRegularView = isViewingAsRegular($navUser);
$navRoleLabel = $navIsRegularView
    ? 'Regular View (' . $navActualRoleLabel . ')'
    : ($navIsSuperadmin ? 'Superadmin' : ucfirst($navRole));
$navSwitchTarget = $navIsRegularView ? 'default' : 'customer';
$navSwitchLabel = $navIsRegularView ? 'Back to ' . $navActualRoleLabel . ' View' : 'Switch to Regular View';
$navFullName = trim(($navUser['first_name'] ?? '') . ' ' . ($navUser['last_name'] ?? ''));

$unreadNotifCount = 0;
$pendingProvBadge = 0;
$pendingListBadge = 0;
if ($navIsLoggedIn && !empty($navUser['user_id'])) {
    try {
        $navPdo = getDbConnection();
        $unreadNotifCount = getUnreadNotificationCount($navPdo, (int) $navUser['user_id']);
        if ($navRole === 'admin') {
            $pendingProvBadge = (int) $navPdo->query('SELECT COUNT(*) FROM PROVIDER WHERE registration_status = \'pending\'')->fetchColumn();
            $pendingListBadge = (int) $navPdo->query('SELECT COUNT(*) FROM LISTING WHERE listing_status = \'pending\'')->fetchColumn();
        }
    } catch (PDOException $e) {
        $unreadNotifCount = 0;
    }
}

$sidebarItems = [];
if ($navRole === 'admin') {
    $sidebarItems = [
        ['href' => '/admin/admin.php', 'pages' => ['admin.php'], 'label' => 'Dashboard', 'badge' => 0, 'icon' => '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>'],
        ['href' => '/admin/providers.php', 'pages' => ['providers.php'], 'label' => 'Providers', 'badge' => $pendingProvBadge, 'icon' => '<path d="M3 21h18"/><path d="M5 21V7l7-4 7 4v14"/><path d="M9 21v-6h6v6"/>'],
        ['href' => '/admin/listings.php', 'pages' => ['listings.php'], 'label' => 'Listings', 'badge' => $pendingListBadge, 'icon' => '<path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="m9 14 2 2 4-4"/>'],
        ['href' => '/admin/users.php', 'pages' => ['users.php'], 'label' => 'Users', 'badge' => 0, 'icon' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>'],
        ['href' => '/admin/events-bookings.php', 'pages' => ['events-bookings.php'], 'label' => 'Events & Bookings', 'badge' => 0, 'icon' => '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>'],
        ['href' => '/admin/payments.php', 'pages' => ['payments.php'], 'label' => 'Payments', 'badge' => 0, 'icon' => '<rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/>'],
        ['href' => '/admin/reviews.php', 'pages' => ['reviews.php'], 'label' => 'Reviews', 'badge' => 0, 'icon' => '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>'],
        ['href' => '/admin/activity.php', 'pages' => ['activity.php'], 'label' => 'Activity Log', 'badge' => 0, 'icon' => '<path d="M12 8v4l3 3"/><circle cx="12" cy="12" r="9"/>'],
    ];
    if ($navIsSuperadmin) {
        $sidebarItems[] = ['divider' => true];
        $sidebarItems[] = ['href' => '/admin/admin-management.php', 'pages' => ['admin-management.php'], 'label' => 'Admin Management', 'badge' => 0, 'icon' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>'];
    }
} elseif ($navRole === 'provider') {
    $sidebarItems = [
        ['href' => '/index.html', 'pages' => ['index.html', 'index.php'], 'label' => 'Dashboard', 'badge' => 0, 'icon' => '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>'],
        ['href' => '/provider/provider.php', 'pages' => ['provider.php'], 'label' => 'Provider Portal', 'badge' => 0, 'icon' => '<path d="M3 21h18"/><path d="M5 21V7l7-4 7 4v14"/><path d="M9 21v-6h6v6"/>'],
        ['href' => '/provider/provider.php#provider-listings', 'pages' => [], 'label' => 'Listings', 'badge' => 0, 'icon' => '<path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/>'],
        ['href' => '/provider/provider.php#provider-bookings', 'pages' => [], 'label' => 'Bookings', 'badge' => 0, 'icon' => '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>'],
    ];
} else {
    $sidebarItems = [
        ['href' => '/index.html', 'pages' => ['index.html', 'index.php'], 'label' => 'Home', 'badge' => 0, 'icon' => '<path d="M3 10.5 12 3l9 7.5V21a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>'],
        ['href' => '/customer/dashboard.php', 'pages' => ['dashboard.php'], 'label' => 'Planning Hub', 'badge' => 0, 'icon' => '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>'],
        ['href' => '/customer/events.php', 'pages' => ['events.php'], 'label' => 'My Events', 'badge' => 0, 'icon' => '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>'],
        ['href' => '/customer/browse-events.php', 'pages' => ['browse-events.php', 'event-detail.php'], 'label' => 'Browse Events', 'badge' => 0, 'icon' => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>'],
        ['href' => '/customer/services.php', 'pages' => ['services.php', 'service.php', 'book.php'], 'label' => 'Explore Services', 'badge' => 0, 'icon' => '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/>'],
        ['href' => '/customer/bookings.php', 'pages' => ['bookings.php'], 'label' => 'My Bookings', 'badge' => 0, 'icon' => '<path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="m9 14 2 2 4-4"/>'],
    ];
}
$sidebarItems[] = ['divider' => true];
$sidebarItems[] = ['href' => '/account/profile.php', 'pages' => ['profile.php'], 'label' => 'My Profile', 'badge' => 0, 'icon' => '<circle cx="12" cy="8" r="4"/><path d="M4.5 20a7.5 7.5 0 0 1 15 0"/>'];
?>
<div class="admin-shell app-shell" data-admin-shell>
    <button type="button" class="admin-sidebar-backdrop" data-admin-sidebar-backdrop aria-label="Close navigation menu" hidden></button>
    <aside class="admin-sidebar app-sidebar" id="app-sidebar" data-admin-sidebar aria-label="<?= h($navRoleLabel) ?> navigation">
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
                    aria-label="Close navigation menu">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>

        <nav class="admin-sidebar-nav" aria-label="Sidebar links">
            <?php foreach ($sidebarItems as $item): ?>
                <?php if (!empty($item['divider'])): ?>
                    <div class="admin-sidebar-divider" role="separator"></div>
                <?php else:
                    $isActive = !empty($item['pages']) && in_array($navPage, $item['pages'], true);
                ?>
                    <a href="<?= h($item['href']) ?>"
                       class="admin-sidebar-link"
                       <?= $isActive ? 'aria-current="page"' : '' ?>
                       aria-label="<?= h($item['label']) ?>"
                       data-tooltip="<?= h($item['label']) ?>">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <?= $item['icon'] ?>
                        </svg>
                        <span class="admin-sidebar-label"><?= h($item['label']) ?></span>
                        <?php if (!empty($item['badge'])): ?>
                            <span class="admin-sidebar-badge"><?= (int) $item['badge'] ?></span>
                        <?php endif; ?>
                    </a>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>
    </aside>
    <div class="app-content-wrap admin-content">
        <header class="app-topbar">
            <div class="container">
                <nav class="customer-nav app-topbar-nav" aria-label="Account controls">
                    <button class="customer-menu-toggle admin-mobile-sidebar-toggle" type="button"
                            aria-label="Open navigation menu"
                            aria-expanded="false" aria-controls="app-sidebar"
                            data-admin-sidebar-mobile-toggle>
                        <span></span><span></span><span></span>
                    </button>
                    <a href="<?= h($navHome) ?>" class="logo"><?= renderBrandWordmark() ?></a>
                    <div class="nav-buttons customer-nav-actions">
                        <?php if ($navIsRegularView): ?>
                            <form method="POST" action="/account/switch-view.php" class="view-switch-inline-form">
                                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                <input type="hidden" name="target_view" value="default">
                                <button type="submit" class="view-switch-pill" title="Return to <?= h($navActualRoleLabel) ?> view">
                                    <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 3h5v5"/><path d="M4 20 21 3"/><path d="M21 16v5h-5"/><path d="M15 15l6 6"/><path d="M4 4l5 5"/></svg>
                                    <span><?= h($navActualRoleLabel) ?> View</span>
                                </button>
                            </form>
                        <?php endif; ?>
                        <div class="notif-menu-wrap" data-notif-menu data-csrf="<?= h(csrfToken()) ?>">
                            <button type="button"
                                    class="nav-notif-link"
                                    aria-label="Notifications<?= $unreadNotifCount > 0 ? ' (' . $unreadNotifCount . ' unread)' : '' ?>"
                                    aria-expanded="false"
                                    aria-haspopup="dialog"
                                    aria-controls="header-notif-dropdown"
                                    title="Notifications"
                                    data-notif-menu-toggle>
                                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/>
                                    <path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>
                                </svg>
                                <span class="nav-notif-badge" data-notif-badge<?= $unreadNotifCount > 0 ? '' : ' hidden' ?>><?= $unreadNotifCount > 99 ? '99+' : $unreadNotifCount ?></span>
                            </button>
                            <div class="notif-menu-dropdown" id="header-notif-dropdown" role="dialog" aria-label="Notifications" hidden data-notif-menu-dropdown>
                                <div class="notif-menu-header">
                                    <strong>Notifications</strong>
                                    <button type="button" class="notif-mark-all-btn" data-notif-mark-all<?= $unreadNotifCount > 0 ? '' : ' hidden' ?>>Mark all read</button>
                                </div>
                                <div class="notif-menu-list" data-notif-list>
                                    <p class="notif-menu-empty">Loading notifications...</p>
                                </div>
                            </div>
                        </div>
                        <div class="account-menu-wrap" data-account-menu>
                            <button type="button"
                                    class="account-menu-trigger"
                                    aria-label="Account menu for <?= h($navFullName) ?>"
                                    aria-expanded="false"
                                    aria-haspopup="menu"
                                    aria-controls="header-account-menu"
                                    data-account-menu-toggle>
                                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <circle cx="12" cy="8" r="4"/>
                                    <path d="M4.5 20a7.5 7.5 0 0 1 15 0"/>
                                </svg>
                                <span class="account-menu-name"><?= h($navUser['first_name'] ?? 'Account') ?></span>
                            </button>
                            <div class="account-menu-dropdown" id="header-account-menu" role="menu" hidden data-account-menu-dropdown>
                                <div class="account-menu-meta">
                                    <strong><?= h($navFullName) ?></strong>
                                    <span><?= h($navRoleLabel) ?></span>
                                </div>
                                <a href="/account/profile.php" role="menuitem">My Profile</a>
                                <?php if ($navRole === 'customer'): ?>
                                    <a href="/customer/dashboard.php" role="menuitem">Planning Hub</a>
                                <?php elseif ($navRole === 'provider'): ?>
                                    <a href="/provider/provider.php" role="menuitem">Provider Portal</a>
                                <?php elseif ($navRole === 'admin'): ?>
                                    <a href="/admin/admin.php" role="menuitem">Dashboard</a>
                                <?php endif; ?>
                                <?php if ($navCanSwitchView): ?>
                                    <div class="account-menu-divider" role="separator"></div>
                                    <form method="POST" action="/account/switch-view.php" class="account-menu-switch-form">
                                        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                        <input type="hidden" name="target_view" value="<?= h($navSwitchTarget) ?>">
                                        <button type="submit" class="account-menu-action" role="menuitem"><?= h($navSwitchLabel) ?></button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </nav>
            </div>
        </header>
