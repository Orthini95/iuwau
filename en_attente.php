<?php
/**
 * en_attente.php — Page affichée tant que l'inscription n'est pas validée par l'administration
 * (ou si elle a été refusée). Aucun accès à l'espace avant la validation.
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/uploads.php';
$u = require_login(true);
$pdo = db();

if ($u['statut'] === 'actif') {
    flash('ok', 'Ton inscription est validée : bienvenue dans ton espace !');
    redirect(destination_apres_connexion($u));
}

// Demande refusée : l'utilisateur peut supprimer sa demande et en refaire une correcte
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'supprimer' && $u['statut'] === 'refuse') {
    $st = $pdo->prepare('SELECT photo FROM users WHERE id = ?'); $st->execute([$u['id']]);
    supprimer_fichier($st->fetchColumn() ?: null);
    foreach (['etudiants', 'enseignants'] as $t) {
        $st = $pdo->prepare("SELECT piece FROM $t WHERE user_id = ?"); $st->execute([$u['id']]);
        supprimer_fichier($st->fetchColumn() ?: null);
    }
    journaliser('demande_supprimee', $u['email'], (int)$u['id']);
    $pdo->prepare('DELETE FROM users WHERE id = ? AND statut = ?')->execute([$u['id'], 'refuse']);
    fermer_session(); session_start();
    flash('ok', 'Ta demande a été supprimée. Tu peux en déposer une nouvelle.');
    redirect('inscription.php?type=' . $u['role']);
}

if ($u['role'] === 'etudiant') {
    $st = $pdo->prepare('SELECT e.*, f.code, f.nom AS filiere FROM etudiants e JOIN filieres f ON f.id = e.filiere_id WHERE e.user_id = ?');
} else {
    $st = $pdo->prepare('SELECT t.* FROM enseignants t WHERE t.user_id = ?');
}
$st->execute([$u['id']]);
$dossier = $st->fetch() ?: [];
$refuse = $u['statut'] === 'refuse';

$espace = 'auth';
$titre_page = $refuse ? 'Demande refusée' : 'Demande en attente';
$main_class = 'wide';
require __DIR__ . '/includes/header.php';
?>
<div class="auth-card">
  <div style="text-align:center"><?= avatar($u, 'avatar-xl') ?></div>
  <h1><?= e($u['prenom'] . ' ' . $u['nom']) ?></h1>
  <p class="sous"><?= $u['role'] === 'etudiant' ? 'Demande d\'inscription étudiant(e)' : 'Candidature professeur' ?><?= !empty($dossier['filiere']) ? ' · ' . e($dossier['code']) . ' ' . e($dossier['niveau']) : '' ?></p>

  <?php if ($refuse): ?>
    <div class="alert alert-err"><b>Ta demande a été refusée.</b><br><?= e($u['motif_refus'] ?: 'Aucun motif indiqué.') ?></div>
    <p>Tu peux supprimer cette demande puis en déposer une nouvelle avec un dossier correct, ou contacter l'administration.</p>
    <form method="post" class="btn-row"><?= csrf_field() ?><input type="hidden" name="action" value="supprimer">
      <button class="btn btn-danger" type="submit"><?= icon('trash') ?> Supprimer ma demande et recommencer</button>
      <a class="btn btn-gris" href="<?= e(url('site/contact.php')) ?>">Contacter l'administration</a></form>
  <?php else: ?>
    <ol class="steps">
      <li class="fait"><div><b>Demande envoyée</b><br><small>Reçue le <?= e(date_fr($dossier['date_inscription'] ?? date('Y-m-d'))) ?></small></div></li>
      <li class="encours"><div><b>Vérification par l'administration</b><br><small>Identité, photo et pièce justificative sont contrôlées.</small></div></li>
      <li><div><b>Accès à ton espace</b><br><small>Tu reçois une notification dès la validation<?= $u['role'] === 'etudiant' ? ', avec ton matricule et ton attestation d\'inscription' : '' ?>.</small></div></li>
    </ol>
    <div class="alert alert-info"><?= e(param('message_attente')) ?></div>
    <div class="btn-row">
      <a class="btn" href="<?= e(url('en_attente.php')) ?>"><?= icon('refresh') ?> Actualiser</a>
      <a class="btn btn-gris" href="<?= e(url('notifications.php')) ?>"><?= icon('bell') ?> Notifications<?= ($n = nb_notifications((int)$u['id'])) ? " ($n)" : '' ?></a>
      <a class="btn btn-gris" href="<?= e(url('site/accueil.php')) ?>"><?= icon('globe') ?> Visiter le site</a>
    </div>
  <?php endif; ?>
  <p style="text-align:center;margin-top:18px"><a href="<?= e(url('logout.php')) ?>">Se déconnecter</a></p>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
