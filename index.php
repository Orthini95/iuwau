<?php
/**
 * index.php — Première page : "Se connecter en tant que ..."
 */
require_once __DIR__ . '/includes/auth.php';

require_once __DIR__ . '/includes/appareil.php';
// Déjà connecté sur ce navigateur : inutile de montrer « Se connecter en tant que… », on va directement à son espace.
if ($u = user()) redirect(destination_apres_connexion($u));

// « Ce n'est pas moi » : retirer un profil de cet appareil
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'oublier_compte') {
    csrf_verifier();
    appareil_retirer((int)post('id'));
    redirect('index.php');
}
$comptes = appareil_comptes();
$autre = get_str('autre') === '1' || !$comptes;

$espace = 'auth';
$robots_page = true;   // la page d'entrée du site peut apparaître dans Google
$titre_page = '';
require __DIR__ . '/includes/header.php';
?>
<div class="landing">
  <span class="blob b1"></span><span class="blob b2"></span><span class="blob b3"></span>
  <section class="landing-in">
    <div class="logo-big"><?= icon('cap') ?></div>
    <h1><?= e(param('nom_universite')) ?></h1>
    <p class="slogan"><?= e(param('slogan')) ?></p>

    <?php if ($comptes): ?>
    <h2 class="choose">Continuer en tant que :</h2>
    <div class="comptes-appareil">
      <?php foreach ($comptes as $c): ?>
      <div class="compte-carte">
        <a class="compte-lien" href="<?= e(url('login.php?compte=' . (int)$c['id'])) ?>"><?= avatar($c, 'avatar-profil') ?><b><?= e($c['prenom'] . ' ' . $c['nom']) ?></b><small><?= $c['role'] === 'enseignant' ? 'Professeur' : 'Étudiant(e)' ?></small></a>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="oublier_compte"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="compte-x" type="submit" data-confirm="Retirer ce profil de cet appareil ?" aria-label="Retirer ce profil de cet appareil" title="Retirer de cet appareil"><?= icon('x') ?></button></form>
      </div>
      <?php endforeach; ?>
      <a class="compte-carte compte-ajout" href="<?= e(url('index.php?autre=1')) ?>"><span class="avatar avatar-profil"><?= icon('user-plus') ?></span><b>Ajouter un compte</b><small>Se connecter autrement</small></a>
    </div>
    <?php endif; ?>
    <?php if ($autre): ?>
    <h2 class="choose"><?= $comptes ? 'Ajouter un compte :' : 'Se connecter en tant que :' ?></h2>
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
    <?php endif; ?>

    <p class="alt">
      Pas encore de compte ? <a href="<?= e(url('inscription.php')) ?>">Créer un compte</a> ·
      <a href="<?= e(url('site/accueil.php')) ?>">Découvrir l'université</a>
    </p>
  </section>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
