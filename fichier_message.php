<?php
/** fichier_message.php — Photo d'un message privé : visible seulement par les membres de la discussion. Usage : ?id=<id message> */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/uploads.php';
$u = require_role('etudiant', 'admin');
$id = (int)get_str('id');
$st = db()->prepare('SELECT m.image, m.supprime, m.conversation_id, s.id AS signale FROM messages_prives m LEFT JOIN messages_signales s ON s.message_id = m.id WHERE m.id = ? LIMIT 1');
$st->execute([$id]);
$m = $st->fetch();
if (!$m || !$m['image'] || !preg_match('/^[a-f0-9]{32}\.(jpg|png|webp|gif)$/', $m['image'])) { http_response_code(404); exit('Aucune photo.'); }
$ok = false;
if ($u['role'] === 'admin') { $ok = (bool)$m['signale']; }                    // l'administration ne voit que les photos signalées
else {
    $q = db()->prepare('SELECT 1 FROM conversation_membres WHERE conversation_id = ? AND user_id = ?');
    $q->execute([$m['conversation_id'], $u['id']]);
    $ok = (bool)$q->fetchColumn() && empty($m['supprime']);      // message supprimé : plus visible des membres
}
if (!$ok) { journaliser('acces_refuse', 'photo message #' . $id, (int)$u['id']); http_response_code(403); exit('Accès refusé.'); }
$octets = fichier_lire('storage/messages/' . $m['image']);
if ($octets === null) { http_response_code(404); exit('Fichier introuvable.'); }
header('Content-Type: ' . fichier_mime_ext($m['image']));
header('X-Content-Type-Options: nosniff');
header('Content-Length: ' . strlen($octets));
header('Cache-Control: private, max-age=86400');
header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'");
echo $octets;
