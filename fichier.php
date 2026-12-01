<?php
/**
 * fichier.php — Lecture sécurisée d'une pièce justificative (dossier storage/, jamais public).
 * Accès : l'administration, ou le propriétaire de la pièce.   Usage : fichier.php?id=<id du compte>
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/uploads.php';
$u = require_login(true);
$id = (int)get_str('id');
if ($u['role'] !== 'admin' && $u['id'] !== $id) {
    journaliser('acces_refuse', 'pièce du compte ' . $id, (int)$u['id']);
    http_response_code(403); exit('Accès refusé.');
}
$pdo = db();
$st = $pdo->prepare('SELECT COALESCE(e.piece, t.piece) FROM users u LEFT JOIN etudiants e ON e.user_id = u.id LEFT JOIN enseignants t ON t.user_id = u.id WHERE u.id = ?');
$st->execute([$id]);
$chemin = (string)$st->fetchColumn();
if (!preg_match('#^storage/pieces/[a-f0-9]{32}\.(jpg|png|webp|gif|pdf)$#', $chemin) || ($octets = fichier_lire($chemin)) === null) {
    http_response_code(404); exit('Aucune pièce.');
}
if ($u['role'] === 'admin') journaliser('piece_consultee', 'compte ' . $id);
$ext = strtolower(pathinfo($chemin, PATHINFO_EXTENSION));
header('Content-Type: ' . fichier_mime_ext($chemin));
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: inline; filename="piece-' . $id . '.' . $ext . '"');
header('Content-Length: ' . strlen($octets));
header('Cache-Control: private, no-store');
header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'");
echo $octets;
