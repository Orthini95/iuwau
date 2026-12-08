<?php
/**
 * Emploi du temps en PDF (à envoyer dans le groupe WhatsApp, imprimer, afficher).
 *  - étudiant   : l'emploi de sa classe
 *  - enseignant : son propre emploi
 *  - admin / secrétaire : ?filiere=<id>&niveau=L2  (classe)  ou  ?prof=<id enseignant>
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/documents.php';
require_once __DIR__ . '/../includes/vues.php';
$u = require_role('etudiant', 'enseignant', 'admin', 'secretaire');
$pdo = db();

if ($u['role'] === 'etudiant') {
    if (!dl_autorise('dl_emploi_pdf')) { http_response_code(403); exit('Le téléchargement PDF de l\'emploi du temps est désactivé. Consulte-le à l\'écran.'); }
    exiger_acces_scolarite_pdf($u, 'emploi');
}
$titre = 'EMPLOI DU TEMPS'; $sous = ''; $seances = []; $nom = 'Emploi_du_temps';

if ($u['role'] === 'enseignant' || ($u['role'] === 'admin' && (int)($_GET['prof'] ?? 0) > 0) || ($u['role'] === 'secretaire' && (int)($_GET['prof'] ?? 0) > 0)) {
    $tid = $u['role'] === 'enseignant' ? enseignant_id_connecte() : (int)$_GET['prof'];
    $st = $pdo->prepare('SELECT u.nom, u.prenom FROM enseignants t JOIN users u ON u.id = t.user_id WHERE t.id = ?');
    $st->execute([$tid]);
    $p = $st->fetch();
    if (!$p) { http_response_code(404); exit('Professeur introuvable.'); }
    $seances = seances_enseignant($pdo, $tid);
    $sous = 'Professeur ' . $p['prenom'] . ' ' . mb_strtoupper($p['nom']) . ' · année ' . param('annee_academique');
    $nom .= '_' . preg_replace('/\W+/', '', $p['nom']);
} else {
    if ($u['role'] === 'etudiant') {
        $st = $pdo->prepare('SELECT filiere_id, niveau FROM etudiants WHERE id = ?');
        $st->execute([etudiant_id_connecte()]);
        $e = $st->fetch();
        $fid = (int)$e['filiere_id']; $niveau = $e['niveau'];
    } else {
        $fid = (int)($_GET['filiere'] ?? 0); $niveau = (string)($_GET['niveau'] ?? '');
    }
    $st = $pdo->prepare('SELECT code, nom FROM filieres WHERE id = ?');
    $st->execute([$fid]);
    $f = $st->fetch();
    if (!$f || !in_array($niveau, NIVEAUX, true)) { http_response_code(404); exit('Classe introuvable.'); }
    $seances = seances_etudiant($pdo, $fid, $niveau);
    $sous = $f['nom'] . ' (' . $f['code'] . ') · ' . $niveau . ' · année ' . param('annee_academique');
    $nom .= '_' . $f['code'] . '_' . $niveau;
}
pdf_envoyer(pdf_emploi($titre, $sous, $seances), $nom . '.pdf');
