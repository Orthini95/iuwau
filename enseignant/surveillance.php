<?php
/** enseignant/surveillance.php — Surveillance : réservée au responsable de filière. */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/surveillance.php';
$u = require_role('enseignant', 'etudiant');
require_responsable();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { $titre_page = 'Surveillance'; require __DIR__ . '/../includes/header.php'; }
page_surveillance($u, 'enseignant/surveillance.php');
require __DIR__ . '/../includes/footer.php';
