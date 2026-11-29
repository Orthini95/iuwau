<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/pointage.php';
$u = require_role('admin');
page_qr_enseignant($u, 'admin/qr.php', true);
