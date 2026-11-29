<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/finance_pages.php';
$u = require_role('secretaire');
page_paiements($u, 'secretaire/paiements.php');
