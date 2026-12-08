<?php
/** enseignant/rapports.php — Rapports des délégués des filières dont je suis responsable. */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/delegation.php';
$u = require_role('enseignant', 'etudiant');
require_responsable();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { $titre_page = 'Rapports des délégués'; require __DIR__ . '/../includes/header.php'; }
page_rapports($u, 'enseignant/rapports.php');
require __DIR__ . '/../includes/footer.php';
