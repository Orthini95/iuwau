<?php
require_once __DIR__ . '/includes/helpers.php';
$code = (int)($_GET['c'] ?? 404);
$msgs = [403 => ['Accès refusé', 'Tu n\'as pas le droit d\'ouvrir cette page.'], 404 => ['Page introuvable', 'Cette page n\'existe pas ou a été déplacée.'], 500 => ['Erreur du serveur', 'Un problème est survenu de notre côté. Réessaie dans quelques instants.']];
if (!isset($msgs[$code])) $code = 404;
http_response_code($code);
?><!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title><?= e($msgs[$code][0]) ?></title>
<style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f3f6fc;font-family:system-ui,sans-serif;color:#0f172a;text-align:center;padding:20px}
.b{max-width:420px}.n{font-size:5rem;font-weight:800;color:#1d3f9c;margin:0}a{display:inline-block;margin-top:14px;padding:11px 22px;border-radius:12px;background:#1d3f9c;color:#fff;text-decoration:none;font-weight:600}</style></head>
<body><div class="b"><p class="n"><?= $code ?></p><h1><?= e($msgs[$code][0]) ?></h1><p><?= e($msgs[$code][1]) ?></p><a href="<?= e(url('index.php')) ?>">Retour à l'accueil</a></div></body></html>
