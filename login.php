<?php
/**
 * login.php — Connexion pour le profil choisi sur la page d'accueil (?role=etudiant|enseignant|admin).
 * Le profil choisi DOIT correspondre au rôle réel du compte : un étudiant ne peut pas
 * entrer comme professeur ou administrateur (le rôle est lu en base, jamais dans le formulaire).
 */
require_once __DIR__ . '/includes/auth.php';

require_once __DIR__ . '/includes/appareil.php';
// Mode « profil enregistré sur cet appareil » : seul le mot de passe est demandé (façon Facebook).
$profil = null;
if ($cid = (int)get_str('compte')) {
    foreach (appareil_comptes() as $c) if ((int)$c['id'] === $cid) $profil = $c;
    if (!$profil) redirect('index.php');
    $_GET['role'] = $profil['role'];
}
$role = get_str('role');
if ($role === 'professeur') $role = 'enseignant';
if (!isset(ROLES[$role])) {
    redirect('index.php');
}
if (($u = user()) && $u['role'] === $role) {
    redirect(destination_apres_connexion($u));
}

// Entrée du personnel : si une clé d'accès est définie (Paramètres → Sécurité), la page reste invisible sans elle.
$cle = (string)param('cle_personnel');
$k = (string)($_GET['k'] ?? $_POST['k'] ?? '');
$suffixe_k = '';
if (in_array($role, ['admin', 'secretaire'], true) && $cle !== '') {
    if (!hash_equals($cle, $k)) redirect('index.php');
    $suffixe_k = '&k=' . rawurlencode($k);
}

$demo = ['etudiant' => 'etudiant@iuwau.bj / Etud@123', 'enseignant' => 'prof@iuwau.bj / Prof@123  ·  resp@iuwau.bj / Resp@123 (responsable de filière)', 'admin' => 'admin@iuwau.bj / Admin@123', 'secretaire' => 'secretaire@iuwau.bj / Secr@123'];
$icone = ['etudiant' => 'cap', 'enseignant' => 'briefcase', 'admin' => 'shield', 'secretaire' => 'wallet'];
$erreur = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();
    $res = connecter($profil ? (string)$profil['email'] : post('email'), (string)($_POST['mot_de_passe'] ?? ''), $role);
    if ($res === true) {
        redirect(destination_apres_connexion(user()));
    }
    $erreur = $res;
}

$espace = 'auth';
$titre_page = 'Connexion';
require __DIR__ . '/includes/header.php';
?>
<a class="back-link" href="<?= e(url('index.php')) ?>"><?= icon('arrow') ?> <?= $profil ? 'Retour' : 'Changer de profil' ?></a>
<form class="auth-card r-<?= e($role) ?>" method="post" autocomplete="on">
  <?php if ($suffixe_k): ?><input type="hidden" name="k" value="<?= e($k) ?>"><?php endif; ?>
  <?php if ($profil): ?>
  <div class="login-profil"><?= avatar($profil, 'avatar-profil') ?><h1><?= e($profil['prenom'] . ' ' . $profil['nom']) ?></h1><p class="sous">Saisis ton mot de passe pour continuer.</p></div>
  <?php else: ?>
  <div class="ic role-ic"><?= icon($icone[$role]) ?></div>
  <h1>Connexion — <?= e(ROLES[$role]) ?></h1>
  <p class="sous"><?= e(param('nom_universite')) ?></p>
  <?php endif; ?>
  <?php if ($erreur): ?><div class="alert alert-err"><?= e($erreur) ?></div><?php endif; ?>
  <?= csrf_field() ?>
  <?php if (!$profil): ?>
  <div class="champ">
    <label for="email">Adresse email</label>
    <input type="email" id="email" name="email" required autofocus autocomplete="username" maxlength="150" value="<?= e($_POST['email'] ?? '') ?>">
  </div>
  <?php endif; ?>
  <div class="champ">
    <label for="mdp">Mot de passe</label>
    <span class="mdp-wrap"><input type="checkbox" class="mdp-voir" id="voir-1" aria-label="Afficher le mot de passe"><input type="text" class="mdp-input" autocapitalize="off" autocorrect="off" spellcheck="false" id="mdp" name="mot_de_passe" required <?= $profil ? 'autofocus' : '' ?> autocomplete="current-password" maxlength="200"><?= mdp_oeil('voir-1') ?></span>
  </div>
  <button class="btn btn-block btn-lg" type="submit"><?= icon('lock') ?> Se connecter</button>
  <div class="auth-links">
    <?php if ($profil): ?>
      <a href="<?= e(url('index.php?autre=1')) ?>">Utiliser un autre profil</a>
    <?php elseif (!in_array($role, ['admin', 'secretaire'], true)): ?>
      <a href="<?= e(url('inscription.php?type=' . $role)) ?>">Créer un compte</a>
    <?php else: ?>
      <span class="muted">Compte créé par l'administration.</span>
    <?php endif; ?>
    <?php if ($role === 'admin'): ?><a href="<?= e(url('login.php?role=secretaire' . $suffixe_k)) ?>">Je suis du secrétariat</a><?php elseif ($role === 'secretaire'): ?><a href="<?= e(url('login.php?role=admin' . $suffixe_k)) ?>">Je suis administrateur</a><?php endif; ?>
    <?php if (in_array($role, ['etudiant', 'enseignant'], true)): ?><a href="<?= e(url('mdp_oublie.php' . ($profil ? '?compte=' . (int)$profil['id'] : ''))) ?>">Mot de passe oublié ?</a><?php else: ?><a href="<?= e(url('site/contact.php')) ?>">Mot de passe oublié ?</a><?php endif; ?>
  </div>
  <?php if (param_bool('afficher_demo') && isset($demo[$role])): ?>
    <div class="demo"><b>Compte de démonstration :</b> <?= e($demo[$role]) ?></div>
  <?php endif; ?>
</form>
<?php require __DIR__ . '/includes/footer.php'; ?>
