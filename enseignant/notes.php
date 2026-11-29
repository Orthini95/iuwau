<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/grilles.php';
$u = require_role('enseignant');
$pdo = db();

$autorises = cours_autorises($pdo, $u);   // uniquement les cours de CE professeur
$cours_id = (int)($_GET['cours'] ?? $_POST['cours_id'] ?? 0);
$cours = trouver_cours($autorises, $cours_id);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $cours) {
    try {
        enregistrer_notes($pdo, $cours);
        flash('ok', 'Notes enregistrées.');
    } catch (RuntimeException $ex) {
        flash('err', $ex->getMessage());
    } catch (PDOException $ex) {
        flash('err', message_erreur_bdd($ex));
    }
    redirect('enseignant/notes.php?cours=' . $cours_id);
}

$titre_page = 'Saisie des notes';
require __DIR__ . '/../includes/header.php';
select_cours($autorises, $cours_id);
if ($cours) afficher_grille_notes($pdo, $cours);
require __DIR__ . '/../includes/footer.php';
