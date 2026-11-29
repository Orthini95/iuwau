<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/grilles.php';
$u = require_role('enseignant');
$pdo = db();

$autorises = cours_autorises($pdo, $u, 'presences');
$cours_id = (int)($_GET['cours'] ?? $_POST['cours_id'] ?? 0);
$cours = trouver_cours($autorises, $cours_id);
$date = get_str('date', post('date', date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = date('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $cours) {
    try {
        enregistrer_presences($pdo, $cours, $date, (int)$u['id']);
        flash('ok', 'Fiche de présence enregistrée.');
    } catch (RuntimeException $ex) {
        flash('err', $ex->getMessage());
    } catch (PDOException $ex) {
        flash('err', message_erreur_bdd($ex));
    }
    redirect('enseignant/presences.php?cours=' . $cours_id . '&date=' . $date);
}

$titre_page = 'Fiches de présence';
require __DIR__ . '/../includes/header.php';
select_cours($autorises, $cours_id, true, $date);
if ($cours) {
    afficher_grille_presences($pdo, $cours, $date);
    afficher_historique_fiches($pdo, $cours);
}
require __DIR__ . '/../includes/footer.php';
