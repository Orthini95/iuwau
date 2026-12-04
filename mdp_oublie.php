<?php
/** mdp_oublie.php — Mot de passe oublié : demande d'un code à 5 chiffres, puis nouveau mot de passe. */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/appareil.php';
require_once __DIR__ . '/includes/reinit.php';

$email = '';
if ($cid = (int)get_str('compte')) foreach (appareil_comptes() as $c) if ((int)$c['id'] === $cid) $email = $c['email'];
$etape = get_str('etape') === 'code' ? 'code' : 'demande';
$erreur = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();
    $email = strtolower(trim(post('email')));
    if (post('action') === 'demander') {
        reinit_demander($email, post('canal') === 'mail');
        flash('ok', 'Si ce compte existe, le code a été envoyé (ou demandé à l\'administration). Saisis-le ci-dessous.');
        redirect('mdp_oublie.php?etape=code&e=' . rawurlencode($email));
    }
    if (post('action') === 'changer') {
        try {
            reinit_appliquer($email, post('code'), (string)($_POST['mot_de_passe'] ?? ''), (string)($_POST['confirmation'] ?? ''));
            flash('ok', 'Mot de passe changé. Tu peux te connecter.');
            redirect('index.php');
        } catch (RuntimeException $ex) { $erreur = $ex->getMessage(); $etape = 'code'; }
    }
}
if ($etape === 'code' && $email === '') $email = strtolower(trim(get_str('e')));

$espace = 'auth';
$titre_page = 'Mot de passe oublié';
require __DIR__ . '/includes/header.php';
?>
<a class="back-link" href="<?= e(url('index.php')) ?>"><?= icon('arrow') ?> Retour</a>
<?php if ($etape === 'demande'): ?>
<form class="auth-card" method="post" autocomplete="off"><?= csrf_field() ?>
  <input type="hidden" name="action" value="demander">
  <div class="ic role-ic"><?= icon('key') ?></div>
  <h1>Mot de passe oublié</h1>
  <p class="sous">Entre ton adresse email : tu recevras un code à 5 chiffres.</p>
  <div class="champ"><label for="email">Adresse email du compte</label>
    <input type="email" id="email" name="email" required autofocus maxlength="150" autocomplete="username" value="<?= e($email) ?>"></div>
  <?php if (reinit_mail_actif()): ?>
  <button class="btn btn-block btn-lg" type="submit" name="canal" value="mail"><?= icon('mail') ?> M'envoyer le code par email</button>
  <button class="btn btn-block btn-light" type="submit" name="canal" value="admin" style="margin-top:8px">Demander le code à l'administration</button>
  <?php else: ?>
  <button class="btn btn-block btn-lg" type="submit" name="canal" value="admin"><?= icon('key') ?> Demander un code</button>
  <p class="aide">L'administration te transmettra ton code (WhatsApp, appel ou en personne).</p>
  <?php endif; ?>
  <div class="auth-links"><a href="<?= e(url('mdp_oublie.php?etape=code')) ?>">J'ai déjà un code</a></div>
</form>
<?php else: ?>
<form class="auth-card" method="post" autocomplete="off"><?= csrf_field() ?>
  <input type="hidden" name="action" value="changer">
  <div class="ic role-ic"><?= icon('lock') ?></div>
  <h1>Nouveau mot de passe</h1>
  <p class="sous">Saisis le code reçu (valable <?= REINIT_MINUTES ?> minutes).</p>
  <?php if ($erreur): ?><div class="alert alert-err"><?= e($erreur) ?></div><?php endif; ?>
  <div class="champ"><label for="email">Adresse email du compte</label>
    <input type="email" id="email" name="email" required maxlength="150" autocomplete="username" value="<?= e($email) ?>"></div>
  <div class="champ"><label for="code">Code à 5 chiffres</label>
    <input type="text" id="code" name="code" required inputmode="numeric" pattern="[0-9]{5}" maxlength="5" autocomplete="one-time-code" <?= $email ? 'autofocus' : '' ?> style="letter-spacing:.4em;font-size:1.3rem;text-align:center"></div>
  <div class="champ"><label for="mdp">Nouveau mot de passe</label>
    <span class="mdp-wrap"><input type="checkbox" class="mdp-voir" id="voir-1"><input type="text" class="mdp-input" id="mdp" name="mot_de_passe" required autocomplete="new-password" autocapitalize="off" spellcheck="false" maxlength="200"><?= mdp_oeil('voir-1') ?></span></div>
  <div class="champ"><label for="conf">Confirmer le mot de passe</label>
    <input type="password" id="conf" name="confirmation" required autocomplete="new-password" maxlength="200"></div>
  <button class="btn btn-block btn-lg" type="submit"><?= icon('check') ?> Changer le mot de passe</button>
  <div class="auth-links"><a href="<?= e(url('mdp_oublie.php')) ?>">Redemander un code</a></div>
</form>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
