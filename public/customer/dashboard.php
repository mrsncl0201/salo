<?php

require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/app/controllers/DashboardController.php';

$user = requireRole(['customer']);
$pageTitle = APP_NAME . ' | Planning Hub';
$bodyClass = 'dashboard-body';

extract(buildCustomerDashboardData($user), EXTR_SKIP);

require dirname(__DIR__, 2) . '/includes/layout/header.php';
require dirname(__DIR__, 2) . '/app/views/customer/dashboard.php';
require dirname(__DIR__, 2) . '/includes/layout/footer.php';
