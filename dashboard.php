<?php
// Redirige chaque utilisateur vers l'accueil de son espace (ou la page d'attente de validation).
require_once __DIR__ . '/includes/auth.php';
$u = require_login(true);
redirect(destination_apres_connexion($u));
