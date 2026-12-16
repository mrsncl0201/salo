<main class="auth-page">
    <div class="container auth-wrap">
        <div class="auth-card">
            <div class="auth-header">
                <p class="eyebrow">Welcome back</p>
                <h1>Log in to <?= h(APP_NAME) ?></h1>
                <p>Access your event plans, bookings, and service updates.</p>
            </div>

            <?php if ($errorMessage): ?>
                <div class="flash-message error" role="alert"><?= h($errorMessage) ?></div>
            <?php elseif ($successMessage): ?>
                <div class="flash-message success" role="status"><?= h($successMessage) ?></div>
            <?php endif; ?>

            <form method="POST" class="auth-form">
                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                <input type="hidden" name="next" value="<?= h($nextPath) ?>">
                <input type="hidden" name="invite" value="<?= h($inviteToken) ?>">
                <div class="field-group">
                    <label for="email">Email address</label>
                    <input id="email" name="email" type="email" value="<?= h($_POST['email'] ?? '') ?>" autocomplete="email" required>
                </div>
                <div class="field-group">
                    <label for="password">Password</label>
                    <input id="password" name="password" type="password" autocomplete="current-password" required>
                </div>
                <button type="submit" class="btn btn-primary btn-block">Log In</button>
            </form>

            <div class="auth-meta">
                <span>Need an account?</span>
                <a href="/auth/register.html<?= $inviteToken !== '' ? '?invite=' . rawurlencode($inviteToken) : '' ?>">Create one here</a>
            </div>
        </div>
    </div>
</main>
