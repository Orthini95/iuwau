<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/vues.php';
$u = require_role('etudiant');
$pdo = db();
exiger_acces_scolarite($u, 'emploi');

$st = $pdo->prepare('SELECT filiere_id, niveau FROM etudiants WHERE id = ?');
$st->execute([etudiant_id_connecte()]);
$etu = $st->fetch();

$titre_page = 'Mon emploi du temps';
require __DIR__ . '/../includes/header.php';
afficher_emploi(seances_etudiant($pdo, (int)$etu['filiere_id'], $etu['niveau']), true);
?>
<?php if (dl_autorise('dl_emploi_pdf')): ?><p class="mt"><a class="btn btn-light" href="<?= e(url('pdf/emploi.php')) ?>"><?= icon('download') ?> Télécharger en PDF</a></p><?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php';
