<?php
/** ping.php — « Je suis toujours là » : appelé par assets/app.js pendant que l'utilisateur travaille, pour éviter la déconnexion par inactivité. */
require_once __DIR__ . '/includes/auth.php';
header('Cache-Control: no-store');
if (empty($_SESSION['user'])) { http_response_code(401); exit; }
$_SESSION['activite'] = time();
http_response_code(204);
