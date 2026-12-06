<?php
/** fichier_document.php — Téléchargement sécurisé d'un document partagé : ?id=<id>. Règles : classe concernée, interrupteur de téléchargement, scolarité payée. */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/partage.php';
$u = require_login(true);
$pdo = db();
docs_table();
$staff = in_array($u['role'], ['admin', 'secretaire'], true);
if (!$staff && !dl_autorise('documents_actif')) { http_response_code(403); exit('Rubrique désactivée.'); }
$st = $pdo->prepare('SELECT * FROM documents_partages WHERE id = ?');
$st->execute([(int)($_GET['id'] ?? 0)]);
$d = $st->fetch();
if (!$d) { http_response_code(404); exit('Document introuvable.'); }
if (!in_array($u['role'], ['etudiant', 'enseignant', 'admin', 'secretaire'], true) || !docs_visible_pour($pdo, $u, $d)) {
    journaliser('acces_refuse', 'document ' . $d['id'], (int)$u['id']); http_response_code(403); exit('Accès refusé.');
}
if ($u['role'] === 'etudiant') {
    if (!dl_autorise('doc_telechargement')) { http_response_code(403); exit('Le téléchargement des documents est désactivé.'); }
    exiger_acces_scolarite_pdf($u, 'cours');
}
$octets = fichier_lire((string)$d['chemin']);
if ($octets === null) { http_response_code(404); exit('Fichier introuvable.'); }
$pdo->prepare('UPDATE documents_partages SET telechargements = telechargements + 1 WHERE id = ?')->execute([$d['id']]);
$nom = preg_replace('/[^A-Za-z0-9._-]/', '_', pathinfo($d['titre'], PATHINFO_FILENAME)) . '.' . $d['ext'];
header('Content-Type: ' . fichier_mime_ext($d['chemin']));
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: attachment; filename="' . $nom . '"');
header('Content-Length: ' . strlen($octets));
header('Cache-Control: private, no-store');
echo $octets;
