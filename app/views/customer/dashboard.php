<main class="dashboard-page">
    <div class="container page-stack">
        <?php renderBreadcrumbs([['label' => 'Home', 'href' => '/index.html'], ['label' => 'Planning Hub']]); ?>

        <?php if ($successMessage): ?>
            <div class="flash-message success" role="status"><?= h($successMessage) ?></div>
        <?php elseif ($errorMessage): ?>
            <div class="flash-message error" role="alert"><?= h($errorMessage) ?></div>
        <?php endif; ?>

        <div class="dashboard-hero">
            <div>
                <h2>Your planning hub, <?= h($user['first_name']) ?></h2>
            </div>
            <div class="hero-buttons">
                <a href="/customer/events.php#create-event" class="btn btn-primary">Plan an event</a>
                <a href="/account/profile.php" class="btn btn-outline">My Profile</a>
            </div>
        </div>

        <div class="stats-grid">
            <a href="/customer/events.php" class="stat-card">
                <span>Your events</span>
                <strong><?= (int) $stats['event_count'] ?></strong>
            </a>
            <a href="/customer/bookings.php" class="stat-card">
                <span>Service requests</span>
                <strong><?= (int) $stats['booking_count'] ?></strong>
            </a>
            <a href="/customer/bookings.php" class="stat-card">
                <span>Confirmed services</span>
                <strong><?= (int) $stats['confirmed_count'] ?></strong>
            </a>
            <a href="/customer/bookings.php" class="stat-card">
                <span>Awaiting provider</span>
                <strong><?= (int) $stats['pending_count'] ?></strong>
            </a>
        </div>

        <section class="panel">
            <div class="panel-header">
                <h3>Upcoming events</h3>
                <a class="view-link" href="/customer/events.php">View all →</a>
            </div>
            <?php if ($upcomingEvents): ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Event</th>
                                <th>Date</th>
                                <th>Location</th>
                                <th>Services</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($upcomingEvents as $event): ?>
                                <?php $evBookingCount = count($eventBookingsMap[(int) $event['event_id']] ?? []); ?>
                                <tr>
                                    <td>
                                        <a href="/customer/events.php?edit_id=<?= (int) $event['event_id'] ?>"><?= h($event['event_name']) ?></a>
                                        <small><?= h($event['type_name']) ?></small>
                                    </td>
                                    <td><?= h(date('M j, Y', strtotime($event['event_date']))) ?></td>
                                    <td><?= h($event['event_location'] ?: 'Location not set') ?></td>
                                    <td><?= $evBookingCount ?> active</td>
                                    <td>
                                        <a class="btn btn-outline btn-sm" href="/customer/services.php?event_id=<?= (int) $event['event_id'] ?>">Find services</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="empty-state">No upcoming events yet. Plan an event to get started.</p>
                <a class="btn btn-subtle" href="/customer/events.php#create-event">Plan your first event →</a>
            <?php endif; ?>
        </section>

        <section class="panel">
            <div class="panel-header">
                <h3>Recent booking updates</h3>
                <a class="view-link" href="/customer/bookings.php">View all →</a>
            </div>
            <?php if ($recentBookings): ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Service</th>
                                <th>Event</th>
                                <th>Date</th>
                                <th>Price</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentBookings as $booking): ?>
                                <tr>
                                    <td>
                                        <?= h($booking['listing_name']) ?>
                                        <small><?= h($booking['business_name']) ?></small>
                                    </td>
                                    <td>
                                        <a href="/customer/events.php?edit_id=<?= (int) $booking['event_id'] ?>#event-services"><?= h($booking['event_name']) ?></a>
                                    </td>
                                    <td><?= h(date('M j, Y', strtotime($booking['booking_date']))) ?></td>
                                    <td><?= h(formatPrice($booking['agreed_price'], 'custom')) ?><small>Payment is not collected in this demo</small></td>
                                    <td>
                                        <span class="status-badge status-<?= h(bookingStatusClass($booking['booking_status'])) ?>">
                                            <?= h(bookingStatusLabel($booking['booking_status'])) ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="empty-state">No service requests yet. Open one of your events or browse services to send a booking request.</p>
                <a class="btn btn-subtle" href="/customer/events.php">View your events →</a>
            <?php endif; ?>
        </section>
    </div>
</main>
