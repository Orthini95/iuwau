<?php
/** Reçu de paiement PDF : ?id=<id paiement> (étudiant : ses reçus ; admin et secrétariat : tous). */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/documents.php';
$u = require_role('etudiant', 'admin', 'secretaire');
$pdo = db();
if ($u['role'] === 'etudiant' && !dl_autorise('dl_recu_pdf')) { http_response_code(403); exit('Le téléchargement des reçus est désactivé. Demande ton reçu au secrétariat.'); }

$st = $pdo->prepare(
    'SELECT p.*, e.matricule, e.niveau, us.nom, us.prenom, f.code AS filiere_code
     FROM paiements p JOIN etudiants e ON e.id = p.etudiant_id JOIN users us ON us.id = e.user_id JOIN filieres f ON f.id = e.filiere_id
     WHERE p.id = ?'
);
$st->execute([(int)($_GET['id'] ?? 0)]);
$p = $st->fetch();
if (!$p || ($u['role'] === 'etudiant' && (int)$p['etudiant_id'] !== etudiant_id_connecte())) {
    http_response_code(404);
    exit('Reçu introuvable.');
}
pdf_envoyer(pdf_recu($p, situation_scolarite($pdo, (int)$p['etudiant_id'])), 'Recu_' . $p['reference'] . '.pdf');
