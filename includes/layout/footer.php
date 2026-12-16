<?php
/**
 * Shared site footer and closing HTML tags.
 *
 * Expected optional variables:
 * - bool $hideFooter Set true to omit the <footer> element (e.g. auth pages).
 */

$footerUser = $_SESSION['user'] ?? null;
$footerRole = (string) ($footerUser['role'] ?? '');
$hideFooter = !empty($hideFooter);
?>
<?php if (!$hideFooter): ?>
<footer>
    <div class="container">
        <div class="footer-content">
            <div class="footer-brand">
                <a href="<?= h($footerUser ? roleHome($footerRole) : '/index.html') ?>" class="logo" style="color:white;">
                    <?= renderBrandWordmark() ?>
                </a>
                <p>
                    <?= $footerRole === 'admin'
                        ? 'Salo marketplace administration for provider reviews, listings, and platform activity.'
                        : 'Bringing people, services, and celebrations together. Make every occasion worth remembering.' ?>
                </p>
            </div>

            <div class="footer-links">
                <h4><?= $footerRole === 'admin' ? 'Admin' : 'Explore' ?></h4>
                <?php if ($footerRole === 'customer'): ?>
                    <a href="/index.html">Home</a>
                    <a href="/customer/events.php">My Events</a>
                    <a href="/customer/services.php">Explore Services</a>
                    <a href="/customer/browse-events.php">Browse Events</a>
                <?php elseif ($footerRole === 'provider'): ?>
                    <a href="/index.html">Dashboard</a>
                    <a href="/provider/provider.php">Provider Portal</a>
                    <a href="/provider/provider.php#provider-listings">Listings</a>
                    <a href="/provider/provider.php#provider-bookings">Bookings</a>
                <?php elseif ($footerRole === 'admin'): ?>
                    <a href="/admin/admin.php">Admin Dashboard</a>
                    <?php if (($footerUser['admin_level'] ?? '') === 'superadmin'): ?>
                        <a href="/admin/admin-management.php">Admin Management</a>
                    <?php endif; ?>
                <?php else: ?>
                    <a href="/index.html#discover">Discover</a>
                    <a href="/customer/services.php">Explore Services</a>
                    <a href="/index.html#how-it-works">How It Works</a>
                    <a href="/customer/browse-events.php">Browse Events</a>
                <?php endif; ?>
            </div>

            <div class="footer-links">
                <h4>Account</h4>
                <?php if ($footerUser): ?>
                    <a href="/account/profile.php">My Profile</a>
                    <?php if ($footerRole === 'customer'): ?>
                        <a href="/customer/bookings.php">My Bookings</a>
                        <a href="/customer/dashboard.php">Planning Hub</a>
                    <?php endif; ?>
                <?php else: ?>
                    <a href="/auth/login.html">Log In</a>
                    <a href="/auth/register.html">Create Account</a>
                    <a href="/auth/register.html?role=provider">Become a Provider</a>
                <?php endif; ?>
            </div>
        </div>

        <div class="copyright">
            &copy; <?= date('Y') ?> <?= h(APP_NAME) ?>
        </div>
    </div>
</footer>
<?php endif; ?>
<?php if ($footerUser): ?>
    </div>
</div>
<?php endif; ?>

</body>
</html>
