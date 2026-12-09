<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/includes/auth.php';

require_once __DIR__ . '/includes/functions.php';

logout_user();
redirect(APP_URL . "/login.php");
