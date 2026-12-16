<?php

require_once dirname(__DIR__, 2) . '/includes/functions.php';

header('Content-Type: application/json; charset=UTF-8');

$action = (string) ($_GET['action'] ?? $_POST['action'] ?? 'session');

function jsonResponse(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action === 'session') {
    $user = $_SESSION['user'] ?? null;
    $flashError = getFlash('error');
    $flashSuccess = getFlash('success');

    jsonResponse([
        'ok' => true,
        'authenticated' => (bool) $user,
        'user' => $user ? [
            'user_id' => (int) $user['user_id'],
            'first_name' => $user['first_name'],
            'last_name' => $user['last_name'],
            'email' => $user['email'],
            'role' => $user['role'],
            'actual_role' => getActualRole($user),
            'admin_level' => $user['admin_level'] ?? null,
            'can_switch_view' => canSwitchToRegularView($user),
            'is_regular_view' => isViewingAsRegular($user),
        ] : null,
        'redirect' => $user ? roleHome($user['role']) : null,
        'csrf_token' => csrfToken(),
        'flash' => [
            'error' => $flashError,
            'success' => $flashSuccess,
        ],
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['ok' => false, 'message' => 'Method not allowed.'], 405);
}

if (!verifyCsrfToken()) {
    jsonResponse([
        'ok' => false,
        'message' => 'Your form expired. Please refresh and try again.',
        'csrf_token' => csrfToken(),
    ], 403);
}

if ($action === 'login') {
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $requestedNext = trim((string) ($_POST['next'] ?? ''));
    $inviteToken = trim((string) ($_POST['invite'] ?? ''));

    if (preg_match('/^\/customer\/book\.php\?listing_id=([1-9]\d*)(?:&event_id=([1-9]\d*))?$/D', $requestedNext, $matches)) {
        $nextPath = '/customer/book.php?listing_id=' . (int) $matches[1] . (isset($matches[2]) ? '&event_id=' . (int) $matches[2] : '');
    } elseif (preg_match('/^\/customer\/event-detail\.php\?id=([1-9]\d*)(?:&invite=([a-f0-9]{32,64}))?$/iD', $requestedNext, $matches)) {
        $nextPath = '/customer/event-detail.php?id=' . (int) $matches[1] . (isset($matches[2]) ? '&invite=' . rawurlencode($matches[2]) : '');
    } else {
        $nextPath = '';
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        jsonResponse(['ok' => false, 'message' => 'Please enter a valid email address and password.'], 422);
    }

    try {
        $pdo = getDbConnection();
        $stmt = $pdo->prepare(
            'SELECT a.account_id, a.user_id, a.email, a.password_hash, a.role,
                    a.account_status, u.first_name, u.last_name
             FROM ACCOUNT a
             INNER JOIN `USER` u ON u.user_id = a.user_id
             WHERE a.email = :email
             LIMIT 1'
        );
        $stmt->execute([':email' => $email]);
        $account = $stmt->fetch();

        if (!$account || !password_verify($password, $account['password_hash'])) {
            jsonResponse(['ok' => false, 'message' => 'Invalid email or password.'], 401);
        }

        if ($account['account_status'] !== 'active') {
            jsonResponse(['ok' => false, 'message' => 'This account is suspended. Please contact ' . APP_NAME . ' support.'], 403);
        }

        $pdo->prepare('UPDATE ACCOUNT SET last_login = NOW() WHERE account_id = :account_id')
            ->execute([':account_id' => $account['account_id']]);

        if ($account['role'] === 'customer') {
            $pdo->prepare(
                'UPDATE event_invites
                 SET invited_user_id = :user_id
                 WHERE invited_user_id IS NULL AND LOWER(invited_email) = :email'
            )->execute([
                ':user_id' => (int) $account['user_id'],
                ':email' => strtolower(trim($account['email'])),
            ]);
        }

        session_regenerate_id(true);
        unset($_SESSION['csrf_token']);
        $_SESSION['user'] = [
            'account_id' => (int) $account['account_id'],
            'user_id' => (int) $account['user_id'],
            'email' => $account['email'],
            'first_name' => $account['first_name'],
            'last_name' => $account['last_name'],
            'role' => $account['role'],
            'actual_role' => $account['role'],
            'is_first_time' => false,
        ];

        $target = $account['role'] === 'customer' && $nextPath !== ''
            ? $nextPath
            : roleHome($account['role']);

        if ($account['role'] === 'customer' && $inviteToken !== '') {
            $inv = findInviteByToken($pdo, $inviteToken);
            if ($inv && $inv['status'] !== 'revoked') {
                $target = '/customer/event-detail.php?id=' . (int) $inv['event_id'] . '&invite=' . rawurlencode($inviteToken);
            }
        }

        jsonResponse(['ok' => true, 'redirect' => $target]);
    } catch (PDOException $e) {
        error_log('API login error: ' . $e->getMessage());
        jsonResponse(['ok' => false, 'message' => 'We could not sign you in right now. Please try again later.'], 500);
    }
}

if ($action === 'register') {
    $firstName = trim((string) ($_POST['first_name'] ?? ''));
    $lastName = trim((string) ($_POST['last_name'] ?? ''));
    $phoneNumber = trim((string) ($_POST['phone_number'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $role = (string) ($_POST['role'] ?? 'customer');
    $inviteToken = trim((string) ($_POST['invite'] ?? ''));
    $requestedNext = trim((string) ($_POST['next'] ?? ''));
    $businessName = trim((string) ($_POST['business_name'] ?? ''));
    $businessAddress = trim((string) ($_POST['business_address'] ?? ''));
    $businessDescription = trim((string) ($_POST['business_description'] ?? ''));

    $passwordIsValid = strlen($password) >= 8;

    if (
        $firstName === '' || $lastName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)
        || strlen($firstName) > 100 || strlen($lastName) > 100 || strlen($email) > 255
        || strlen($phoneNumber) > 20 || !$passwordIsValid
    ) {
        jsonResponse([
            'ok' => false,
            'message' => 'Check your name, email, and phone number. Passwords must be at least 8 characters.',
        ], 422);
    }

    if (!in_array($role, ['customer', 'provider'], true)) {
        jsonResponse(['ok' => false, 'message' => 'Please choose a valid account type.'], 422);
    }

    if ($role === 'provider' && ($businessName === '' || strlen($businessName) > 150 || strlen($businessAddress) > 255)) {
        jsonResponse(['ok' => false, 'message' => 'Provider accounts need a business name. Please keep it within 150 characters.'], 422);
    }

    $pdo = null;
    try {
        $pdo = getDbConnection();
        $pdo->beginTransaction();

        $pdo->prepare(
            'INSERT INTO `USER` (first_name, last_name, phone_number)
             VALUES (:first_name, :last_name, :phone_number)'
        )->execute([
            ':first_name' => $firstName,
            ':last_name' => $lastName,
            ':phone_number' => $phoneNumber !== '' ? $phoneNumber : null,
        ]);
        $userId = (int) $pdo->lastInsertId();

        $pdo->prepare(
            'INSERT INTO ACCOUNT (user_id, email, password_hash, role, last_login)
             VALUES (:user_id, :email, :password_hash, :role, NOW())'
        )->execute([
            ':user_id' => $userId,
            ':email' => $email,
            ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ':role' => $role,
        ]);
        $accountId = (int) $pdo->lastInsertId();

        if ($role === 'customer') {
            $pdo->prepare(
                'UPDATE event_invites
                 SET invited_user_id = :user_id
                 WHERE invited_user_id IS NULL AND LOWER(invited_email) = :email'
            )->execute([
                ':user_id' => $userId,
                ':email' => strtolower(trim($email)),
            ]);
        }

        if ($role === 'provider') {
            $pdo->prepare(
                'INSERT INTO PROVIDER
                    (user_id, business_name, business_email, business_phone,
                     business_address, business_description, registration_status)
                 VALUES
                    (:user_id, :business_name, :business_email, :business_phone,
                     :business_address, :business_description, \'pending\')'
            )->execute([
                ':user_id' => $userId,
                ':business_name' => $businessName,
                ':business_email' => $email,
                ':business_phone' => $phoneNumber !== '' ? $phoneNumber : null,
                ':business_address' => $businessAddress !== '' ? $businessAddress : null,
                ':business_description' => $businessDescription !== '' ? $businessDescription : null,
            ]);
        }

        $pdo->commit();

        try {
            if (!session_regenerate_id(true)) {
                throw new RuntimeException('Could not regenerate session ID.');
            }
            unset($_SESSION['csrf_token']);
            $_SESSION['user'] = [
                'account_id' => $accountId,
                'user_id' => $userId,
                'email' => $email,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'role' => $role,
                'actual_role' => $role,
                'is_first_time' => true,
            ];

            if ($role === 'provider') {
                setFlash('success', 'Your provider account is ready and pending admin approval.');
                $target = roleHome('provider');
            } else {
                setFlash('success', 'Welcome to Salo! Your account is ready.');
                $target = roleHome('customer');
                if (preg_match('/^\/customer\/book\.php\?listing_id=([1-9]\d*)(?:&event_id=([1-9]\d*))?$/D', $requestedNext, $matches)) {
                    $target = '/customer/book.php?listing_id=' . (int) $matches[1] . (isset($matches[2]) ? '&event_id=' . (int) $matches[2] : '');
                } elseif (preg_match('/^\/customer\/event-detail\.php\?id=([1-9]\d*)(?:&invite=([a-f0-9]{32,64}))?$/iD', $requestedNext, $matches)) {
                    $target = '/customer/event-detail.php?id=' . (int) $matches[1] . (isset($matches[2]) ? '&invite=' . rawurlencode($matches[2]) : '');
                }
                if ($inviteToken !== '') {
                    $inv = findInviteByToken($pdo, $inviteToken);
                    if ($inv && $inv['status'] !== 'revoked') {
                        $target = '/customer/event-detail.php?id=' . (int) $inv['event_id'] . '&invite=' . rawurlencode($inviteToken);
                    }
                }
            }

            jsonResponse([
                'ok' => true,
                'redirect' => $target,
            ]);
        } catch (Throwable $signInError) {
            error_log('Auto sign-in after registration failed: ' . $signInError->getMessage());
            jsonResponse([
                'ok' => false,
                'message' => 'Your account was created, but automatic sign-in failed. Please log in with your email and password.',
                'redirect' => '/auth/login.html',
            ], 200);
        }
    } catch (PDOException $e) {
        if ($pdo instanceof PDO && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('API registration error: ' . $e->getMessage());
        $msg = str_contains(strtolower($e->getMessage()), 'duplicate')
            ? 'An account with this email already exists.'
            : 'We could not create your account right now. Please try again later.';
        jsonResponse(['ok' => false, 'message' => $msg], 400);
    }
}

if ($action === 'switch_view') {
    if (empty($_SESSION['user']['user_id'])) {
        jsonResponse(['ok' => false, 'message' => 'Please sign in to continue.'], 401);
    }

    $targetView = trim((string) ($_POST['target_view'] ?? ''));
    if (!in_array($targetView, ['customer', 'default'], true)) {
        jsonResponse(['ok' => false, 'message' => 'Invalid view selection.'], 422);
    }

    try {
        $redirect = switchUserView($targetView);
        jsonResponse([
            'ok' => true,
            'redirect' => $redirect,
            'role' => $_SESSION['user']['role'],
            'actual_role' => getActualRole(),
            'is_regular_view' => isViewingAsRegular(),
        ]);
    } catch (RuntimeException $e) {
        jsonResponse(['ok' => false, 'message' => $e->getMessage()], 403);
    }
}

jsonResponse(['ok' => false, 'message' => 'Unknown action.'], 400);
