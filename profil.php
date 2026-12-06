<?php
/** profil.php — Mon profil (tous les rôles) : photo, informations, changement de mot de passe, activité du compte. */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/uploads.php';
$u = require_login();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = post('action');
        if ($action === 'photo') {
            if (!upload_present('photo')) throw new RuntimeException('Choisis une photo.');
            $nouvelle = enregistrer_photo('photo');
            $st = $pdo->prepare('SELECT photo FROM users WHERE id = ?'); $st->execute([$u['id']]);
            $ancienne = $st->fetchColumn() ?: null;
            $pdo->prepare('UPDATE users SET photo = ? WHERE id = ?')->execute([$nouvelle, $u['id']]);
            supprimer_fichier($ancienne);
            journaliser('photo_modifiee', '');
            flash('ok', 'Photo de profil mise à jour.');
        } elseif ($action === 'photo_supprimer') {
            $st = $pdo->prepare('SELECT photo FROM users WHERE id = ?'); $st->execute([$u['id']]);
            supprimer_fichier($st->fetchColumn() ?: null);
            $pdo->prepare('UPDATE users SET photo = NULL WHERE id = ?')->execute([$u['id']]);
            flash('ok', 'Photo supprimée.');
        } else {
            $st = $pdo->prepare('SELECT mot_de_passe FROM users WHERE id = ?');
            $st->execute([$u['id']]);
            if (!password_verify((string)($_POST['actuel'] ?? ''), (string)$st->fetchColumn())) {
                journaliser('mdp_echec', 'mot de passe actuel incorrect');
                throw new RuntimeException('Le mot de passe actuel est incorrect.');
            }
            if (hash_equals((string)$_POST['actuel'], (string)($_POST['nouveau'] ?? ''))) {
                throw new RuntimeException('Le nouveau mot de passe doit être différent de l\'ancien.');
            }
            verifier_mot_de_passe((string)($_POST['nouveau'] ?? ''), (string)($_POST['nouveau2'] ?? ''));
            $pdo->prepare('UPDATE users SET mot_de_passe = ?, mdp_a_changer = 0 WHERE id = ?')
                ->execute([password_hash((string)$_POST['nouveau'], PASSWORD_DEFAULT), $u['id']]);
            session_regenerate_id(true);
            oublier_connexion((int)$u['id'], true);                       // les autres appareils devront retaper le nouveau mot de passe
            memoriser_connexion((int)$u['id'], $u['role']);
            journaliser('mdp_modifie', '');
            notifier((int)$u['id'], 'Mot de passe modifié', 'Si ce n\'est pas toi, contacte immédiatement l\'administration.', '', 'alerte');
            flash('ok', 'Mot de passe modifié.');
        }
    } catch (RuntimeException $ex) {
        flash('err', $ex->getMessage());
    }
    redirect('profil.php');
}

$st = $pdo->prepare('SELECT action, details, ip, cree_le FROM journal WHERE user_id = ? ORDER BY id DESC LIMIT 8');
$st->execute([$u['id']]);
$activite = $st->fetchAll();

$details = [];
if ($u['role'] === 'etudiant') {
    $st = $pdo->prepare('SELECT e.*, f.code AS filiere_code, f.nom AS filiere_nom FROM etudiants e JOIN filieres f ON f.id = e.filiere_id WHERE e.user_id = ?');
    $st->execute([$u['id']]);
    $e = $st->fetch();
    $details = ['Matricule' => $e['matricule'], 'Filière' => $e['filiere_code'] . ' — ' . $e['filiere_nom'], 'Niveau' => $e['niveau'],
                'Année académique' => $e['annee_academique'], 'Téléphone' => $e['telephone'], 'Né(e) le' => date_fr($e['date_naissance']) . ($e['lieu_naissance'] ? ' à ' . $e['lieu_naissance'] : ''),
                'Code de vérification' => $e['code_verification']];
} elseif ($u['role'] === 'enseignant') {
    $st = $pdo->prepare('SELECT * FROM enseignants WHERE user_id = ?');
    $st->execute([$u['id']]);
    $t = $st->fetch();
    $details = ['Spécialité' => $t['specialite'], 'Grade' => $t['grade'], 'Téléphone' => $t['telephone']];
}

$titre_page = 'Mon profil';
require __DIR__ . '/includes/header.php';
?>
<div class="card">
  <div style="display:flex;gap:14px;align-items:center;margin-bottom:14px">
    <?= avatar($u, 'avatar-lg') ?>
    <div><h2 style="margin:0"><?= e($u['prenom'] . ' ' . mb_strtoupper($u['nom'])) ?></h2><span class="badge"><?= e(ROLES[$u['role']]) ?></span></div>
  </div>
  <div class="ident"><div><span>Email</span><b><?= e($u['email']) ?></b></div>
    <?php foreach ($details as $k => $v): ?><div><span><?= e($k) ?></span><b><?= e($v ?: '—') ?></b></div><?php endforeach; ?></div>
  <?php if ($u['role'] === 'etudiant'): ?>
    <div class="btn-row">
<?php if ($u['role'] !== 'etudiant' || dl_autorise('dl_attestation')): ?>      <a class="btn" href="<?= e(url('pdf/attestation.php')) ?>"><?= icon('download') ?> Mon attestation</a><?php endif; ?>
      <a class="btn btn-light" href="<?= e(url('etudiant/notes.php')) ?>"><?= icon('file') ?> Mes bulletins</a>
    </div>
  <?php endif; ?>
</div>

<?php if ($u['mdp_a_changer']): ?><div class="alert alert-warn">Mot de passe provisoire : choisis-en un nouveau pour accéder au reste de l'application.</div><?php endif; ?>
<div class="card">
  <h2><?= icon('camera') ?> Photo de profil</h2>
  <form method="post" enctype="multipart/form-data" class="btn-row">
    <?= csrf_field() ?><input type="hidden" name="action" value="photo">
    <input type="file" name="photo" accept="image/*" required>
    <button class="btn" type="submit"><?= icon('upload') ?> Envoyer</button>
  </form>
  <?php if (!empty($u['photo'])): ?><form method="post" style="margin-top:8px"><?= csrf_field() ?><input type="hidden" name="action" value="photo_supprimer"><button class="btn btn-sm btn-gris" type="submit">Retirer ma photo</button></form><?php endif; ?>
  <p class="aide">Tous formats d’image, 4 Mo maximum. Elle est recadrée en carré automatiquement.</p>
</div>

<?php if ($u['role'] === 'admin'): ?>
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

<?php else: ?>
<div class="card"><h2><?= icon('sliders') ?> Paramètres</h2><p class="aide">Thème sombre, économie de données et notifications se règlent dans la page Paramètres.</p><a class="btn btn-light" href="<?= e(url('parametres.php')) ?>">Ouvrir les paramètres</a></div>
<?php endif; ?>

<div class="card">
  <h2 id="mdp"><?= icon("lock") ?> Changer mon mot de passe</h2>
  <form method="post" autocomplete="off">
    <?= csrf_field() ?>
    <div class="form-grid">
      <div class="full"><label for="actuel">Mot de passe actuel</label><span class="mdp-wrap"><input type="checkbox" class="mdp-voir" id="voir-1" aria-label="Afficher le mot de passe"><input type="text" class="mdp-input" autocapitalize="off" autocorrect="off" spellcheck="false" id="actuel" name="actuel" required autocomplete="current-password"><?= mdp_oeil('voir-1') ?></span></div>
      <div><label for="n1">Nouveau mot de passe</label><span class="mdp-wrap"><input type="checkbox" class="mdp-voir" id="voir-2" aria-label="Afficher le mot de passe"><input type="text" class="mdp-input" autocapitalize="off" autocorrect="off" spellcheck="false" id="n1" name="nouveau" required minlength="<?= (int)param('mdp_longueur_min') ?>" autocomplete="new-password"><?= mdp_oeil('voir-2') ?></span></div>
      <div><label for="n2">Confirmer</label><span class="mdp-wrap"><input type="checkbox" class="mdp-voir" id="voir-3" aria-label="Afficher le mot de passe"><input type="text" class="mdp-input" autocapitalize="off" autocorrect="off" spellcheck="false" id="n2" name="nouveau2" required minlength="<?= (int)param('mdp_longueur_min') ?>" autocomplete="new-password"><?= mdp_oeil('voir-3') ?></span></div>
    </div>
    <button class="btn" type="submit"><?= icon('check') ?> Enregistrer</button>
  </form>
</div>
<?php if ($activite): ?>
<div class="card">
  <h2><?= icon('shield-check') ?> Activité récente sur mon compte</h2>
  <div class="table-wrap"><table class="stack"><thead><tr><th>Date</th><th>Action</th><th>Adresse IP</th></tr></thead><tbody>
  <?php foreach ($activite as $a): ?><tr><td data-label="Date"><?= e(date('d/m/Y H:i', strtotime($a['cree_le']))) ?></td><td data-label="Action"><?= e($a['action']) ?></td><td data-label="IP"><?= e($a['ip']) ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <p class="aide">Une connexion que tu ne reconnais pas ? Change ton mot de passe et préviens l'administration.</p>
</div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
