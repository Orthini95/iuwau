<?php
/** Fiche de présence PDF : ?cours=<id>&date=AAAA-MM-JJ (admin : tout ; professeur : ses cours). */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/documents.php';
require_once __DIR__ . '/../includes/grilles.php';
$u = require_role('enseignant', 'admin');
$pdo = db();

$autorises = cours_autorises($pdo, $u, 'presences');
$cours = trouver_cours($autorises, (int)($_GET['cours'] ?? 0));
$date = get_str('date', date('Y-m-d'));
if (!$cours || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    http_response_code(404);
    exit('Cours ou date introuvable.');
}
$st = $pdo->prepare(
    'SELECT c.code, c.intitule, c.niveau, c.semestre, f.code AS filiere_code, us.nom AS ens_nom, us.prenom AS ens_prenom
     FROM cours c JOIN filieres f ON f.id = c.filiere_id
     LEFT JOIN enseignants t ON t.id = c.enseignant_id LEFT JOIN users us ON us.id = t.user_id WHERE c.id = ?'
);
$st->execute([$cours['id']]);
pdf_envoyer(pdf_fiche_presence($st->fetch(), $date, lignes_presence($pdo, $cours, $date)), 'Fiche_presence_' . $cours['code'] . '_' . $date . '.pdf');
