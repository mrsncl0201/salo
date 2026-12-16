<main class="auth-page">
    <div class="container auth-wrap">
        <div class="auth-card auth-card-wide">
            <div class="auth-header">
                <h1>Create your account</h1>
                <p>Join <?= h(APP_NAME) ?> and start planning or offering event services.</p>
            </div>

            <?php if ($errorMessage): ?>
                <div class="flash-message error" role="alert"><?= h($errorMessage) ?></div>
            <?php elseif ($successMessage): ?>
                <div class="flash-message success" role="status"><?= h($successMessage) ?></div>
            <?php endif; ?>

            <form action="/auth/register.html" method="POST" class="auth-form-grid">
                <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                <input type="hidden" name="invite" value="<?= h($inviteToken) ?>">
                <div class="field-group">
                    <label for="first_name">First name</label>
                    <input id="first_name" name="first_name" type="text" maxlength="100" value="<?= h($_POST['first_name'] ?? '') ?>" autocomplete="given-name" required>
                </div>
                <div class="field-group">
                    <label for="last_name">Last name</label>
                    <input id="last_name" name="last_name" type="text" maxlength="100" value="<?= h($_POST['last_name'] ?? '') ?>" autocomplete="family-name" required>
                </div>
                <div class="field-group">
                    <label for="phone_number">Phone number</label>
                    <input id="phone_number" name="phone_number" type="tel" maxlength="20" value="<?= h($_POST['phone_number'] ?? '') ?>" autocomplete="tel">
                </div>
                <div class="field-group">
                    <label for="email">Email address</label>
                    <input id="email" name="email" type="email" maxlength="255" value="<?= h($_POST['email'] ?? '') ?>" autocomplete="email" required>
                </div>
                <div class="field-group">
                    <label for="password">Password</label>
                    <div class="password-input-wrap">
                        <input id="password" name="password" type="password" minlength="8"
                               pattern="(?=.*[A-Z])(?=.*[a-z])(?=.*[0-9]).{8,}"
                               title="Use at least 8 characters, including an uppercase letter, a lowercase letter, and a number."
                               autocomplete="new-password" aria-describedby="password-requirements" required>
                        <button class="password-visibility-toggle" type="button" data-password-toggle
                                aria-label="Show password" aria-pressed="false">Show</button>
                    </div>
                    <ul class="password-requirements" id="password-requirements" data-password-requirements aria-label="Password requirements" hidden>
                        <li data-password-rule="length">At least 8 characters</li>
                        <li data-password-rule="uppercase">One uppercase letter</li>
                        <li data-password-rule="lowercase">One lowercase letter</li>
                        <li data-password-rule="number">At least one number</li>
                    </ul>
                </div>
                <div class="field-group">
                    <label for="role">Account type</label>
                    <select id="role" name="role" required>
                        <option value="customer" <?= $selectedRole === 'customer' ? 'selected' : '' ?>>Customer (Plan events)</option>
                        <option value="provider" <?= $selectedRole === 'provider' ? 'selected' : '' ?>>Service provider (Offer services)</option>
                    </select>
                </div>
                <div class="field-group field-full" data-provider-field<?= $selectedRole !== 'provider' ? ' hidden' : '' ?>>
                    <label for="business_name">Business name <span class="field-hint">(required for providers)</span></label>
                    <input id="business_name" name="business_name" type="text" maxlength="150" value="<?= h($_POST['business_name'] ?? '') ?>">
                </div>
                <div class="field-group field-full" data-provider-field<?= $selectedRole !== 'provider' ? ' hidden' : '' ?>>
                    <label for="business_address">Business location</label>
                    <input id="business_address" name="business_address" type="text" maxlength="255" value="<?= h($_POST['business_address'] ?? '') ?>">
                </div>
                <div class="field-group field-full" data-provider-field<?= $selectedRole !== 'provider' ? ' hidden' : '' ?>>
                    <label for="business_description">About your services</label>
                    <textarea id="business_description" name="business_description" rows="3"><?= h($_POST['business_description'] ?? '') ?></textarea>
                </div>
                <div class="field-group field-full">
                    <button type="submit" class="btn btn-primary btn-block">Create Account</button>
                </div>
            </form>

            <div class="auth-meta">
                <span>Already have an account?</span>
                <a href="/auth/login.html<?= $inviteToken !== '' ? '?invite=' . rawurlencode($inviteToken) : '' ?>">Log in</a>
            </div>
        </div>
    </div>
</main>
