<?php
/**
 * index.php — Première page : "Se connecter en tant que ..."
 */
require_once __DIR__ . '/includes/auth.php';

$espace = 'auth';
$titre_page = '';
require __DIR__ . '/includes/header.php';
$u = user();
?>
<div class="landing">
  <span class="blob b1"></span><span class="blob b2"></span><span class="blob b3"></span>
  <section class="landing-in">
    <div class="logo-big"><?= icon('cap') ?></div>
    <h1><?= e(param('nom_universite')) ?></h1>
    <p class="slogan"><?= e(param('slogan')) ?></p>

    <h2 class="choose">Se connecter en tant que :</h2>
    <div class="roles">
      <a class="role-card r-etudiant" href="<?= e(url('login.php?role=etudiant')) ?>">
        <span class="ic"><?= icon('cap') ?></span><h3>Étudiant(e)</h3>
        <p>Notes, emploi du temps, scolarité et communiqués</p>
        <span class="go">Continuer <?= icon('arrow') ?></span>
      </a>
      <a class="role-card r-enseignant" href="<?= e(url('login.php?role=enseignant')) ?>">
        <span class="ic"><?= icon('briefcase') ?></span><h3>Professeur</h3>
        <p>Cours, saisie des notes et fiches de présence</p>
        <span class="go">Continuer <?= icon('arrow') ?></span>
      </a>
    </div>

    <p class="alt">
      <?php if ($u): ?>
        Tu es connecté(e) : <a href="<?= e(url('dashboard.php')) ?>">aller à mon espace</a> ·
      <?php else: ?>
        Pas encore de compte ? <a href="<?= e(url('inscription.php')) ?>">Créer un compte</a> ·
      <?php endif; ?>
      <a href="<?= e(url('site/accueil.php')) ?>">Découvrir l'université</a>
    </p>
  </section>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
