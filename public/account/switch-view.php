<?php

require_once dirname(__DIR__, 2) . '/includes/functions.php';

$user = requireAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect(roleHome((string) ($user['role'] ?? 'customer')));
}

if (!verifyCsrfToken()) {
    setFlash('error', 'Your session expired. Please try switching views again.');
    redirect(roleHome((string) ($user['role'] ?? 'customer')));
}

if (!canSwitchToRegularView($user)) {
    setFlash('error', 'Only providers and administrators can switch views.');
    redirect(roleHome((string) ($user['role'] ?? 'customer')));
}

$targetView = trim((string) ($_POST['target_view'] ?? ''));
if (!in_array($targetView, ['customer', 'default'], true)) {
    $targetView = isViewingAsRegular($user) ? 'default' : 'customer';
}

$redirectPath = switchUserView($targetView);
$actualRole = getActualRole();

if ($targetView === 'customer') {
    setFlash('success', 'Switched to Regular view. You can return to your ' . ($actualRole === 'admin' ? 'Admin' : 'Provider') . ' view anytime from the top bar.');
} else {
    setFlash('success', 'Switched back to ' . ($actualRole === 'admin' ? 'Admin' : 'Provider') . ' view.');
}

redirect($redirectPath);
