<?php
/** parametres.php — Paramètres (étudiant, enseignant, secrétariat) : apparence, économie de données, notifications, sécurité. */
require_once __DIR__ . '/includes/auth.php';
$u = require_login();
if ($u['role'] === 'admin') redirect('admin/parametres.php');
$titre_page = 'Paramètres';
require __DIR__ . '/includes/header.php';
?>
<div class="card">
  <h2><?= icon('eye') ?> Apparence</h2>
  <div class="theme-choix"><label><input type="radio" name="theme" value="auto"><span>🌓 Automatique</span></label><label><input type="radio" name="theme" value="clair"><span>☀️ Clair</span></label><label><input type="radio" name="theme" value="sombre"><span>🌙 Sombre</span></label></div>
  <p class="aide">« Automatique » suit le réglage de ton téléphone. Le choix est gardé sur cet appareil.</p>
</div>

<div class="card" data-eco-zone>
  <h2><?= icon('download') ?> Économie de données</h2>
  <label class="check"><input type="checkbox"> Afficher les photos des publications seulement quand je le demande</label>
  <p class="aide" data-eco-etat></p>
  <p class="aide">Utile quand tu as peu de forfait internet. Tes pages principales (emploi du temps, notes, annonces) restent aussi consultables sans connexion.</p>
</div>

<div class="card" data-push-zone>
  <h2><?= icon('bell') ?> Notifications sur mon téléphone</h2>
  <p data-push-etat class="aide">Vérification…</p>
  <div class="btn-row"><button type="button" class="btn" data-push-activer hidden>Activer sur cet appareil</button><button type="button" class="btn btn-light" data-push-test hidden>Envoyer un test</button><button type="button" class="btn btn-gris" data-push-desactiver hidden>Désactiver</button></div>
  <p class="aide">Tu reçois un signal pour les nouveaux messages, les annonces, tes notes et la validation de tes paiements. Le contenu des messages n'apparaît pas sur l'écran verrouillé.</p>
</div>

<div class="card">
  <h2><?= icon('lock') ?> Compte et sécurité</h2>
  <div class="btn-row">
    <a class="btn btn-light" href="<?= e(url('profil.php')) ?>"><?= icon('user') ?> Mon profil et ma photo</a>
    <a class="btn btn-light" href="<?= e(url('profil.php')) ?>#mdp"><?= icon('lock') ?> Changer mon mot de passe</a>
    <a class="btn btn-light" href="<?= e(url('notifications.php')) ?>"><?= icon('inbox') ?> Mes notifications</a>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
