<?php
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');
$pdo = db();
$filieres = $pdo->query('SELECT id, code, nom FROM filieres ORDER BY code')->fetchAll();

// ---------- Traitement des formulaires (POST) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = post('action');
        if ($action === 'save') {
            $id = (int)post('id'); $nom = post('nom'); $prenom = post('prenom'); $email = strtolower(post('email'));
            $filiere_id = (int)post('filiere_id'); $niveau = post('niveau'); $sexe = post('sexe');
            $tel = post('telephone'); $naissance = post('date_naissance') ?: null; $lieu = post('lieu_naissance') ?: null;
            $mdp = (string)($_POST['mot_de_passe'] ?? '');

            if ($nom === '' || $prenom === '' || $email === '' || !$filiere_id) throw new RuntimeException('Nom, prénom, email et filière sont obligatoires.');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Adresse email invalide.');
            if (!in_array($niveau, NIVEAUX, true)) throw new RuntimeException('Niveau invalide.');
            if (!in_array($sexe, ['M', 'F'], true)) throw new RuntimeException('Indique le sexe.');
            if ($id === 0 || $mdp !== '') verifier_mot_de_passe($mdp);

            $pdo->beginTransaction();
            if ($id > 0) {
                $st = $pdo->prepare('SELECT user_id FROM etudiants WHERE id = ?');
                $st->execute([$id]);
                $user_id = (int)$st->fetchColumn();
                if (!$user_id) throw new RuntimeException('Étudiant introuvable.');
                $pdo->prepare('UPDATE users SET nom=?, prenom=?, email=? WHERE id=?')->execute([$nom, $prenom, $email, $user_id]);
                if ($mdp !== '') $pdo->prepare('UPDATE users SET mot_de_passe=? WHERE id=?')->execute([password_hash($mdp, PASSWORD_DEFAULT), $user_id]);
                if ($mdp !== '') oublier_connexion((int)$user_id, true);
                $pdo->prepare('UPDATE etudiants SET filiere_id=?, niveau=?, sexe=?, telephone=?, date_naissance=?, lieu_naissance=? WHERE id=?')
                    ->execute([$filiere_id, $niveau, $sexe, $tel ?: null, $naissance, $lieu, $id]);
                flash('ok', 'Étudiant modifié.');
            } else {
                $pdo->prepare("INSERT INTO users (nom, prenom, email, mot_de_passe, role, statut, mdp_a_changer, valide_par, valide_le) VALUES (?,?,?,?, 'etudiant', 'actif', 1, ?, NOW())")->execute([$nom, $prenom, $email, password_hash($mdp, PASSWORD_DEFAULT), user()['id']]);
                $user_id = (int)$pdo->lastInsertId();
                $pdo->prepare('INSERT INTO etudiants (user_id, filiere_id, niveau, sexe, telephone, date_naissance, lieu_naissance, annee_academique, code_verification, date_inscription) VALUES (?,?,?,?,?,?,?,?,?,?)')
                    ->execute([$user_id, $filiere_id, $niveau, $sexe, $tel ?: null, $naissance, $lieu, param('annee_academique'), generer_code(10), date('Y-m-d')]);
                $etu_id = (int)$pdo->lastInsertId();
                $pdo->prepare('UPDATE etudiants SET matricule = ? WHERE id = ?')->execute(['ETU' . date('y') . str_pad((string)$etu_id, 4, '0', STR_PAD_LEFT), $etu_id]);
                flash('ok', 'Étudiant inscrit.');
            }
            $pdo->commit();
        } elseif ($action === 'toggle') {
            $pdo->prepare('UPDATE users SET statut = IF(statut = \'actif\', \'suspendu\', \'actif\') WHERE statut IN (\'actif\',\'suspendu\') AND id = (SELECT user_id FROM etudiants WHERE id = ?) AND role = ?')->execute([(int)post('id'), 'etudiant']);
            journaliser('compte_bascule', 'étudiant #' . (int)post('id'));
            flash('ok', 'Statut du compte modifié.');
        } elseif ($action === 'delete') {
            $st = $pdo->prepare('SELECT user_id FROM etudiants WHERE id = ?');
            $st->execute([(int)post('id')]);
            if ($user_id = (int)$st->fetchColumn()) {
                $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$user_id]);   // supprime aussi fiche, notes, paiements (CASCADE)
                flash('ok', 'Étudiant supprimé.');
            }
        }
    } catch (RuntimeException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('err', $ex->getMessage());
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('err', message_erreur_bdd($ex));
    }
    redirect('admin/etudiants.php');
}

// ---------- Export CSV (ouvre dans Excel) ----------
$q = get_str('q'); $f = (int)($_GET['f'] ?? 0); $niv = get_str('n');
$sql = 'SELECT e.id, e.matricule, e.niveau, e.sexe, e.telephone, e.date_naissance, u.nom, u.prenom, u.email, u.statut, u.photo, u.prenom AS prenom_u, f.code AS filiere
        FROM etudiants e JOIN users u ON u.id = e.user_id JOIN filieres f ON f.id = e.filiere_id WHERE u.statut IN (\'actif\',\'suspendu\')';
$params = [];
if ($q !== '') { $sql .= ' AND (u.nom LIKE ? OR u.prenom LIKE ? OR e.matricule LIKE ? OR u.email LIKE ?)'; array_push($params, "%$q%", "%$q%", "%$q%", "%$q%"); }
if ($f > 0) { $sql .= ' AND e.filiere_id = ?'; $params[] = $f; }
if (in_array($niv, NIVEAUX, true)) { $sql .= ' AND e.niveau = ?'; $params[] = $niv; }
$sql .= ' ORDER BY u.nom, u.prenom';
$pg = ['total' => 0];
if (!isset($_GET['export'])) {   // affichage paginé (50 par page) : rapide même avec des milliers d'étudiants
    $cnt = $pdo->prepare('SELECT COUNT(*) FROM (' . $sql . ') t');
    $cnt->execute($params);
    $pg = pagination((int)$cnt->fetchColumn(), 50);
    $sql .= ' LIMIT ' . $pg['par_page'] . ' OFFSET ' . $pg['offset'];
}
$st = $pdo->prepare($sql);
$st->execute($params);
$etudiants = $st->fetchAll();

if (isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="etudiants_' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");   // BOM : Excel lit bien les accents
    fputcsv($out, ['Matricule', 'Nom', 'Prénom', 'Sexe', 'Filière', 'Niveau', 'Email', 'Téléphone', 'Date de naissance'], ';');
    foreach ($etudiants as $r) fputcsv($out, [$r['matricule'], $r['nom'], $r['prenom'], $r['sexe'], $r['filiere'], $r['niveau'], $r['email'], $r['telephone'], $r['date_naissance']], ';');
    exit;
}

$edit = null;
if (isset($_GET['edit'])) {
    $st = $pdo->prepare('SELECT e.*, u.nom, u.prenom, u.email FROM etudiants e JOIN users u ON u.id = e.user_id WHERE e.id = ?');
    $st->execute([(int)$_GET['edit']]);
    $edit = $st->fetch() ?: null;
}

$titre_page = 'Étudiants';
require __DIR__ . '/../includes/header.php';
?>
<?php if (!$filieres): ?>
  <div class="alert alert-err">Crée d'abord au moins une <a href="<?= e(url('admin/filieres.php')) ?>">filière</a>.</div>
<?php else: ?>
<div class="card">
  <h2><?= icon('user-plus') ?> <?= $edit ? 'Modifier l\'étudiant' : 'Inscrire un étudiant' ?></h2>
  <form method="post" autocomplete="off">
    <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <div class="form-grid">
      <div><label>Nom</label><input name="nom" required value="<?= e($edit['nom'] ?? '') ?>"></div>
      <div><label>Prénom(s)</label><input name="prenom" required value="<?= e($edit['prenom'] ?? '') ?>"></div>
      <div><label>Email (identifiant)</label><input type="email" name="email" required value="<?= e($edit['email'] ?? '') ?>"></div>
      <div><label>Mot de passe <?= $edit ? '(vide = inchangé)' : '' ?></label><span class="mdp-wrap"><input type="checkbox" class="mdp-voir" id="voir-1" aria-label="Afficher le mot de passe"><input type="text" class="mdp-input" autocapitalize="off" autocorrect="off" spellcheck="false" name="mot_de_passe" <?= $edit ? '' : 'required' ?> minlength="<?= (int)param('mdp_longueur_min') ?>" autocomplete="new-password"><?= mdp_oeil('voir-1') ?></span></div>
      <div><label>Sexe</label><select name="sexe"><option value="F" <?= sel($edit['sexe'] ?? '', 'F') ?>>Féminin</option><option value="M" <?= sel($edit['sexe'] ?? 'M', 'M') ?>>Masculin</option></select></div>
      <div><label>Filière</label><select name="filiere_id"><?php foreach ($filieres as $fi): ?><option value="<?= (int)$fi['id'] ?>" <?= sel($edit['filiere_id'] ?? '', $fi['id']) ?>><?= e($fi['code'] . ' — ' . $fi['nom']) ?></option><?php endforeach; ?></select></div>
      <div><label>Niveau</label><select name="niveau"><?php foreach (NIVEAUX as $nv): ?><option <?= sel($edit['niveau'] ?? 'L1', $nv) ?>><?= e($nv) ?></option><?php endforeach; ?></select></div>
      <div><label>Téléphone</label><input name="telephone" value="<?= e($edit['telephone'] ?? '') ?>"></div>
      <div><label>Date de naissance</label><input type="date" name="date_naissance" value="<?= e($edit['date_naissance'] ?? '') ?>"></div>
      <div><label>Lieu de naissance</label><input name="lieu_naissance" value="<?= e($edit['lieu_naissance'] ?? '') ?>"></div>
    </div>
    <button class="btn" type="submit"><?= icon('check') ?> <?= $edit ? 'Enregistrer' : 'Inscrire' ?></button>
    <?php if ($edit): ?><a class="btn btn-gris" href="<?= e(url('admin/etudiants.php')) ?>">Annuler</a><?php endif; ?>
  </form>
</div>
<?php endif; ?>

<div class="card">
  <h2>Liste des étudiants (<?= (int)$pg['total'] ?>)</h2>
  <form method="get" class="toolbar">
    <div><label>Recherche</label><input name="q" value="<?= e($q) ?>" placeholder="Nom, matricule, email…"></div>
    <div><label>Filière</label><select name="f"><option value="0">Toutes</option><?php foreach ($filieres as $fi): ?><option value="<?= (int)$fi['id'] ?>" <?= sel($f, $fi['id']) ?>><?= e($fi['code']) ?></option><?php endforeach; ?></select></div>
    <div><label>Niveau</label><select name="n"><option value="">Tous</option><?php foreach (NIVEAUX as $nv): ?><option <?= sel($niv, $nv) ?>><?= e($nv) ?></option><?php endforeach; ?></select></div>
    <div class="fit"><button class="btn" type="submit"><?= icon('check') ?> Filtrer</button></div>
    <div class="fit"><button class="btn btn-light" type="submit" name="export" value="1"><?= icon('download') ?> Export Excel</button></div>
  </form>
  <?php if (!$etudiants): ?><p class="vide">Aucun étudiant trouvé.</p><?php else: ?>
  <div class="table-wrap"><table class="stack">
    <thead><tr><th>Matricule</th><th>Nom complet</th><th>Classe</th><th>Email</th><th>Compte</th><th></th></tr></thead><tbody>
    <?php foreach ($etudiants as $et): ?>
      <tr><td data-label="Matricule"><?= e($et['matricule']) ?></td>
        <td data-label="Nom"><?= avatar($et, 'avatar-sm') ?> <b><?= e($et['nom']) ?></b> <?= e($et['prenom']) ?></td>
        <td data-label="Classe"><span class="badge"><?= e($et['filiere'] . ' ' . $et['niveau']) ?></span></td>
        <td data-label="Email"><?= e($et['email']) ?></td>
        <td data-label="Compte"><span class="badge <?= $et['statut'] === 'actif' ? 'badge-ok' : 'badge-ko' ?>"><?= $et['statut'] === 'actif' ? 'Actif' : 'Suspendu' ?></span></td>
        <td class="actions">
          <a class="btn btn-sm btn-gris" href="?edit=<?= (int)$et['id'] ?>"><?= icon('edit') ?></a>
          <a class="btn btn-sm btn-light" href="<?= e(url('pdf/attestation.php?id=' . (int)$et['id'])) ?>" title="Attestation">Attestation</a>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$et['id'] ?>"><button class="btn btn-sm btn-gris" type="submit"><?= $et['statut'] === 'actif' ? 'Suspendre' : 'Réactiver' ?></button></form>
          <form method="post" data-confirm="Supprimer <?= e($et['prenom'] . ' ' . $et['nom']) ?> ? Ses notes et paiements seront aussi supprimés."><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$et['id'] ?>"><button class="btn btn-sm btn-danger" type="submit"><?= icon('trash') ?></button></form>
        </td></tr>
    <?php endforeach; ?></tbody></table></div>
  <?= html_pagination($pg) ?>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
