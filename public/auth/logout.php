<?php

require_once dirname(__DIR__, 2) . '/includes/functions.php';

logoutCurrentUser();
setFlash('success', 'You have been signed out.');
redirect('/auth/login.html');
