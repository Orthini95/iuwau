<?php
/** Affiche imprimable du QR code d'une salle (ou de toutes : ?tout=1). Imprimer avec Ctrl+P / menu « Imprimer » du navigateur. */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/pointage.php';
require_role('admin');
$pdo = db();
if (isset($_GET['tout'])) {
    $salles = salles_actives($pdo);
} else {
    $st = $pdo->prepare('SELECT * FROM salles WHERE id = ?');
    $st->execute([(int)($_GET['id'] ?? 0)]);
    $salles = array_filter([$st->fetch() ?: null]);
}
if (!$salles) { http_response_code(404); exit('Salle introuvable.'); }
?><!doctype html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Affiche QR — <?= e(param('nom_universite', 'IUWAU')) ?></title>
<link rel="stylesheet" href="<?= e(url('assets/vendor/fa/iuwau-icons.css')) ?>?v=<?= substr((string)@md5_file(__DIR__ . '/../assets/vendor/fa/iuwau-icons.css'), 0, 10) ?>"><link rel="stylesheet" href="<?= e(url('assets/style.css')) ?>">
</head><body class="affiche-page">
<p class="no-print aide" style="text-align:center;padding:10px">Imprime cette page (Ctrl+P ou menu « Imprimer » du navigateur), puis colle l'affiche sur la porte, à hauteur des yeux.</p>
<?php foreach ($salles as $s): ?>
<section class="affiche">
  <h1><?= e(param('nom_universite', 'IUWAU')) ?></h1>
  <h2 class="affiche-salle"><?= e($s['nom']) ?></h2>
  <?= qr_svg(lien_salle($s)) ?>
  <ol class="affiche-etapes">
    <li>Scanne ce QR code avec l'appareil photo de ton téléphone</li>
    <li>Connecte-toi à ton compte IUWAU</li>
    <li>Tape le code à 4 chiffres donné par ton professeur</li>
  </ol>
  <p class="affiche-note">Pas de réseau ? Ton professeur peut te marquer présent.</p>
</section>
<?php endforeach; ?>
</body></html>
