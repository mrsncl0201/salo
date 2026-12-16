<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/database.php';

function ask(string $label): string
{
    fwrite(STDOUT, $label);
    $value = fgets(STDIN);

    return trim($value === false ? '' : $value);
}

function askPassword(): string
{
    fwrite(STDOUT, 'Admin password (minimum 8 characters): ');
    $canHide = function_exists('shell_exec') && function_exists('stream_isatty') && stream_isatty(STDIN);
    $stty = $canHide ? shell_exec('stty -g 2>/dev/null') : false;

    if (is_string($stty) && trim($stty) !== '') {
        shell_exec('stty -echo');
        try {
            $password = fgets(STDIN);
        } finally {
            shell_exec('stty ' . escapeshellarg(trim($stty)));
            fwrite(STDOUT, PHP_EOL);
        }

        return trim($password === false ? '' : $password);
    }

    $password = fgets(STDIN);
    return trim($password === false ? '' : $password);
}

$firstName = ask('First name: ');
$lastName = ask('Last name: ');
$email = ask('Email: ');
$adminPassword = askPassword();

if (
    $firstName === '' || strlen($firstName) > 100 || $lastName === ''
    || strlen($lastName) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)
    || strlen($email) > 255 || strlen($adminPassword) < 8
) {
    fwrite(STDERR, "Invalid input. Names are required, email must be valid, and password must contain at least 8 characters.\n");
    exit(1);
}

$pdo = null;
try {
    $pdo = getDbConnection();
    $pdo->beginTransaction();

    $userStmt = $pdo->prepare(
        'INSERT INTO `USER` (first_name, last_name) VALUES (:first_name, :last_name)'
    );
    $userStmt->execute([':first_name' => $firstName, ':last_name' => $lastName]);
    $userId = (int) $pdo->lastInsertId();

    $accountStmt = $pdo->prepare(
        'INSERT INTO ACCOUNT (user_id, email, password_hash, role, account_status)
         VALUES (:user_id, :email, :password_hash, \'admin\', \'active\')'
    );
    $accountStmt->execute([
        ':user_id' => $userId,
        ':email' => $email,
        ':password_hash' => password_hash($adminPassword, PASSWORD_DEFAULT),
    ]);

    $adminStmt = $pdo->prepare('INSERT INTO ADMIN (user_id) VALUES (:user_id)');
    $adminStmt->execute([':user_id' => $userId]);

    $pdo->commit();
    fwrite(STDOUT, "Administrator account created successfully.\n");
} catch (PDOException $e) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Admin bootstrap failed: ' . $e->getMessage());
    fwrite(STDERR, "Admin account could not be created. Check that the email is unused and database access is available.\n");
    exit(1);
}
