<?php
/** admin/surveillance.php — Suivi disciplinaire de tous les étudiants. */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/surveillance.php';
$u = require_role('admin');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { $titre_page = 'Surveillance'; require __DIR__ . '/../includes/header.php'; }
page_surveillance($u, 'admin/surveillance.php');
require __DIR__ . '/../includes/footer.php';
