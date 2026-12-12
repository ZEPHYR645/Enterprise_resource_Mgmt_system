<?php
require_once __DIR__ . '/lib/auth.php';
redirect(BASE_URL . (current_user() ? '/dashboard.php' : '/login.php'));
