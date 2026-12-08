<?php
require_once __DIR__ . '/../includes/auth.php';
$espace = 'site';
$titre_page = 'À propos';
$description_page = "Découvre l'Institut Universitaire West Africa Union : histoire, mission, valeurs et équipe de l'université à Abomey-Calavi, Bénin.";
require __DIR__ . '/../includes/header.php';
$valeurs = [
    ['star', 'Excellence', 'Exigence académique et accompagnement personnalisé de chaque étudiant.'],
    ['shield', 'Intégrité', 'Rigueur, transparence et respect dans toutes nos décisions.'],
    ['layers', 'Innovation', 'Des méthodes et des outils modernes pour apprendre autrement.'],
    ['users', 'Solidarité', 'Une communauté qui s\'entraide, du premier jour jusqu\'au diplôme.'],
];
$lignes_valeurs = array_values(array_filter(array_map('trim', preg_split('/\R/', param('valeurs')))));
if ($lignes_valeurs) { $icones = ['star', 'shield', 'layers', 'users']; $valeurs = []; foreach ($lignes_valeurs as $i => $v) $valeurs[] = [$icones[$i % 4], $v, '']; }
?>
<section class="hero hero-small">
  <span class="blob b1"></span><span class="blob b2"></span>
  <div class="wrap"><span class="kicker" style="color:#ffd27a">À propos</span><h1>Qui sommes-nous ?</h1><p class="lead"><?= e(param('nom_universite')) ?> (<?= e(param('sigle')) ?>)</p></div>
</section>

<section class="sec">
  <div class="wrap">
    <div class="card"><h2>Notre histoire</h2><p class="muted" style="margin:0"><?= e(param('a_propos')) ?></p></div>
    <div class="cards-3">
      <div class="feat"><span class="ic"><?= icon('star') ?></span><h3>Notre mission</h3><p><?= e(param('mission')) ?></p></div>
      <div class="feat"><span class="ic"><?= icon('globe') ?></span><h3>Notre vision</h3><p><?= e(param('vision')) ?></p></div>
    </div>
  </div>
</section>

<?php if (param('mot_directeur') !== ''): ?>
<section class="sec"><div class="wrap"><div class="card"><h2>Le mot du directeur</h2><p class="muted" style="margin:0"><?= nl2br(e(param('mot_directeur'))) ?></p><p><b><?= e(param('directeur')) ?></b></p></div></div></section>
<?php endif; ?>
<section class="sec sec-alt">
  <div class="wrap">
    <div class="sec-title"><span class="kicker">Nos valeurs</span><h2>Ce qui nous guide</h2></div>
    <div class="cards-3">
      <?php foreach ($valeurs as [$ic, $titre, $txt]): ?>
        <div class="feat"><span class="ic"><?= icon($ic) ?></span><h3><?= e($titre) ?></h3><?= $txt !== '' ? '<p>' . e($txt) . '</p>' : '' ?></div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="sec">
  <div class="wrap">
    <div class="sec-title"><span class="kicker">Nous trouver</span><h2>Campus et contacts</h2></div>
    <div class="info-list" style="max-width:640px;margin-inline:auto">
      <div class="info-item"><span class="ic"><?= icon('pin') ?></span><div><b>Adresse</b><?= e(param('adresse')) ?></div></div>
      <div class="info-item"><span class="ic"><?= icon('phone') ?></span><div><b>Téléphone</b><?= e(param('telephone')) ?></div></div>
      <div class="info-item"><span class="ic"><?= icon('mail') ?></span><div><b>Email</b><?= e(param('email_contact')) ?></div></div>
    </div>
    <p class="center mt"><a class="btn" href="<?= e(url('site/contact.php')) ?>"><?= icon('mail') ?> Nous écrire</a></p>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
