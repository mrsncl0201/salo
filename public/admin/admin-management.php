<?php

require_once dirname(__DIR__, 2) . '/includes/functions.php';

$user = requireSuperadmin();
$pdo = getDbConnection();
$successMessage = getFlash('success');
$errorMessage = getFlash('error');
$formOpen = $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['action'] ?? '') === 'create_admin';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken()) {
        $errorMessage = 'Your form expired. Please try again.';
    } elseif (($_POST['action'] ?? '') === 'create_admin') {
        $firstName = trim((string) ($_POST['first_name'] ?? ''));
        $lastName = trim((string) ($_POST['last_name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $phoneNumber = trim((string) ($_POST['phone_number'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
        $passwordIsValid = strlen($password) >= 8
            && preg_match('/[A-Z]/', $password)
            && preg_match('/[a-z]/', $password)
            && preg_match('/[0-9]/', $password);

        if (
            $firstName === '' || strlen($firstName) > 100
            || $lastName === '' || strlen($lastName) > 100
            || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255
            || $phoneNumber === '' || strlen($phoneNumber) > 20
            || !$passwordIsValid || strlen($password) > 72
        ) {
            $errorMessage = 'Enter valid names, email, and contact number. Passwords need at least 8 characters, an uppercase letter, a lowercase letter, and a number.';
        } elseif (!hash_equals($password, $confirmPassword)) {
            $errorMessage = 'The passwords do not match.';
        } else {
            try {
                $emailCheck = $pdo->prepare('SELECT 1 FROM ACCOUNT WHERE email = :email LIMIT 1');
                $emailCheck->execute([':email' => $email]);
                if ($emailCheck->fetchColumn()) {
                    $errorMessage = 'An account with this email already exists.';
                } else {
                    $pdo->beginTransaction();

                    $userInsert = $pdo->prepare(
                        'INSERT INTO `USER` (first_name, last_name, phone_number)
                         VALUES (:first_name, :last_name, :phone_number)'
                    );
                    $userInsert->execute([
                        ':first_name' => $firstName,
                        ':last_name' => $lastName,
                        ':phone_number' => $phoneNumber,
                    ]);
                    $newUserId = (int) $pdo->lastInsertId();

                    $accountInsert = $pdo->prepare(
                        'INSERT INTO ACCOUNT (user_id, email, password_hash, role, account_status)
                         VALUES (:user_id, :email, :password_hash, \'admin\', \'active\')'
                    );
                    $accountInsert->execute([
                        ':user_id' => $newUserId,
                        ':email' => $email,
                        ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    ]);

                    $adminInsert = $pdo->prepare(
                        'INSERT INTO ADMIN (user_id, admin_level) VALUES (:user_id, \'admin\')'
                    );
                    $adminInsert->execute([':user_id' => $newUserId]);
                    $newAdminId = (int) $pdo->lastInsertId();

                    $activityInsert = $pdo->prepare(
                        'INSERT INTO ADMIN_ACTIVITY_LOG
                            (admin_id, action, target_type, target_id, details)
                         VALUES
                            (:admin_id, \'CREATE_ADMIN\', \'ADMIN\', :target_id, :details)'
                    );
                    $activityInsert->execute([
                        ':admin_id' => $user['admin_id'],
                        ':target_id' => $newAdminId,
                        ':details' => sprintf(
                            'Created administrator %s %s (%s).',
                            $firstName,
                            $lastName,
                            $email
                        ),
                    ]);

                    $pdo->commit();
                    setFlash('success', 'Administrator account created.');
                    redirect('admin-management.php?admin_id=' . $newAdminId . '#admin-details');
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Administrator creation database error: ' . $e->getMessage());
                $errorMessage = (int) ($e->errorInfo[1] ?? 0) === 1062
                    ? 'An account with this email already exists.'
                    : 'We could not create the administrator account right now. Please try again.';
            }
        }
    } elseif (($_POST['action'] ?? '') === 'update_admin_status') {
        $targetAdminId = filter_var($_POST['admin_id'] ?? null, FILTER_VALIDATE_INT);
        $newStatus = (string) ($_POST['status'] ?? '');
        if (!$targetAdminId || !in_array($newStatus, ['active', 'suspended'], true)) {
            $errorMessage = 'Choose a valid administrator account action.';
        } elseif ($targetAdminId === (int) $user['admin_id']) {
            $errorMessage = 'You cannot deactivate your own administrator account.';
        } else {
            try {
                $pdo->beginTransaction();

                $pdo->query('SELECT admin_id FROM ADMIN ORDER BY admin_id FOR UPDATE')->fetchAll();
                $targetStmt = $pdo->prepare(
                    'SELECT ad.admin_id, ad.user_id, ad.admin_level, ac.account_status,
                            u.first_name, u.last_name, ac.email
                     FROM ADMIN ad
                     INNER JOIN ACCOUNT ac ON ac.user_id = ad.user_id
                     INNER JOIN `USER` u ON u.user_id = ad.user_id
                     WHERE ad.admin_id = :admin_id AND ac.role = \'admin\'
                     LIMIT 1
                     FOR UPDATE'
                );
                $targetStmt->execute([':admin_id' => $targetAdminId]);
                $targetAdmin = $targetStmt->fetch();

                if (!$targetAdmin) {
                    $pdo->rollBack();
                    $errorMessage = 'Administrator account not found.';
                } elseif ($targetAdmin['account_status'] === $newStatus) {
                    $pdo->rollBack();
                    $errorMessage = 'That administrator account already has this status.';
                } else {
                    $canUpdateStatus = true;
                    if ($newStatus === 'suspended' && $targetAdmin['admin_level'] === 'superadmin') {
                        $superadminsStmt = $pdo->query(
                            'SELECT ac.account_status
                             FROM ADMIN ad
                             INNER JOIN ACCOUNT ac ON ac.user_id = ad.user_id
                             WHERE ad.admin_level = \'superadmin\'
                             ORDER BY ad.admin_id
                             FOR UPDATE'
                        );
                        $activeSuperadminCount = count(array_filter(
                            $superadminsStmt->fetchAll(PDO::FETCH_COLUMN),
                            static fn (string $status): bool => $status === 'active'
                        ));
                        if ($activeSuperadminCount <= 1) {
                            $pdo->rollBack();
                            $errorMessage = 'The last active Superadmin cannot be deactivated.';
                            $canUpdateStatus = false;
                        }
                    }

                    if ($canUpdateStatus) {
                        $statusUpdate = $pdo->prepare(
                            'UPDATE ACCOUNT SET account_status = :status WHERE user_id = :user_id'
                        );
                        $statusUpdate->execute([
                            ':status' => $newStatus,
                            ':user_id' => $targetAdmin['user_id'],
                        ]);
                        $activityInsert = $pdo->prepare(
                            'INSERT INTO ADMIN_ACTIVITY_LOG
                                (admin_id, action, target_type, target_id, details)
                             VALUES
                                (:admin_id, :action, \'ADMIN\', :target_id, :details)'
                        );
                        $activityInsert->execute([
                            ':admin_id' => $user['admin_id'],
                            ':action' => $newStatus === 'active' ? 'ACTIVATE_ADMIN' : 'DEACTIVATE_ADMIN',
                            ':target_id' => $targetAdminId,
                            ':details' => sprintf(
                                'Changed administrator %s (%s) status to %s.',
                                $targetAdmin['first_name'] . ' ' . $targetAdmin['last_name'],
                                $targetAdmin['email'],
                                $newStatus
                            ),
                        ]);
                        $pdo->commit();
                        setFlash(
                            'success',
                            'Administrator account ' . ($newStatus === 'active' ? 'activated.' : 'deactivated.')
                        );
                        redirect('admin-management.php?admin_id=' . $targetAdminId . '#admin-details');
                    }
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Administrator status update database error: ' . $e->getMessage());
                $errorMessage = 'We could not update that administrator account. Please try again.';
            }
        }
    } else {
        $errorMessage = 'Choose a valid administrator account action.';
    }
}

$admins = [];
$selectedAdmin = null;
try {
    $admins = $pdo->query(
        'SELECT ad.admin_id, ad.admin_level, ad.created_at AS admin_created_at,
                ac.account_status, ac.email, ac.created_at AS account_created_at,
                ac.last_login, u.user_id, u.first_name, u.last_name, u.phone_number
         FROM ADMIN ad
         INNER JOIN ACCOUNT ac ON ac.user_id = ad.user_id
         INNER JOIN `USER` u ON u.user_id = ad.user_id
         WHERE ac.role = \'admin\'
         ORDER BY ad.admin_id'
    )->fetchAll();

    $selectedAdminId = filter_var($_GET['admin_id'] ?? null, FILTER_VALIDATE_INT);
    if ($selectedAdminId) {
        $selectedStmt = $pdo->prepare(
            'SELECT ad.admin_id, ad.admin_level, ad.created_at AS admin_created_at,
                    ac.account_status, ac.email, ac.created_at AS account_created_at,
                    ac.last_login, u.user_id, u.first_name, u.last_name, u.phone_number
             FROM ADMIN ad
             INNER JOIN ACCOUNT ac ON ac.user_id = ad.user_id
             INNER JOIN `USER` u ON u.user_id = ad.user_id
             WHERE ad.admin_id = :admin_id AND ac.role = \'admin\'
             LIMIT 1'
        );
        $selectedStmt->execute([':admin_id' => $selectedAdminId]);
        $selectedAdmin = $selectedStmt->fetch() ?: null;
        if (!$selectedAdmin) {
            $errorMessage = $errorMessage ?: 'Administrator account not found.';
        }
    }
} catch (PDOException $e) {
    error_log('Administrator management query error: ' . $e->getMessage());
    $admins = [];
    $selectedAdmin = null;
    $errorMessage = $errorMessage ?: 'Administrator records are temporarily unavailable.';
}
$pageTitle = APP_NAME . ' | Admin Management';
$bodyClass = 'dashboard-body';

require dirname(__DIR__, 2) . '/includes/layout/header.php';
?>

    <main class="dashboard-page">
        <div class="container page-stack admin-main">
                <?php renderBreadcrumbs([
                    ['label' => 'Dashboard', 'href' => '/admin/admin.php'],
                    ['label' => 'Admin management'],
                ]); ?>
            <?php if ($successMessage): ?><div class="flash-message success" role="status"><?= h($successMessage) ?></div><?php endif; ?>
            <?php if ($errorMessage): ?><div class="flash-message error" role="alert"><?= h($errorMessage) ?></div><?php endif; ?>

            <div class="dashboard-hero admin-hero">
                <div>
                    <h2>Admin management</h2>
                </div>
            </div>

            <?php if ($selectedAdmin): ?>
                <section class="panel" id="admin-details">
                    <div class="panel-header"><h3>Administrator details</h3><span><?= h(strtoupper($selectedAdmin['admin_level'])) ?></span></div>
                    <div class="admin-detail-grid">
                        <div><span>Name</span><strong><?= h($selectedAdmin['first_name'] . ' ' . $selectedAdmin['last_name']) ?></strong></div>
                        <div><span>Email</span><strong><?= h($selectedAdmin['email']) ?></strong></div>
                        <div><span>Contact number</span><strong><?= h($selectedAdmin['phone_number'] ?: 'Not provided') ?></strong></div>
                        <div><span>Status</span><strong><?= h(ucfirst($selectedAdmin['account_status'])) ?></strong></div>
                        <div><span>Created</span><strong><?= h(date('M j, Y', strtotime($selectedAdmin['admin_created_at']))) ?></strong></div>
                        <div><span>Last sign in</span><strong><?= $selectedAdmin['last_login'] ? h(date('M j, Y g:i A', strtotime($selectedAdmin['last_login']))) : 'Never' ?></strong></div>
                    </div>
                </section>
            <?php endif; ?>

            <section class="panel">
                <div class="panel-header admin-list-header">
                    <div class="admin-list-title">
                        <h3>Administrator accounts</h3>
                        <span><?= count($admins) ?></span>
                    </div>
                    <button class="btn btn-primary" type="button" data-open-admin-form
                            aria-expanded="<?= $formOpen ? 'true' : 'false' ?>"
                            aria-controls="administrator-form"><?= $formOpen ? 'Close form' : 'Add Administrator' ?></button>
                </div>
                <div class="admin-create-panel" id="administrator-form"<?= $formOpen ? '' : ' hidden' ?>>
                    <form method="POST" action="admin-management.php#administrator-form" class="auth-form-grid">
                        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                        <input type="hidden" name="action" value="create_admin">
                        <div class="field-group">
                            <label for="first_name">First name</label>
                            <input id="first_name" name="first_name" type="text" maxlength="100"
                                   value="<?= h($_POST['first_name'] ?? '') ?>" autocomplete="given-name" required>
                        </div>
                        <div class="field-group">
                            <label for="last_name">Last name</label>
                            <input id="last_name" name="last_name" type="text" maxlength="100"
                                   value="<?= h($_POST['last_name'] ?? '') ?>" autocomplete="family-name" required>
                        </div>
                        <div class="field-group">
                            <label for="admin_email">Email</label>
                            <input id="admin_email" name="email" type="email" maxlength="255"
                                   value="<?= h($_POST['email'] ?? '') ?>" autocomplete="email" required>
                        </div>
                        <div class="field-group">
                            <label for="phone_number">Contact number</label>
                            <input id="phone_number" name="phone_number" type="tel" maxlength="20"
                                   value="<?= h($_POST['phone_number'] ?? '') ?>" autocomplete="tel" required>
                        </div>
                        <div class="field-group">
                            <label for="admin_password">Password</label>
                            <input id="admin_password" name="password" type="password" minlength="8" maxlength="72"
                                   pattern="(?=.*[A-Z])(?=.*[a-z])(?=.*[0-9]).{8,}"
                                   title="Use at least 8 characters, including an uppercase letter, a lowercase letter, and a number."
                                   autocomplete="new-password" required>
                        </div>
                        <div class="field-group">
                            <label for="confirm_password">Confirm password</label>
                            <input id="confirm_password" name="confirm_password" type="password" minlength="8" maxlength="72"
                                   autocomplete="new-password" required>
                        </div>
                        <div class="field-group field-full">
                            <p class="form-help">Passwords need at least 8 characters, an uppercase letter, a lowercase letter, and a number. New accounts are created as regular Admins.</p>
                        </div>
                        <div class="field-group field-full">
                            <button type="submit" class="btn btn-primary">Create administrator</button>
                        </div>
                    </form>
                </div>
                <?php if ($admins): ?>
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead><tr><th>Name</th><th>Email</th><th>Level</th><th>Status</th><th>Created</th><th>Actions</th></tr></thead>
                            <tbody>
                                <?php foreach ($admins as $admin): ?>
                                    <tr>
                                        <td><?= h($admin['first_name'] . ' ' . $admin['last_name']) ?></td>
                                        <td><?= h($admin['email']) ?></td>
                                        <td><?= h(ucfirst($admin['admin_level'])) ?></td>
                                        <td><?= h(ucfirst($admin['account_status'])) ?></td>
                                        <td><?= h(date('M j, Y', strtotime($admin['admin_created_at']))) ?></td>
                                        <td>
                                            <div class="admin-table-actions">
                                                <a href="admin-management.php?admin_id=<?= (int) $admin['admin_id'] ?>#admin-details">View details</a>
                                                <?php if ((int) $admin['admin_id'] === (int) $user['admin_id']): ?>
                                                    <span class="field-hint">Your account</span>
                                                <?php else: ?>
                                                    <form method="POST">
                                                        <input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>">
                                                        <input type="hidden" name="action" value="update_admin_status">
                                                        <input type="hidden" name="admin_id" value="<?= (int) $admin['admin_id'] ?>">
                                                        <button class="btn <?= $admin['account_status'] === 'active' ? 'btn-outline' : 'btn-primary' ?>"
                                                                type="submit" name="status"
                                                                value="<?= $admin['account_status'] === 'active' ? 'suspended' : 'active' ?>">
                                                            <?= $admin['account_status'] === 'active' ? 'Deactivate' : 'Activate' ?>
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="empty-state">No administrator accounts are available.</p>
                <?php endif; ?>
            </section>
        </div>
    </main>

<?php require dirname(__DIR__, 2) . '/includes/layout/footer.php'; ?>
