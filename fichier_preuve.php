<?php
/**
 * fichier_preuve.php — Lecture sécurisée d'une preuve de paiement (storage/preuves, jamais public).
 * Accès : administration, secrétariat, ou l'étudiant propriétaire de la déclaration.   Usage : fichier_preuve.php?id=<id déclaration>
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/uploads.php';
$u = require_role('admin', 'secretaire', 'etudiant');
$id = (int)get_str('id');
$st = db()->prepare('SELECT d.preuve, e.user_id FROM declarations_paiement d JOIN etudiants e ON e.id = d.etudiant_id WHERE d.id = ?');
$st->execute([$id]);
$d = $st->fetch();
if (!$d || !$d['preuve'] || !preg_match('/^[a-f0-9]{32}\.(jpg|png|webp|gif|pdf)$/', $d['preuve'])) { http_response_code(404); exit('Aucune preuve.'); }
if ($u['role'] === 'etudiant' && (int)$d['user_id'] !== (int)$u['id']) {
    journaliser('acces_refuse', 'preuve de paiement #' . $id, (int)$u['id']);
    http_response_code(403); exit('Accès refusé.');
}
$octets = fichier_lire('storage/preuves/' . $d['preuve']);
if ($octets === null) { http_response_code(404); exit('Fichier introuvable.'); }
if ($u['role'] !== 'etudiant') journaliser('preuve_consultee', '#' . $id);
$ext = strtolower(pathinfo($d['preuve'], PATHINFO_EXTENSION));
header('Content-Type: ' . fichier_mime_ext($d['preuve']));
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: inline; filename="preuve-' . $id . '.' . $ext . '"');
header('Content-Length: ' . strlen($octets));
header('Cache-Control: private, no-store');
header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'");
echo $octets;
