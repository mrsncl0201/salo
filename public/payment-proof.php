<?php

require_once dirname(__DIR__) . '/includes/functions.php';

$user = requireAuth();
if (!in_array($user['role'], ['customer', 'admin'], true)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Forbidden: you do not have permission to view payment proof.';
    exit;
}

$paymentId = filter_var($_GET['payment_id'] ?? null, FILTER_VALIDATE_INT);
if (!$paymentId || $paymentId <= 0) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Invalid payment ID.';
    exit;
}

try {
    $pdo = getDbConnection();
    $stmt = $pdo->prepare(
        'SELECT pay.payment_id, pay.proof_image_path, e.customer_user_id
         FROM PAYMENT pay
         INNER JOIN BOOKING b ON b.booking_id = pay.booking_id
         INNER JOIN `EVENT` e ON e.event_id = b.event_id
         WHERE pay.payment_id = :payment_id
           AND e.deleted_at IS NULL
         LIMIT 1'
    );
    $stmt->execute([':payment_id' => $paymentId]);
    $row = $stmt->fetch();
} catch (PDOException $e) {
    error_log('Payment proof lookup error: ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Could not load payment proof.';
    exit;
}

if (!$row) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Payment record not found.';
    exit;
}

if ($user['role'] === 'customer' && (int) $row['customer_user_id'] !== (int) $user['user_id']) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Forbidden: you do not have permission to view this payment proof.';
    exit;
}

$storedName = basename(trim((string) ($row['proof_image_path'] ?? '')));
if ($storedName === '' || !preg_match('/^proof_\d+_[a-f0-9]{32}\.(?:jpg|png|webp)$/', $storedName)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'No payment proof image is attached to this payment.';
    exit;
}

$baseDir = realpath(paymentProofStorageDir());
$filePath = $baseDir !== false ? realpath($baseDir . DIRECTORY_SEPARATOR . $storedName) : false;
if ($baseDir === false || $filePath === false || !str_starts_with($filePath, $baseDir . DIRECTORY_SEPARATOR) || !is_file($filePath)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Payment proof file not found.';
    exit;
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($filePath);
$allowed = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
];
if (!is_string($mime) || !isset($allowed[$mime])) {
    http_response_code(415);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Unsupported payment proof format.';
    exit;
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($filePath));
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: inline; filename="payment-proof-' . (int) $row['payment_id'] . '.' . $allowed[$mime] . '"');
header('Cache-Control: private, no-store');
readfile($filePath);
exit;
