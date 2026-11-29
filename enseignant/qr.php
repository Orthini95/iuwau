<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/pointage.php';
$u = require_role('enseignant');
page_qr_enseignant($u, 'enseignant/qr.php', false);
