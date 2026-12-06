<?php
/** Télécharge l'attestation d'inscription (étudiant : la sienne ; admin : ?id=<id étudiant>). */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/documents.php';
$u = require_role('etudiant', 'admin');
if ($u['role'] === 'etudiant') {
    if (!dl_autorise('dl_attestation')) { http_response_code(403); exit('Le téléchargement de l\'attestation est désactivé. Rapproche-toi de l\'administration.'); }
    exiger_acces_scolarite_pdf($u, 'attestation');
}
$id = $u['role'] === 'etudiant' ? etudiant_id_connecte() : (int)($_GET['id'] ?? 0);

$st = db()->prepare(
    'SELECT e.*, u.nom, u.prenom, u.photo, u.statut, f.nom AS filiere_nom FROM etudiants e
     JOIN users u ON u.id = e.user_id JOIN filieres f ON f.id = e.filiere_id WHERE e.id = ?'
);
$st->execute([$id]);
$etu = $st->fetch();
if (!$etu || $etu['statut'] !== 'actif' || !$etu['matricule']) {
    http_response_code(404);
    exit('Attestation indisponible : inscription non validée ou étudiant introuvable.');
}
pdf_envoyer(pdf_attestation($etu), 'Attestation_' . nom_fichier($etu['nom'] . '_' . $etu['prenom']) . '.pdf');
