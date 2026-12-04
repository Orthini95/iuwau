<?php
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = post('action');
        if ($action === 'save') {
            $id = (int)post('id'); $nom = post('nom'); $prenom = post('prenom'); $email = strtolower(post('email'));
            $mdp = (string)($_POST['mot_de_passe'] ?? '');
            if ($nom === '' || $prenom === '' || $email === '') throw new RuntimeException('Nom, prénom et email sont obligatoires.');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Adresse email invalide.');
            if ($id === 0 || $mdp !== '') verifier_mot_de_passe($mdp);
            if ($id > 0) {
                $pdo->prepare("UPDATE users SET nom=?, prenom=?, email=? WHERE id=? AND role='secretaire'")->execute([$nom, $prenom, $email, $id]);
                if ($mdp !== '') $pdo->prepare("UPDATE users SET mot_de_passe=?, mdp_a_changer=1 WHERE id=? AND role='secretaire'")->execute([password_hash($mdp, PASSWORD_DEFAULT), $id]);
                if ($mdp !== '') oublier_connexion((int)$id, true);
                journaliser('secretaire_modifie', 'secrétaire #' . $id);
                flash('ok', 'Compte du secrétaire modifié.');
            } else {
                $pdo->prepare("INSERT INTO users (nom, prenom, email, mot_de_passe, role, statut, mdp_a_changer, valide_par, valide_le) VALUES (?,?,?,?, 'secretaire', 'actif', 1, ?, NOW())")
                    ->execute([$nom, $prenom, $email, password_hash($mdp, PASSWORD_DEFAULT), (int)user()['id']]);
                journaliser('secretaire_cree', $email);
                flash('ok', 'Secrétaire ajouté : il devra changer son mot de passe à la première connexion.');
            }
        } elseif ($action === 'toggle') {
            $pdo->prepare("UPDATE users SET statut = IF(statut = 'actif','suspendu','actif') WHERE id = ? AND role = 'secretaire' AND statut IN ('actif','suspendu')")->execute([(int)post('id')]);
            journaliser('compte_bascule', 'secrétaire #' . (int)post('id'));
            flash('ok', 'Statut du compte modifié.');
        } elseif ($action === 'delete') {
            // les paiements enregistrés gardent leur trace (recu_par n'est pas une clé étrangère bloquante)
            $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'secretaire'")->execute([(int)post('id')]);
            journaliser('secretaire_supprime', '#' . (int)post('id'));
            flash('ok', 'Compte supprimé.');
        }
    } catch (RuntimeException $ex) {
        flash('err', $ex->getMessage());
    } catch (PDOException $ex) {
        flash('err', message_erreur_bdd($ex));
    }
    redirect('admin/secretaires.php');
}

$edit = null;
if (isset($_GET['edit'])) {
    $st = $pdo->prepare("SELECT id, nom, prenom, email FROM users WHERE id = ? AND role = 'secretaire'");
    $st->execute([(int)$_GET['edit']]);
    $edit = $st->fetch() ?: null;
}
$liste = $pdo->query("SELECT id, nom, prenom, email, statut FROM users WHERE role = 'secretaire' ORDER BY nom, prenom")->fetchAll();

$titre_page = 'Secrétaires';
require __DIR__ . '/../includes/header.php';
?>
<div class="card">
  <h2><?= icon('users') ?> <?= $edit ? 'Modifier le secrétaire' : 'Ajouter un secrétaire' ?></h2>
  <p class="muted">Le secrétariat encaisse et vérifie les paiements, gère les moyens de paiement et consulte les emplois du temps. Ses comptes ne peuvent être créés que par l'administrateur.</p>
  <form method="post" autocomplete="off">
    <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <div class="form-grid">
      <div><label>Nom</label><input name="nom" required value="<?= e($edit['nom'] ?? '') ?>"></div>
      <div><label>Prénom(s)</label><input name="prenom" required value="<?= e($edit['prenom'] ?? '') ?>"></div>
      <div><label>Email (identifiant)</label><input type="email" name="email" required value="<?= e($edit['email'] ?? '') ?>"></div>
      <div><label>Mot de passe <?= $edit ? '(vide = inchangé)' : '' ?></label><span class="mdp-wrap"><input type="checkbox" class="mdp-voir" id="voir-1" aria-label="Afficher le mot de passe"><input type="text" class="mdp-input" autocapitalize="off" autocorrect="off" spellcheck="false" name="mot_de_passe" <?= $edit ? '' : 'required' ?> minlength="<?= (int)param('mdp_longueur_min') ?>" autocomplete="new-password"><?= mdp_oeil('voir-1') ?></span></div>
    </div>
    <p><button class="btn"><?= $edit ? 'Enregistrer' : 'Ajouter' ?></button> <?php if ($edit): ?><a class="btn btn-light" href="<?= e(url('admin/secretaires.php')) ?>">Annuler</a><?php endif; ?></p>
  </form>
</div>

<div class="card">
  <h2><?= icon('list') ?> Comptes secrétariat (<?= count($liste) ?>)</h2>
  <?php if (!$liste): ?><p class="vide">Aucun secrétaire pour l'instant.</p><?php else: ?>
  <div class="table-wrap"><table class="stack"><thead><tr><th>Nom</th><th>Email</th><th>Statut</th><th></th></tr></thead><tbody>
  <?php foreach ($liste as $s): ?>
    <tr><td data-label="Nom"><b><?= e($s['nom'] . ' ' . $s['prenom']) ?></b></td><td data-label="Email"><?= e($s['email']) ?></td>
      <td data-label="Statut"><span class="badge <?= $s['statut'] === 'actif' ? 'ok' : 'warn' ?>"><?= e($s['statut']) ?></span></td>
      <td class="actions">
        <a class="btn btn-sm btn-light" href="<?= e(url('admin/secretaires.php?edit=' . (int)$s['id'])) ?>">Modifier</a>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button class="btn btn-sm btn-light"><?= $s['statut'] === 'actif' ? 'Suspendre' : 'Réactiver' ?></button></form>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button class="btn btn-sm btn-danger">Supprimer</button></form>
      </td></tr>
  <?php endforeach; ?></tbody></table></div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
