<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/emploi_pages.php';
$u = require_role('secretaire');
page_emplois_pdf($u);
