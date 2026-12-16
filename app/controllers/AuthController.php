<?php

function handleLoginRequest(): array
{
    $requestedNext = trim((string) ($_GET['next'] ?? $_POST['next'] ?? ''));
    $inviteToken = trim((string) ($_GET['invite'] ?? $_POST['invite'] ?? ''));

    if (preg_match('/^\/customer\/book\.php\?listing_id=([1-9]\d*)(?:&event_id=([1-9]\d*))?$/D', $requestedNext, $matches)) {
        $nextPath = '/customer/book.php?listing_id=' . (int) $matches[1] . (isset($matches[2]) ? '&event_id=' . (int) $matches[2] : '');
    } elseif (preg_match('/^\/customer\/event-detail\.php\?id=([1-9]\d*)$/D', $requestedNext, $matches)) {
        $nextPath = '/customer/event-detail.php?id=' . (int) $matches[1];
    } else {
        $nextPath = '';
    }

    if (!empty($_SESSION['user'])) {
        redirect($_SESSION['user']['role'] === 'customer' && $nextPath !== '' ? $nextPath : roleHome($_SESSION['user']['role']));
    }

    $errorMessage = getFlash('error');
    $successMessage = getFlash('success');

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if (!verifyCsrfToken()) {
            $errorMessage = 'Your form expired. Please try again.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
            $errorMessage = 'Please enter a valid email address and password.';
        } else {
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
                    $errorMessage = 'Invalid email or password.';
                } elseif ($account['account_status'] !== 'active') {
                    $errorMessage = 'This account is suspended. Please contact ' . APP_NAME . ' support.';
                } else {
                    $pdo->prepare('UPDATE ACCOUNT SET last_login = NOW() WHERE account_id = :account_id')
                        ->execute([':account_id' => $account['account_id']]);

                    session_regenerate_id(true);
                    unset($_SESSION['csrf_token']);
                    $_SESSION['user'] = [
                        'account_id' => (int) $account['account_id'],
                        'user_id' => (int) $account['user_id'],
                        'email' => $account['email'],
                        'first_name' => $account['first_name'],
                        'last_name' => $account['last_name'],
                        'role' => $account['role'],
                    ];

                    if ($account['role'] === 'customer' && $inviteToken !== '') {
                        $inv = findInviteByToken($pdo, $inviteToken);
                        if ($inv && $inv['status'] !== 'revoked') {
                            redirect('/customer/event-detail.php?id=' . (int) $inv['event_id'] . '&invite=' . rawurlencode($inviteToken));
                        }
                    }

                    redirect($account['role'] === 'customer' && $nextPath !== '' ? $nextPath : roleHome($account['role']));
                }
            } catch (PDOException $e) {
                error_log('Login database error: ' . $e->getMessage());
                $errorMessage = 'We could not sign you in right now. Please try again later.';
            }
        }
    }

    return [
        'nextPath' => $nextPath,
        'inviteToken' => $inviteToken,
        'errorMessage' => $errorMessage,
        'successMessage' => $successMessage,
    ];
}

function handleRegisterRequest(): array
{
    if (!empty($_SESSION['user'])) {
        redirect(roleHome($_SESSION['user']['role']));
    }

    $inviteToken = trim((string) ($_GET['invite'] ?? $_POST['invite'] ?? ''));
    $selectedRole = (string) ($_POST['role'] ?? $_GET['role'] ?? 'customer');
    if (!in_array($selectedRole, ['customer', 'provider'], true)) {
        $selectedRole = 'customer';
    }
    $errorMessage = getFlash('error');
    $successMessage = getFlash('success');

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $firstName = trim((string) ($_POST['first_name'] ?? ''));
        $lastName = trim((string) ($_POST['last_name'] ?? ''));
        $phoneNumber = trim((string) ($_POST['phone_number'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $role = (string) ($_POST['role'] ?? 'customer');
        $businessName = trim((string) ($_POST['business_name'] ?? ''));
        $businessAddress = trim((string) ($_POST['business_address'] ?? ''));
        $businessDescription = trim((string) ($_POST['business_description'] ?? ''));
        $passwordIsValid = strlen($password) >= 8
            && preg_match('/[A-Z]/', $password)
            && preg_match('/[a-z]/', $password)
            && preg_match('/[0-9]/', $password);

        if (!verifyCsrfToken()) {
            $errorMessage = 'Your form expired. Please try again.';
        } elseif (
            $firstName === '' || $lastName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen($firstName) > 100 || strlen($lastName) > 100 || strlen($email) > 255
            || strlen($phoneNumber) > 20 || !$passwordIsValid
        ) {
            $errorMessage = 'Check your name, email, and phone number. Passwords need at least 8 characters, an uppercase letter, a lowercase letter, and a number.';
        } elseif (!in_array($role, ['customer', 'provider'], true)) {
            $errorMessage = 'Please choose a valid account type.';
        } elseif (
            $role === 'provider'
            && ($businessName === '' || strlen($businessName) > 150 || strlen($businessAddress) > 255)
        ) {
            $errorMessage = 'Provider accounts need a business name. Please keep it within 150 characters.';
        } else {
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
                    'INSERT INTO ACCOUNT (user_id, email, password_hash, role)
                     VALUES (:user_id, :email, :password_hash, :role)'
                )->execute([
                    ':user_id' => $userId,
                    ':email' => $email,
                    ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    ':role' => $role,
                ]);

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
                setFlash(
                    'success',
                    $role === 'provider'
                        ? 'Your account is ready. Provider features will unlock after admin approval.'
                        : 'Your account has been created. Please sign in.'
                );
                redirect('/auth/login.html' . ($inviteToken !== '' ? '?invite=' . rawurlencode($inviteToken) : ''));
            } catch (PDOException $e) {
                if ($pdo instanceof PDO && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Registration database error: ' . $e->getMessage());
                $errorMessage = str_contains(strtolower($e->getMessage()), 'duplicate')
                    ? 'An account with this email already exists.'
                    : 'We could not create your account right now. Please try again later.';
            }
        }
    }

    return [
        'inviteToken' => $inviteToken,
        'selectedRole' => $selectedRole,
        'errorMessage' => $errorMessage,
        'successMessage' => $successMessage,
    ];
}
