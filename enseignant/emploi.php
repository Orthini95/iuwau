<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/vues.php';
$u = require_role('enseignant');

$titre_page = 'Mon emploi du temps';
require __DIR__ . '/../includes/header.php';
afficher_emploi(seances_enseignant(db(), enseignant_id_connecte()), false);
?>
<p class="mt"><a class="btn btn-light" href="<?= e(url('pdf/emploi.php')) ?>"><?= icon('download') ?> Télécharger en PDF</a></p>
<?php require __DIR__ . '/../includes/footer.php';
