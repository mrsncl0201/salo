<?php
$activeViewRole = (string) ($_SESSION['user']['role'] ?? $profile['role']);
$profileHomeLabel = match ($activeViewRole) {
    'admin' => 'Dashboard',
    'provider' => 'Provider Portal',
    default => 'Home',
};
$profileHomeHref = roleHome($activeViewRole);
$profileIsAdmin = $activeViewRole === 'admin';
$profileActualIsAdmin = $profile['role'] === 'admin';
$profileRoleLabel = ($profileActualIsAdmin && (($_SESSION['user']['admin_level'] ?? '') === 'superadmin'))
    ? 'Superadmin'
    : ucfirst($profile['role']);
$profileCanSwitchView = canSwitchToRegularView();
$profileIsRegularView = isViewingAsRegular();
?>
<main class="dashboard-page">
    <div class="container page-stack<?= $profileIsAdmin ? ' admin-main' : '' ?>">
        <?php renderBreadcrumbs([['label' => $profileHomeLabel, 'href' => $profileHomeHref], ['label' => 'My Profile']]); ?>

        <?php if ($successMessage): ?>
            <div class="flash-message success" role="status"><?= h($successMessage) ?></div>
        <?php endif; ?>
        <?php if ($errorMessage): ?>
            <div class="flash-message error" role="alert"><?= h($errorMessage) ?></div>
        <?php endif; ?>

        <div class="dashboard-hero">
            <div>
                <h2>My Profile</h2>
            </div>
            <span class="role-pill"><?= h($profileRoleLabel) ?></span>
        </div>

        <section class="panel">
            <form method="POST" class="auth-form-grid">
                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                <div class="field-group">
                    <label for="first_name">First name</label>
                    <input id="first_name" name="first_name" maxlength="100" value="<?= h($_POST['first_name'] ?? $profile['first_name']) ?>" required>
                </div>
                <div class="field-group">
                    <label for="last_name">Last name</label>
                    <input id="last_name" name="last_name" maxlength="100" value="<?= h($_POST['last_name'] ?? $profile['last_name']) ?>" required>
                </div>
                <div class="field-group">
                    <label for="email">Email address</label>
                    <input id="email" type="email" value="<?= h($profile['email']) ?>" disabled>
                </div>
                <div class="field-group">
                    <label for="phone_number">Phone number</label>
                    <input id="phone_number" name="phone_number" type="tel" maxlength="20" value="<?= h($_POST['phone_number'] ?? $profile['phone_number']) ?>">
                </div>
                <div class="field-group">
                    <label for="current_password">Current password</label>
                    <input id="current_password" name="current_password" type="password" autocomplete="current-password">
                </div>
                <div class="field-group">
                    <label for="new_password">New password</label>
                    <input id="new_password" name="new_password" type="password" minlength="8" autocomplete="new-password">
                </div>
                <div class="field-group field-full">
                    <button class="btn btn-primary" type="submit">Save changes</button>
                </div>
            </form>
        </section>

        <section class="panel profile-session-panel">
            <div class="panel-header">
                <h3>Session</h3>
                <div class="profile-session-actions">
                    <?php if ($profileCanSwitchView): ?>
                        <form method="POST" action="/account/switch-view.php" class="view-switch-inline-form">
                            <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                            <input type="hidden" name="target_view" value="<?= $profileIsRegularView ? 'default' : 'customer' ?>">
                            <button type="submit" class="btn btn-outline">
                                <?= $profileIsRegularView ? 'Back to ' . h($profileRoleLabel) . ' View' : 'Switch to Regular View' ?>
                            </button>
                        </form>
                    <?php endif; ?>
                    <a href="/auth/logout.php" class="btn btn-outline">Log Out</a>
                </div>
            </div>
        </section>
    </div>
</main>
