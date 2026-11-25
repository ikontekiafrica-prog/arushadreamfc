<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';

unset($_SESSION['adfc_applicant'], $_SESSION['adfc_applicant_flash']);
header('Location: ../../join.html');
exit;
