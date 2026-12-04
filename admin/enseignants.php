<?php
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = post('action');
        if ($action === 'save') {
            $id = (int)post('id'); $nom = post('nom'); $prenom = post('prenom'); $email = strtolower(post('email'));
            $spec = post('specialite'); $grade = post('grade'); $tel = post('telephone'); $mdp = (string)($_POST['mot_de_passe'] ?? '');
            if ($nom === '' || $prenom === '' || $email === '') throw new RuntimeException('Nom, prénom et email sont obligatoires.');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Adresse email invalide.');
            if ($id === 0 || $mdp !== '') verifier_mot_de_passe($mdp);

            $pdo->beginTransaction();
            if ($id > 0) {
                $st = $pdo->prepare('SELECT user_id FROM enseignants WHERE id = ?');
                $st->execute([$id]);
                $user_id = (int)$st->fetchColumn();
                if (!$user_id) throw new RuntimeException('Professeur introuvable.');
                $pdo->prepare('UPDATE users SET nom=?, prenom=?, email=? WHERE id=?')->execute([$nom, $prenom, $email, $user_id]);
                if ($mdp !== '') $pdo->prepare('UPDATE users SET mot_de_passe=? WHERE id=?')->execute([password_hash($mdp, PASSWORD_DEFAULT), $user_id]);
                if ($mdp !== '') oublier_connexion((int)$user_id, true);
                $pdo->prepare('UPDATE enseignants SET specialite=?, grade=?, telephone=? WHERE id=?')->execute([$spec ?: null, $grade ?: null, $tel ?: null, $id]);
                flash('ok', 'Professeur modifié.');
            } else {
                $pdo->prepare("INSERT INTO users (nom, prenom, email, mot_de_passe, role, statut, mdp_a_changer, valide_par, valide_le) VALUES (?,?,?,?, 'enseignant', 'actif', 1, ?, NOW())")->execute([$nom, $prenom, $email, password_hash($mdp, PASSWORD_DEFAULT), user()['id']]);
                $user_id = (int)$pdo->lastInsertId();
                $pdo->prepare('INSERT INTO enseignants (user_id, specialite, grade, telephone) VALUES (?,?,?,?)')->execute([$user_id, $spec ?: null, $grade ?: null, $tel ?: null]);
                flash('ok', 'Professeur ajouté.');
            }
            $pdo->commit();
        } elseif ($action === 'toggle') {
            $pdo->prepare('UPDATE users SET statut = IF(statut = \'actif\', \'suspendu\', \'actif\') WHERE statut IN (\'actif\',\'suspendu\') AND id = (SELECT user_id FROM enseignants WHERE id = ?) AND role = ?')->execute([(int)post('id'), 'enseignant']);
            journaliser('compte_bascule', 'professeur #' . (int)post('id'));
            flash('ok', 'Statut du compte modifié.');
        } elseif ($action === 'delete') {
            $st = $pdo->prepare('SELECT user_id FROM enseignants WHERE id = ?');
            $st->execute([(int)post('id')]);
            if ($user_id = (int)$st->fetchColumn()) {
                $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$user_id]);   // ses cours restent, sans enseignant (SET NULL)
                flash('ok', 'Professeur supprimé.');
            }
        }
    } catch (RuntimeException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('err', $ex->getMessage());
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('err', message_erreur_bdd($ex));
    }
    redirect('admin/enseignants.php');
}

$edit = null;
if (isset($_GET['edit'])) {
    $st = $pdo->prepare('SELECT t.*, u.nom, u.prenom, u.email FROM enseignants t JOIN users u ON u.id = t.user_id WHERE t.id = ?');
    $st->execute([(int)$_GET['edit']]);
    $edit = $st->fetch() ?: null;
}
$liste = $pdo->query(
    'SELECT t.id, t.specialite, t.grade, t.telephone, u.nom, u.prenom, u.email, u.statut, u.photo, 
            (SELECT COUNT(*) FROM cours c WHERE c.enseignant_id = t.id) AS nb_cours
     FROM enseignants t JOIN users u ON u.id = t.user_id WHERE u.statut IN (\'actif\',\'suspendu\') ORDER BY u.nom, u.prenom'
)->fetchAll();

$titre_page = 'Professeurs';
require __DIR__ . '/../includes/header.php';
?>
<div class="card">
  <h2><?= icon('briefcase') ?> <?= $edit ? 'Modifier le professeur' : 'Ajouter un professeur' ?></h2>
  <form method="post" autocomplete="off">
    <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <div class="form-grid">
      <div><label>Nom</label><input name="nom" required value="<?= e($edit['nom'] ?? '') ?>"></div>
      <div><label>Prénom(s)</label><input name="prenom" required value="<?= e($edit['prenom'] ?? '') ?>"></div>
      <div><label>Email (identifiant)</label><input type="email" name="email" required value="<?= e($edit['email'] ?? '') ?>"></div>
      <div><label>Mot de passe <?= $edit ? '(vide = inchangé)' : '' ?></label><span class="mdp-wrap"><input type="checkbox" class="mdp-voir" id="voir-1" aria-label="Afficher le mot de passe"><input type="text" class="mdp-input" autocapitalize="off" autocorrect="off" spellcheck="false" name="mot_de_passe" <?= $edit ? '' : 'required' ?> minlength="<?= (int)param('mdp_longueur_min') ?>" autocomplete="new-password"><?= mdp_oeil('voir-1') ?></span></div>
      <div><label>Spécialité</label><input name="specialite" value="<?= e($edit['specialite'] ?? '') ?>"></div>
      <div><label>Grade</label><input name="grade" value="<?= e($edit['grade'] ?? '') ?>" placeholder="Master, Doctorat…"></div>
      <div><label>Téléphone</label><input name="telephone" value="<?= e($edit['telephone'] ?? '') ?>"></div>
    </div>
    <button class="btn" type="submit"><?= icon('check') ?> <?= $edit ? 'Enregistrer' : 'Ajouter' ?></button>
    <?php if ($edit): ?><a class="btn btn-gris" href="<?= e(url('admin/enseignants.php')) ?>">Annuler</a><?php endif; ?>
  </form>
</div>

<div class="card">
  <h2>Liste des professeurs (<?= count($liste) ?>)</h2>
  <?php if (!$liste): ?><p class="vide">Aucun professeur pour le moment.</p><?php else: ?>
  <div class="table-wrap"><table class="stack">
    <thead><tr><th>Nom complet</th><th>Spécialité</th><th>Email</th><th>Téléphone</th><th>Cours</th><th>Compte</th><th></th></tr></thead><tbody>
    <?php foreach ($liste as $t): ?>
      <tr><td data-label="Nom"><?= avatar($t, 'avatar-sm') ?> <b><?= e($t['nom']) ?></b> <?= e($t['prenom']) ?></td><td data-label="Spécialité"><?= e($t['specialite']) ?></td>
        <td data-label="Email"><?= e($t['email']) ?></td><td data-label="Téléphone"><?= e($t['telephone']) ?></td><td data-label="Cours"><?= (int)$t['nb_cours'] ?></td>
        <td data-label="Compte"><span class="badge <?= $t['statut'] === 'actif' ? 'badge-ok' : 'badge-ko' ?>"><?= $t['statut'] === 'actif' ? 'Actif' : 'Suspendu' ?></span></td>
        <td class="actions"><a class="btn btn-sm btn-gris" href="?edit=<?= (int)$t['id'] ?>"><?= icon('edit') ?></a>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><button class="btn btn-sm btn-gris" type="submit"><?= $t['statut'] === 'actif' ? 'Suspendre' : 'Réactiver' ?></button></form>
          <form method="post" data-confirm="Supprimer <?= e($t['prenom'] . ' ' . $t['nom']) ?> ? Ses cours resteront sans enseignant."><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><button class="btn btn-sm btn-danger" type="submit"><?= icon('trash') ?></button></form></td></tr>
    <?php endforeach; ?></tbody></table></div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
