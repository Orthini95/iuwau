<?php
/** admin/rapports.php — Rapports envoyés par les délégués de classe. */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/delegation.php';
$u = require_role('admin');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { $titre_page = 'Rapports des délégués'; require __DIR__ . '/../includes/header.php'; }
page_rapports($u, 'admin/rapports.php');
require __DIR__ . '/../includes/footer.php';
