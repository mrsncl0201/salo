<?php

require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/app/controllers/ProfileController.php';

$user = requireAuth();
extract(handleProfileRequest($user), EXTR_SKIP);

$pageTitle = APP_NAME . ' | My Profile';
$bodyClass = 'dashboard-body';

require dirname(__DIR__, 2) . '/includes/layout/header.php';
require dirname(__DIR__, 2) . '/app/views/account/profile.php';
require dirname(__DIR__, 2) . '/includes/layout/footer.php';
