<?php
/** fichier_fil.php — Photo d'une publication (réservée aux membres connectés). Usage : ?id=<id publication> */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/uploads.php';
require_once __DIR__ . '/includes/fil.php';
$u = require_role('etudiant', 'enseignant', 'admin');
fil_colonnes();
$st = db()->prepare('SELECT image, supprime, auteur_id' . (fil_colonnes() ? ', cache_profs, cache_admin' : ', 0 AS cache_profs, 0 AS cache_admin') . ' FROM fil_posts WHERE id = ?');
$st->execute([(int)get_str('id')]);
$m = $st->fetch();
if (!$m || !$m['image'] || ($m['supprime'] && $u['role'] !== 'admin') || !preg_match('/^[a-f0-9]{32}\.(jpg|png|webp|gif)$/', $m['image'])) { http_response_code(404); exit('Aucune photo.'); }
if (((int)$m['cache_profs'] && $u['role'] === 'enseignant' && (int)$m['auteur_id'] !== (int)$u['id']) || ((int)$m['cache_admin'] && $u['role'] === 'admin')) {
    $sg = db()->prepare("SELECT 1 FROM fil_signalements WHERE cible = 'post' AND cible_id = ? LIMIT 1"); $sg->execute([(int)get_str('id')]);
    if (!$sg->fetchColumn()) { http_response_code(404); exit('Aucune photo.'); }
}
$octets = fichier_lire('storage/fil/' . $m['image']);
if ($octets === null) { http_response_code(404); exit('Fichier introuvable.'); }
header('Content-Type: ' . fichier_mime_ext($m['image']));
header('X-Content-Type-Options: nosniff');
header('Content-Length: ' . strlen($octets));
header('Cache-Control: private, max-age=86400');
header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'");
echo $octets;
