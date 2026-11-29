<?php
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');
$pdo = db();
$filieres = $pdo->query('SELECT id, code FROM filieres ORDER BY code')->fetchAll();
$enseignants = $pdo->query('SELECT t.id, u.nom, u.prenom FROM enseignants t JOIN users u ON u.id = t.user_id ORDER BY u.nom')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = post('action');
        if ($action === 'save') {
            $id = (int)post('id'); $code = strtoupper(post('code')); $intitule = post('intitule');
            $filiere_id = (int)post('filiere_id'); $niveau = post('niveau'); $semestre = post('semestre');
            $credits = (int)post('credits'); $ens_id = (int)post('enseignant_id') ?: null;
            if ($code === '' || $intitule === '' || !$filiere_id) throw new RuntimeException('Code, intitulé et filière sont obligatoires.');
            if (!in_array($niveau, NIVEAUX, true)) throw new RuntimeException('Niveau invalide.');
            if (!in_array($semestre, SEMESTRES, true)) throw new RuntimeException('Semestre invalide.');
            if ($credits < 1 || $credits > 30) throw new RuntimeException('Les crédits doivent être entre 1 et 30.');
            if ($id > 0) {
                $pdo->prepare('UPDATE cours SET code=?, intitule=?, filiere_id=?, niveau=?, semestre=?, credits=?, enseignant_id=? WHERE id=?')
                    ->execute([$code, $intitule, $filiere_id, $niveau, $semestre, $credits, $ens_id, $id]);
                flash('ok', 'Cours modifié.');
            } else {
                $pdo->prepare('INSERT INTO cours (code, intitule, filiere_id, niveau, semestre, credits, enseignant_id) VALUES (?,?,?,?,?,?,?)')
                    ->execute([$code, $intitule, $filiere_id, $niveau, $semestre, $credits, $ens_id]);
                flash('ok', 'Cours ajouté.');
            }
        } elseif ($action === 'delete') {
            $pdo->prepare('DELETE FROM cours WHERE id = ?')->execute([(int)post('id')]);
            flash('ok', 'Cours supprimé (ainsi que ses notes, séances et fiches).');
        }
    } catch (RuntimeException $ex) {
        flash('err', $ex->getMessage());
    } catch (PDOException $ex) {
        flash('err', message_erreur_bdd($ex));
    }
    redirect('admin/cours.php');
}

$edit = null;
if (isset($_GET['edit'])) {
    $st = $pdo->prepare('SELECT * FROM cours WHERE id = ?');
    $st->execute([(int)$_GET['edit']]);
    $edit = $st->fetch() ?: null;
}
$liste = $pdo->query(
    'SELECT c.*, f.code AS filiere, u.nom AS ens_nom, u.prenom AS ens_prenom
     FROM cours c JOIN filieres f ON f.id = c.filiere_id
     LEFT JOIN enseignants t ON t.id = c.enseignant_id LEFT JOIN users u ON u.id = t.user_id
     ORDER BY f.code, c.niveau, c.semestre, c.code'
)->fetchAll();

$titre_page = 'Cours';
require __DIR__ . '/../includes/header.php';
?>
<?php if (!$filieres): ?>
  <div class="alert alert-err">Crée d'abord au moins une <a href="<?= e(url('admin/filieres.php')) ?>">filière</a>.</div>
<?php else: ?>
<div class="card">
  <h2><?= icon('book') ?> <?= $edit ? 'Modifier le cours' : 'Ajouter un cours' ?></h2>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <div class="form-grid">
      <div><label>Code</label><input name="code" required maxlength="20" value="<?= e($edit['code'] ?? '') ?>" placeholder="WEB201"></div>
      <div><label>Intitulé</label><input name="intitule" required value="<?= e($edit['intitule'] ?? '') ?>"></div>
      <div><label>Filière</label><select name="filiere_id"><?php foreach ($filieres as $fi): ?><option value="<?= (int)$fi['id'] ?>" <?= sel($edit['filiere_id'] ?? '', $fi['id']) ?>><?= e($fi['code']) ?></option><?php endforeach; ?></select></div>
      <div><label>Niveau</label><select name="niveau"><?php foreach (NIVEAUX as $n): ?><option <?= sel($edit['niveau'] ?? 'L1', $n) ?>><?= e($n) ?></option><?php endforeach; ?></select></div>
      <div><label>Semestre</label><select name="semestre"><?php foreach (SEMESTRES as $s): ?><option <?= sel($edit['semestre'] ?? 'S1', $s) ?>><?= e($s) ?></option><?php endforeach; ?></select></div>
      <div><label>Crédits</label><input type="number" name="credits" min="1" max="30" value="<?= (int)($edit['credits'] ?? 3) ?>"></div>
      <div class="full"><label>Professeur</label><select name="enseignant_id"><option value="0">— Non attribué —</option>
        <?php foreach ($enseignants as $t): ?><option value="<?= (int)$t['id'] ?>" <?= sel($edit['enseignant_id'] ?? '', $t['id']) ?>><?= e($t['nom'] . ' ' . $t['prenom']) ?></option><?php endforeach; ?></select></div>
    </div>
    <button class="btn" type="submit"><?= icon('check') ?> <?= $edit ? 'Enregistrer' : 'Ajouter' ?></button>
    <?php if ($edit): ?><a class="btn btn-gris" href="<?= e(url('admin/cours.php')) ?>">Annuler</a><?php endif; ?>
  </form>
</div>
<?php endif; ?>

<div class="card">
  <h2>Liste des cours (<?= count($liste) ?>)</h2>
  <?php if (!$liste): ?><p class="vide">Aucun cours pour le moment.</p><?php else: ?>
  <div class="table-wrap"><table class="stack">
    <thead><tr><th>Code</th><th>Intitulé</th><th>Classe</th><th>Sem.</th><th>Crédits</th><th>Professeur</th><th></th></tr></thead><tbody>
    <?php foreach ($liste as $c): ?>
      <tr><td data-label="Code"><b><?= e($c['code']) ?></b></td><td data-label="Intitulé"><?= e($c['intitule']) ?></td>
        <td data-label="Classe"><span class="badge"><?= e($c['filiere'] . ' ' . $c['niveau']) ?></span></td><td data-label="Semestre"><?= e($c['semestre']) ?></td><td data-label="Crédits"><?= (int)$c['credits'] ?></td>
        <td data-label="Professeur"><?= $c['ens_nom'] ? e($c['ens_nom'] . ' ' . $c['ens_prenom']) : '<span class="muted">Non attribué</span>' ?></td>
        <td class="actions"><a class="btn btn-sm btn-gris" href="?edit=<?= (int)$c['id'] ?>"><?= icon('edit') ?></a>
          <form method="post" data-confirm="Supprimer le cours <?= e($c['code']) ?> ? Les notes, séances et fiches liées seront supprimées."><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn btn-sm btn-danger" type="submit"><?= icon('trash') ?></button></form></td></tr>
    <?php endforeach; ?></tbody></table></div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
