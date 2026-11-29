<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
send_applicant_security_headers();

unset($_SESSION['adfc_applicant'], $_SESSION['adfc_applicant_flash']);
session_regenerate_id(true);
rotate_applicant_csrf();
set_applicant_flash('success', 'You have been signed out safely.');
header('Location: login.php');
exit;
