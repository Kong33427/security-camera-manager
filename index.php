<?php
require_once __DIR__ . '/includes/auth.php';

if (isSetupRequired()) {
    header('Location: setup.php');
    exit;
}

requireLogin();
header('Location: dashboard.php');
exit;
