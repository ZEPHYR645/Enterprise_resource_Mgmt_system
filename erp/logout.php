<?php
require_once __DIR__ . '/lib/auth.php';
logout();
redirect(BASE_URL . '/login.php');
