<?php
require_once __DIR__ . '/config/db.php';

unset($_SESSION['admin_logged_in'], $_SESSION['admin_id'], $_SESSION['admin_username'], $_SESSION['admin_email'], $_SESSION['admin_nama']);
header('Location: admin_login.php');
exit;