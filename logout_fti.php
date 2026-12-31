<?php
require_once __DIR__ . '/config/db.php';

unset(
    $_SESSION['fti_logged_in'],
    $_SESSION['fti_nim'],
    $_SESSION['fti_nama'],
    $_SESSION['fti_fakultas'],
    $_SESSION['fti_distance'],
    $_SESSION['fti_foto_path'],
    $_SESSION['fti_status_aktif'],
    $_SESSION['fti_confidence'],
    $_SESSION['fti_method']
);
header('Location: index.php');
exit;