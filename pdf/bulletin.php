<?php
/**
 * Bulletin de notes en PDF.
 *  - étudiant : son propre bulletin (?semestre=S1)
 *  - admin    : ?id=<étudiant>&semestre=S1  ou  toute une classe : ?filiere=<id>&niveau=L2&semestre=S1
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/documents.php';
$u = require_role('etudiant', 'admin');
$pdo = db();
if ($u['role'] === 'etudiant') exiger_acces_scolarite_pdf($u, 'bulletin');

$semestre = get_str('semestre', 'S1');
if (!in_array($semestre, SEMESTRES, true)) $semestre = 'S1';

if ($u['role'] === 'etudiant' && param('bulletins_publies', '1') !== '1') {
    http_response_code(403);
    exit('Les bulletins ne sont pas encore disponibles. Rapproche-toi de l\'administration.');
}

$pdf = pdf_nouveau();
if ($u['role'] === 'admin' && isset($_GET['filiere'])) {
    $niveau = get_str('niveau');
    if (!in_array($niveau, NIVEAUX, true)) exit('Niveau invalide.');
    $st = $pdo->prepare('SELECT e.id FROM etudiants e JOIN users us ON us.id = e.user_id WHERE e.filiere_id = ? AND e.niveau = ? ORDER BY us.nom, us.prenom');
    $st->execute([(int)$_GET['filiere'], $niveau]);
    $ids = $st->fetchAll(PDO::FETCH_COLUMN);
    if (!$ids) exit('Aucun étudiant dans cette classe.');
    foreach ($ids as $id) pdf_bulletin_page($pdf, bulletin_data($pdo, (int)$id, $semestre));
    pdf_envoyer($pdf, 'Bulletins_' . $niveau . '_' . $semestre . '.pdf');
}

$id = $u['role'] === 'etudiant' ? etudiant_id_connecte() : (int)($_GET['id'] ?? 0);
$d = bulletin_data($pdo, $id, $semestre);
if (!$d) {
    http_response_code(404);
    exit('Étudiant introuvable.');
}
pdf_bulletin_page($pdf, $d);
pdf_envoyer($pdf, 'Bulletin_' . $semestre . '_' . nom_fichier($d['etu']['nom'] . '_' . $d['etu']['prenom']) . '.pdf');
