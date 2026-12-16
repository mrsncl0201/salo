document.addEventListener('DOMContentLoaded', async () => {
    const esc = (value) => {
        const div = document.createElement('div');
        div.textContent = String(value ?? '');
        return div.innerHTML;
    };

    const renderListingCard = (listing, includeAddToEvent = false) => {
        const imgHtml = listing.image_path
            ? `<img class="listing-image" src="${esc(listing.image_path)}" alt="${esc(listing.image_alt)}">`
            : '<div class="listing-image image-placeholder" aria-hidden="true"></div>';

        const actionHtml = includeAddToEvent
            ? `<div class="service-card-actions">
                    <a href="/customer/book.php?listing_id=${listing.listing_id}" class="btn btn-primary" data-request-service data-listing-id="${listing.listing_id}" data-listing-name="${esc(listing.listing_name)}">Request this service</a>
               </div>`
            : `<a href="/customer/service.php?id=${listing.listing_id}" class="view-link">View Details →</a>`;

        return `
            <article class="listing-card" data-card-href="/customer/service.php?id=${listing.listing_id}">
                ${imgHtml}
                <div class="listing-info">
                    <div class="listing-category">${esc(listing.category_name)}</div>
                    <h3>${esc(listing.listing_name)}</h3>
                    <p class="listing-provider-name">${esc(listing.business_name)}</p>
                    <p class="listing-location">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11z"/>
                            <circle cx="12" cy="10" r="2.5"/>
                        </svg>
                        ${esc(listing.location)}
                    </p>
                    <div class="listing-bottom">
                        <div class="listing-price">${esc(listing.price_formatted)}</div>
                        ${actionHtml}
                    </div>
                </div>
            </article>
        `;
    };

    const renderLoggedHeader = (user, unreadNotifications = 0, adminSummary = null, csrfToken = '') => {
        const headerSlot = document.querySelector('#site-header-slot');
        if (!headerSlot) return;

        const isAdmin = user.role === 'admin';
        const isSuperadmin = isAdmin && user.admin_level === 'superadmin';
        const isProvider = user.role === 'provider';
        const actualRole = user.actual_role || user.role;
        const actualRoleLabel = actualRole === 'admin'
            ? (user.admin_level === 'superadmin' ? 'Superadmin' : 'Admin')
            : actualRole.charAt(0).toUpperCase() + actualRole.slice(1);
        const canSwitchView = Boolean(user.can_switch_view);
        const isRegularView = Boolean(user.is_regular_view);
        const roleLabel = isRegularView
            ? `Regular View (${actualRoleLabel})`
            : (isSuperadmin ? 'Superadmin' : user.role.charAt(0).toUpperCase() + user.role.slice(1));
        const fullName = `${user.first_name || ''} ${user.last_name || ''}`.trim();
        const homeTarget = isAdmin ? '/admin/admin.php' : '/index.html';

        let sidebarItems = [];
        if (isAdmin) {
            const pProv = Number(adminSummary?.pending_providers) || 0;
            const pList = Number(adminSummary?.pending_listings) || 0;
            sidebarItems = [
                { href: '/admin/admin.php', label: 'Dashboard', badge: 0, icon: '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>' },
                { href: '/admin/providers.php', label: 'Providers', badge: pProv, icon: '<path d="M3 21h18"/><path d="M5 21V7l7-4 7 4v14"/><path d="M9 21v-6h6v6"/>' },
                { href: '/admin/listings.php', label: 'Listings', badge: pList, icon: '<path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="m9 14 2 2 4-4"/>' },
                { href: '/admin/users.php', label: 'Users', badge: 0, icon: '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>' },
                { href: '/admin/events-bookings.php', label: 'Events & Bookings', badge: 0, icon: '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>' },
                { href: '/admin/payments.php', label: 'Payments', badge: 0, icon: '<rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/>' },
                { href: '/admin/reviews.php', label: 'Reviews', badge: 0, icon: '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>' },
                { href: '/admin/activity.php', label: 'Activity Log', badge: 0, icon: '<path d="M12 8v4l3 3"/><circle cx="12" cy="12" r="9"/>' },
                ...(isSuperadmin ? [{ divider: true }, { href: '/admin/admin-management.php', label: 'Admin Management', badge: 0, icon: '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>' }] : []),
            ];
        } else if (isProvider) {
            sidebarItems = [
                { href: '/index.html', label: 'Dashboard', active: true, badge: 0, icon: '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>' },
                { href: '/provider/provider.php', label: 'Provider Portal', badge: 0, icon: '<path d="M3 21h18"/><path d="M5 21V7l7-4 7 4v14"/><path d="M9 21v-6h6v6"/>' },
                { href: '/provider/provider.php#provider-listings', label: 'Listings', badge: 0, icon: '<path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/>' },
                { href: '/provider/provider.php#provider-bookings', label: 'Bookings', badge: 0, icon: '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>' },
            ];
        } else {
            sidebarItems = [
                { href: '/index.html', label: 'Home', active: true, badge: 0, icon: '<path d="M3 10.5 12 3l9 7.5V21a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>' },
                { href: '/customer/dashboard.php', label: 'Planning Hub', badge: 0, icon: '<rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/>' },
                { href: '/customer/events.php', label: 'My Events', badge: 0, icon: '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>' },
                { href: '/customer/browse-events.php', label: 'Browse Events', badge: 0, icon: '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>' },
                { href: '/customer/services.php', label: 'Explore Services', badge: 0, icon: '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/>' },
                { href: '/customer/bookings.php', label: 'My Bookings', badge: 0, icon: '<path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="m9 14 2 2 4-4"/>' },
            ];
        }
        sidebarItems.push(
            { divider: true },
            { href: '/account/profile.php', label: 'My Profile', badge: 0, icon: '<circle cx="12" cy="8" r="4"/><path d="M4.5 20a7.5 7.5 0 0 1 15 0"/>' }
        );

        const roleMenuLink = isAdmin
            ? '<a href="/admin/admin.php" role="menuitem">Dashboard</a>'
            : isProvider
                ? '<a href="/provider/provider.php" role="menuitem">Provider Portal</a>'
                : '<a href="/customer/dashboard.php" role="menuitem">Planning Hub</a>';

        const switchTarget = isRegularView ? 'default' : 'customer';
        const switchLabel = isRegularView ? `Back to ${actualRoleLabel} View` : 'Switch to Regular View';
        const topbarSwitchHtml = isRegularView
            ? `<form method="POST" action="/account/switch-view.php" class="view-switch-inline-form">
                   <input type="hidden" name="csrf_token" value="${esc(csrfToken)}">
                   <input type="hidden" name="target_view" value="default">
                   <button type="submit" class="view-switch-pill" title="Return to ${esc(actualRoleLabel)} view">
                       <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 3h5v5"/><path d="M4 20 21 3"/><path d="M21 16v5h-5"/><path d="M15 15l6 6"/><path d="M4 4l5 5"/></svg>
                       <span>${esc(actualRoleLabel)} View</span>
                   </button>
               </form>`
            : '';
        const dropdownSwitchHtml = canSwitchView
            ? `<div class="account-menu-divider" role="separator"></div>
               <form method="POST" action="/account/switch-view.php" class="account-menu-switch-form">
                   <input type="hidden" name="csrf_token" value="${esc(csrfToken)}">
                   <input type="hidden" name="target_view" value="${switchTarget}">
                   <button type="submit" class="account-menu-action" role="menuitem">${esc(switchLabel)}</button>
               </form>`
            : '';

        const topbarHtml = `
            <header class="app-topbar">
                <div class="container">
                    <nav class="customer-nav app-topbar-nav" aria-label="Account controls">
                        <button class="customer-menu-toggle admin-mobile-sidebar-toggle" type="button"
                                aria-label="Open navigation menu"
                                aria-expanded="false" aria-controls="app-sidebar"
                                data-admin-sidebar-mobile-toggle>
                            <span></span><span></span><span></span>
                        </button>
                        <a href="${esc(homeTarget)}" class="logo">Salo<span>.</span></a>
                        <div class="nav-buttons customer-nav-actions">
                            ${topbarSwitchHtml}
                            <div class="notif-menu-wrap" data-notif-menu data-csrf="${esc(csrfToken || '')}">
                                <button type="button"
                                        class="nav-notif-link"
                                        aria-label="Notifications${unreadNotifications > 0 ? ` (${unreadNotifications} unread)` : ''}"
                                        aria-expanded="false"
                                        aria-haspopup="dialog"
                                        aria-controls="header-notif-dropdown"
                                        title="Notifications"
                                        data-notif-menu-toggle>
                                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/>
                                        <path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>
                                    </svg>
                                    <span class="nav-notif-badge" data-notif-badge${unreadNotifications > 0 ? '' : ' hidden'}>${unreadNotifications > 99 ? '99+' : unreadNotifications}</span>
                                </button>
                                <div class="notif-menu-dropdown" id="header-notif-dropdown" role="dialog" aria-label="Notifications" hidden data-notif-menu-dropdown>
                                    <div class="notif-menu-header">
                                        <strong>Notifications</strong>
                                        <button type="button" class="notif-mark-all-btn" data-notif-mark-all${unreadNotifications > 0 ? '' : ' hidden'}>Mark all read</button>
                                    </div>
                                    <div class="notif-menu-list" data-notif-list>
                                        <p class="notif-menu-empty">Loading notifications...</p>
                                    </div>
                                </div>
                            </div>
                            <div class="account-menu-wrap" data-account-menu>
                                <button type="button"
                                        class="account-menu-trigger"
                                        aria-label="Account menu for ${esc(fullName)}"
                                        aria-expanded="false"
                                        aria-haspopup="menu"
                                        aria-controls="header-account-menu"
                                        data-account-menu-toggle>
                                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <circle cx="12" cy="8" r="4"/>
                                        <path d="M4.5 20a7.5 7.5 0 0 1 15 0"/>
                                    </svg>
                                    <span class="account-menu-name">${esc(user.first_name || 'Account')}</span>
                                </button>
                                <div class="account-menu-dropdown" id="header-account-menu" role="menu" hidden data-account-menu-dropdown>
                                    <div class="account-menu-meta">
                                        <strong>${esc(fullName)}</strong>
                                        <span>${esc(roleLabel)}</span>
                                    </div>
                                    <a href="/account/profile.php" role="menuitem">My Profile</a>
                                    ${roleMenuLink}
                                    ${dropdownSwitchHtml}
                                </div>
                            </div>
                        </div>
                    </nav>
                </div>
            </header>
        `;

        headerSlot.innerHTML = '';

        if (!document.querySelector('[data-admin-shell]')) {
            const shell = document.createElement('div');
            shell.className = 'admin-shell app-shell';
            shell.setAttribute('data-admin-shell', '');
            shell.innerHTML = `
                <button type="button" class="admin-sidebar-backdrop" data-admin-sidebar-backdrop aria-label="Close navigation menu" hidden></button>
                <aside class="admin-sidebar app-sidebar" id="app-sidebar" data-admin-sidebar aria-label="${esc(roleLabel)} navigation">
                    <div class="admin-sidebar-top">
                        <span class="admin-sidebar-heading">Workspace</span>
                        <button type="button" class="admin-sidebar-collapse" data-admin-sidebar-collapse aria-expanded="true" aria-label="Collapse navigation sidebar" title="Collapse sidebar">
                            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>
                        </button>
                        <button type="button" class="admin-sidebar-mobile-close" data-admin-sidebar-close aria-label="Close navigation menu">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <nav class="admin-sidebar-nav" aria-label="Sidebar links">
                        ${sidebarItems.map((item) => item.divider
                            ? '<div class="admin-sidebar-divider" role="separator"></div>'
                            : `<a href="${esc(item.href)}" class="admin-sidebar-link"${item.active ? ' aria-current="page"' : ''} aria-label="${esc(item.label)}" data-tooltip="${esc(item.label)}">
                                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${item.icon}</svg>
                                <span class="admin-sidebar-label">${esc(item.label)}</span>
                                ${item.badge > 0 ? `<span class="admin-sidebar-badge">${item.badge}</span>` : ''}
                               </a>`
                        ).join('')}
                    </nav>
                </aside>
                <div class="app-content-wrap admin-content">
                    ${topbarHtml}
                </div>
            `;
            const contentWrap = shell.querySelector('.app-content-wrap');
            const mainNode = document.querySelector('#home-main');
            const footerNode = document.querySelector('footer');
            headerSlot.after(shell);
            if (mainNode) contentWrap.append(mainNode);
            if (footerNode) contentWrap.append(footerNode);
        }

        window.initSaloAppSidebar?.();
    };

    const renderOwnerEventCard = (ev) => `
        <article class="event-card-v2" data-card-href="/customer/event-detail.php?id=${ev.event_id}">
            ${ev.image_path ? `<div class="event-card-media"><img src="${esc(ev.image_path)}" alt="${esc(ev.image_alt)}" loading="lazy"></div>` : ''}
            <div class="event-card-body">
                <div class="event-card-top">
                    <span class="listing-category">${esc(ev.type_name)}</span>
                    <div class="event-card-badges">
                        <span class="status-badge status-visibility-${esc(ev.visibility)}">${ev.visibility === 'open' ? 'Open' : 'Private'}</span>
                    </div>
                </div>
                <h3 class="event-card-title"><a href="/customer/event-detail.php?id=${ev.event_id}">${esc(ev.event_name)}</a></h3>
                <ul class="event-card-meta">
                    <li><span>${esc(ev.event_date_formatted)}</span></li>
                    <li class="is-muted"><span>${esc(ev.event_location)}</span></li>
                </ul>
                <p class="event-card-summary">${esc(ev.services_summary)}</p>
            </div>
        </article>
    `;

    const renderJoinEventCard = (ev) => {
        const badge = ev.participant_status === 'going'
            ? '<span class="status-badge status-confirmed">Going</span>'
            : ev.participant_status === 'pending_approval'
                ? '<span class="status-badge status-pending">Requested</span>'
                : ev.invite_status === 'pending'
                    ? '<span class="status-badge status-pending">Invited</span>'
                    : '';

        return `
            <article class="event-card-v2" data-card-href="/customer/event-detail.php?id=${ev.event_id}">
                ${ev.image_path ? `<div class="event-card-media"><img src="${esc(ev.image_path)}" alt="${esc(ev.image_alt)}" loading="lazy"></div>` : ''}
                <div class="event-card-body">
                    <div class="event-card-top">
                        <span class="listing-category">${esc(ev.type_name)}</span>
                        ${badge ? `<div class="event-card-badges">${badge}</div>` : ''}
                    </div>
                    <h3 class="event-card-title"><a href="/customer/event-detail.php?id=${ev.event_id}">${esc(ev.event_name)}</a></h3>
                    <ul class="event-card-meta">
                        <li><span>${esc(ev.event_date_formatted)}</span></li>
                        <li class="is-muted"><span>${esc(ev.event_location)}</span></li>
                    </ul>
                    <p class="event-card-summary">Hosted by ${esc(ev.host_name)} · ${ev.going_count}/${ev.guest_count} going</p>
                </div>
            </article>
        `;
    };

    try {
        const res = await fetch('/api/home.php', { credentials: 'same-origin' });
        const data = await res.json();
        if (!data.ok) return;

        if (data.user) {
            renderLoggedHeader(data.user, Number(data.unread_notifications) || 0, data.admin_summary || null, data.csrf_token || '');

            const footerAccount = document.querySelector('#footer-account-links');
            const footerExplore = document.querySelector('#footer-explore-links');
            if (footerExplore && data.user.role === 'admin') {
                footerExplore.innerHTML = `
                    <h4>Admin</h4>
                    <a href="/admin/admin.php">Admin Dashboard</a>
                    ${data.user.admin_level === 'superadmin' ? '<a href="/admin/admin-management.php">Admin Management</a>' : ''}
                `;
            } else if (footerExplore && data.user.role === 'provider') {
                footerExplore.innerHTML = `
                    <h4>Provider</h4>
                    <a href="/provider/provider.php">Provider Portal</a>
                    <a href="/provider/provider.php#provider-listings">Listings</a>
                    <a href="/provider/provider.php#provider-bookings">Bookings</a>
                `;
            }
            if (footerAccount) {
                footerAccount.innerHTML = `
                    <h4>Account</h4>
                    <a href="/account/profile.php">My Profile</a>
                    ${data.user.role === 'customer' ? '<a href="/customer/bookings.php">My Bookings</a><a href="/customer/dashboard.php">Planning Hub</a>' : ''}
                `;
            }
        }

        if (data.is_logged_in_customer) {
            const mainEl = document.querySelector('#home-main');
            const categories = ['Venues', 'Catering', 'Photography', 'Decor and Styling', 'Music and Entertainment', 'Cakes and Desserts'];
            const eventsHtml = data.upcoming_events.length
                ? `<div class="event-card-grid editorial-event-grid">${data.upcoming_events.map(renderOwnerEventCard).join('')}</div>`
                : `<div class="empty-state-block editorial-empty"><p>No events yet. Plan your first one</p><a href="/customer/events.php#create-event" class="btn btn-primary">Plan an event</a></div>`;
            const listingsHtml = data.featured_listings.length
                ? `<div class="listing-grid home-services-grid editorial-services-grid">${data.featured_listings.map((l) => renderListingCard(l, true)).join('')}</div>`
                : '<p class="empty-state">Approved provider services will appear here as they become available.</p>';
            const joinableHtml = data.joinable_events.length
                ? `<div class="event-card-grid editorial-event-grid">${data.joinable_events.map(renderJoinEventCard).join('')}</div>`
                : '<p class="empty-state">No invitations or open events right now.</p>';

            const stats = data.customer_stats || {
                event_count: data.upcoming_events.length,
                booking_count: 0,
                pending_count: 0,
                confirmed_count: 0,
            };
            const nextEvent = data.upcoming_events[0] || null;
            const totalPendingResponses = data.upcoming_events.reduce(
                (sum, ev) => sum + (Number(ev.pending_count) || 0),
                0
            );
            const heroSummaryHtml = nextEvent
                ? `<p class="logged-hero-summary">Next up: <a href="/customer/event-detail.php?id=${nextEvent.event_id}"><strong>${esc(nextEvent.event_name)}</strong></a> · ${esc(nextEvent.event_date_formatted)}${totalPendingResponses > 0 ? ` · ${totalPendingResponses} pending provider ${totalPendingResponses === 1 ? 'response' : 'responses'}` : ''}</p>`
                : '<p class="logged-hero-summary">No upcoming events yet. Create an event to start requesting services and sharing invites.</p>';

            document.title = 'Salo | Celebration Overview';
            if (mainEl) {
                mainEl.className = 'logged-home-main dashboard-page';
                mainEl.innerHTML = `
                    <section class="customer-overview-band">
                        <div class="container page-stack">
                            <div class="dashboard-hero customer-home-overview">
                                <div>
                                    <h1>${data.user.is_first_time ? 'Welcome' : 'Welcome back'}, ${esc(data.user.first_name || 'there')}</h1>
                                    ${heroSummaryHtml}
                                </div>
                                <div class="hero-buttons">
                                    <a href="/customer/events.php#create-event" class="btn btn-primary">Plan an event</a>
                                    <a href="/customer/dashboard.php" class="btn btn-outline">Planning Hub</a>
                                </div>
                            </div>
                            <div class="stats-grid">
                                <a href="/customer/events.php" class="stat-card">
                                    <span>Active events</span>
                                    <strong>${Number(stats.event_count) || 0}</strong>
                                </a>
                                <a href="/customer/bookings.php" class="stat-card">
                                    <span>Service requests</span>
                                    <strong>${Number(stats.booking_count) || 0}</strong>
                                </a>
                                <a href="/customer/bookings.php" class="stat-card">
                                    <span>Confirmed services</span>
                                    <strong>${Number(stats.confirmed_count) || 0}</strong>
                                </a>
                                <a href="/customer/bookings.php" class="stat-card">
                                    <span>Awaiting provider</span>
                                    <strong>${Number(stats.pending_count) || 0}</strong>
                                </a>
                            </div>
                        </div>
                    </section>
                    <div class="logged-home-bands">
                        <div class="container"><div data-service-feedback class="service-feedback-toast" aria-live="polite"></div></div>
                        <section class="editorial-band editorial-band--ivory" data-reveal>
                            <div class="container">
                                <div class="editorial-band-header">
                                    <div><h2>Upcoming events</h2></div>
                                    <a href="/customer/events.php" class="view-link">View all →</a>
                                </div>
                                ${eventsHtml}
                            </div>
                        </section>
                        <section class="editorial-band editorial-band--blush" data-reveal>
                            <div class="container">
                                <div class="editorial-band-header">
                                    <div><h2>Available services</h2></div>
                                    <a href="/customer/services.php" class="view-link">Explore all services →</a>
                                </div>
                                <div class="category-chips" aria-label="Service categories">
                                    ${categories.map((c) => `<a href="/customer/services.php?category_name=${encodeURIComponent(c)}" class="category-chip">${esc(c)}</a>`).join('')}
                                </div>
                                ${listingsHtml}
                            </div>
                        </section>
                        <section class="editorial-band editorial-band--warm" data-reveal>
                            <div class="container">
                                <div class="editorial-band-header">
                                    <div><h2>Events you can join</h2></div>
                                    <a href="/customer/browse-events.php" class="view-link">Browse all →</a>
                                </div>
                                ${joinableHtml}
                            </div>
                        </section>
                    </div>
                `;
            }

            if (mainEl && !document.querySelector('[data-request-service-modal]')) {
                const modalWrap = document.createElement('div');
                modalWrap.innerHTML = `
                    <dialog id="request-service-modal"
                            class="confirm-dialog add-to-event-dialog"
                            aria-labelledby="request-service-title"
                            data-request-service-modal
                            data-book-url="/customer/book.php"
                            data-save-url="/customer/service-selection.php"
                            data-csrf="${esc(data.csrf_token || '')}"
                            data-events-endpoint="/customer/available-events.php"
                            data-plan-event-url="/customer/events.php#create-event">
                        <div class="confirm-dialog-inner">
                            <div class="edit-service-header">
                                <div>
                                    <h3 id="request-service-title" class="confirm-dialog-title" data-request-modal-title>Choose an event</h3>
                                    <p class="form-help" data-request-modal-subtitle>Select which event this service request is for.</p>
                                </div>
                                <button type="button" class="edit-service-close" aria-label="Close" data-close-dialog>&times;</button>
                            </div>
                            <div class="flash-message error" role="alert" data-request-modal-error hidden></div>
                            <form method="GET" action="/customer/book.php" class="add-to-event-form" data-request-modal-form>
                                <input type="hidden" name="listing_id" value="" data-request-modal-listing-id>
                                <div class="event-radio-list" data-request-modal-list role="radiogroup" aria-label="Your upcoming events"></div>
                                <div class="empty-state-block add-modal-empty" data-request-modal-empty hidden>
                                    <p class="empty-state">You don’t have any upcoming events yet. Create an event first to attach this request.</p>
                                    <a href="/customer/events.php#create-event" class="btn btn-primary" data-request-modal-plan-btn>Create an event</a>
                                </div>
                                <div class="edit-service-footer" data-request-modal-actions>
                                    <div class="add-modal-footer-link" data-request-modal-footer-link>
                                        <a href="/customer/events.php#create-event" class="view-link" data-request-modal-plan-link>Create an event</a>
                                    </div>
                                    <div class="edit-service-footer-actions">
                                        <button class="btn btn-outline" type="button" disabled data-request-modal-save>Save selection</button>
                                        <button class="btn btn-primary" type="submit" disabled data-request-modal-submit>Continue to request</button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </dialog>
                `;
                document.body.append(modalWrap.firstElementChild);
            }
            window.initSaloRequestServiceModal?.();
            return;
        }

        // Guest, Provider, or Admin view: populate Featured Services rail
        const rail = document.querySelector('#featured-service-list');
        const railControls = document.querySelector('#featured-rail-controls');
        if (rail) {
            if (data.featured_listings.length) {
                rail.innerHTML = data.featured_listings.map((l) => renderListingCard(l, false)).join('');
                if (railControls && data.featured_listings.length > 3) {
                    railControls.hidden = false;
                }
                window.syncSaloServiceRail?.();
            } else {
                rail.innerHTML = `
                    <div class="panel empty-state-block">
                        <h3>Services are coming soon</h3>
                        <p>Approved provider services will appear here as they become available.</p>
                        <a class="btn btn-outline" href="/customer/services.php">Browse all services</a>
                    </div>
                `;
            }
        }

        if (data.user && data.user.role === 'provider') {
            document.title = 'Salo | Provider Home';
            const mainEl = document.querySelector('#home-main');
            const summary = data.provider_summary || {
                business_name: 'Your business',
                registration_status: 'pending',
                pending_listings: 0,
                active_listings: 0,
                rejected_listings: 0,
                pending_bookings: 0,
                confirmed_bookings: 0,
            };
            const statusText = summary.registration_status === 'approved'
                ? ''
                : summary.registration_status === 'rejected'
                    ? 'Your provider profile application was not approved. Review your details in the Provider Portal.'
                    : 'Your provider profile is awaiting admin approval. Once approved, you can submit listings and confirm booking requests.';

            if (mainEl) {
                mainEl.className = 'dashboard-page';
                mainEl.innerHTML = `
                    <section class="customer-overview-band">
                        <div class="container page-stack">
                            <div class="dashboard-hero">
                                <div>
                                    <p class="logged-hero-greeting">${data.user.is_first_time ? 'Welcome' : 'Welcome back'}, ${esc(data.user.first_name || 'Provider')}</p>
                                    <h1>${esc(summary.business_name)}</h1>
                                    ${statusText ? `<p class="logged-hero-summary">${esc(statusText)}</p>` : ''}
                                </div>
                                <div class="hero-buttons">
                                    <span class="status-badge status-${esc(summary.registration_status)}">${esc(summary.registration_status.charAt(0).toUpperCase() + summary.registration_status.slice(1))}</span>
                                    <a href="/provider/provider.php" class="btn btn-primary">Open Provider Portal →</a>
                                </div>
                            </div>
                            <div class="stats-grid">
                                <a href="/provider/provider.php" class="stat-card">
                                    <span>Pending listing reviews</span>
                                    <strong>${Number(summary.pending_listings) || 0}</strong>
                                </a>
                                <a href="/provider/provider.php" class="stat-card">
                                    <span>Active listings</span>
                                    <strong>${Number(summary.active_listings) || 0}</strong>
                                </a>
                                <a href="/provider/provider.php" class="stat-card">
                                    <span>Incoming requests</span>
                                    <strong>${Number(summary.pending_bookings) || 0}</strong>
                                </a>
                                <a href="/provider/provider.php" class="stat-card">
                                    <span>Confirmed bookings</span>
                                    <strong>${Number(summary.confirmed_bookings) || 0}</strong>
                                </a>
                            </div>
                        </div>
                    </section>
                `;
            }
            return;
        } else if (data.user && data.user.role === 'admin') {
            document.title = 'Salo | Admin Overview';
            const mainEl = document.querySelector('#home-main');
            const summary = data.admin_summary || {
                pending_providers: 0,
                pending_listings: 0,
                user_count: 0,
                event_count: 0,
                booking_count: 0,
                payment_count: 0,
                review_count: 0,
            };
            document.title = 'Salo | Admin Dashboard';
            if (mainEl) {
                mainEl.className = 'dashboard-page';
                mainEl.innerHTML = `
                    <section class="customer-overview-band">
                        <div class="container page-stack">
                            <div class="dashboard-hero">
                                <div>
                                    <h1>${data.user.is_first_time ? 'Welcome' : 'Welcome back'}, ${esc(data.user.first_name || 'Admin')}</h1>
                                </div>
                                <div class="hero-buttons">
                                    <a href="/admin/admin.php" class="btn btn-primary">Open Admin Dashboard →</a>
                                    ${data.user.admin_level === 'superadmin' ? '<a href="/admin/admin-management.php" class="btn btn-outline">Admin Management</a>' : ''}
                                </div>
                            </div>
                            <div class="stats-grid">
                                <a href="/admin/providers.php?status=pending" class="stat-card">
                                    <span>Pending providers</span>
                                    <strong>${Number(summary.pending_providers) || 0}</strong>
                                </a>
                                <a href="/admin/listings.php?status=pending" class="stat-card">
                                    <span>Pending listings</span>
                                    <strong>${Number(summary.pending_listings) || 0}</strong>
                                </a>
                                <a href="/admin/users.php" class="stat-card">
                                    <span>Users</span>
                                    <strong>${Number(summary.user_count) || 0}</strong>
                                </a>
                                <a href="/admin/events-bookings.php" class="stat-card">
                                    <span>Bookings</span>
                                    <strong>${Number(summary.booking_count) || 0}</strong>
                                </a>
                            </div>
                        </div>
                    </section>
                `;
            }
            return;
        }
    } catch (err) {
        // Fallback: keep static guest HTML intact.
    }
});
