<?php

function handleProfileRequest(array $user): array
{
    $pdo = getDbConnection();
    $errorMessage = getFlash('error');
    $successMessage = getFlash('success');
    $profile = null;

    try {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $firstName = trim((string) ($_POST['first_name'] ?? ''));
            $lastName = trim((string) ($_POST['last_name'] ?? ''));
            $phoneNumber = trim((string) ($_POST['phone_number'] ?? ''));
            $currentPassword = (string) ($_POST['current_password'] ?? '');
            $newPassword = (string) ($_POST['new_password'] ?? '');

            if (!verifyCsrfToken()) {
                $errorMessage = 'Your form expired. Please try again.';
            } elseif (
                $firstName === '' || $lastName === '' || strlen($firstName) > 100
                || strlen($lastName) > 100 || strlen($phoneNumber) > 20
                || ($newPassword !== '' && (strlen($newPassword) < 8 || $currentPassword === ''))
            ) {
                $errorMessage = 'Check your name, phone number, and password. New passwords must be at least 8 characters and require your current password.';
            } else {
                $pdo->beginTransaction();
                $pdo->prepare(
                    'UPDATE `USER`
                     SET first_name = :first_name, last_name = :last_name, phone_number = :phone_number
                     WHERE user_id = :user_id'
                )->execute([
                    ':first_name' => $firstName,
                    ':last_name' => $lastName,
                    ':phone_number' => $phoneNumber !== '' ? $phoneNumber : null,
                    ':user_id' => $user['user_id'],
                ]);

                if ($newPassword !== '') {
                    $passwordStmt = $pdo->prepare('SELECT password_hash FROM ACCOUNT WHERE user_id = :user_id FOR UPDATE');
                    $passwordStmt->execute([':user_id' => $user['user_id']]);
                    $passwordHash = $passwordStmt->fetchColumn();
                    if (!$passwordHash || !password_verify($currentPassword, $passwordHash)) {
                        $pdo->rollBack();
                        $errorMessage = 'Your current password is incorrect. No profile changes were saved.';
                    } else {
                        $pdo->prepare('UPDATE ACCOUNT SET password_hash = :password_hash WHERE user_id = :user_id')
                            ->execute([
                                ':password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
                                ':user_id' => $user['user_id'],
                            ]);
                        $pdo->commit();
                        $_SESSION['user']['first_name'] = $firstName;
                        $_SESSION['user']['last_name'] = $lastName;
                        setFlash('success', 'Your profile and password have been updated.');
                        redirect('/account/profile.php');
                    }
                } else {
                    $pdo->commit();
                    $_SESSION['user']['first_name'] = $firstName;
                    $_SESSION['user']['last_name'] = $lastName;
                    setFlash('success', 'Your profile has been updated.');
                    redirect('/account/profile.php');
                }
            }
        }

        $stmt = $pdo->prepare(
            'SELECT u.first_name, u.last_name, u.phone_number, a.email, a.role
             FROM `USER` u
             INNER JOIN ACCOUNT a ON a.user_id = u.user_id
             WHERE u.user_id = :user_id'
        );
        $stmt->execute([':user_id' => $user['user_id']]);
        $profile = $stmt->fetch();
        if (!$profile) {
            $errorMessage = 'Your account profile could not be found.';
        }
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Profile update database error: ' . $e->getMessage());
        $errorMessage = $errorMessage ?: 'Your profile is temporarily unavailable. Please try again.';
    }

    $profile = $profile ?: [
        'first_name' => $user['first_name'],
        'last_name' => $user['last_name'],
        'phone_number' => '',
        'email' => $user['email'],
        'role' => $user['role'],
    ];

    return [
        'profile' => $profile,
        'errorMessage' => $errorMessage,
        'successMessage' => $successMessage,
    ];
}
