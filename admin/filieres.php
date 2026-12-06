<?php
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = post('action');
        if ($action === 'save') {
            $id = (int)post('id'); $code = strtoupper(post('code')); $nom = post('nom');
            $desc = post('description'); $frais = (int)post('frais_scolarite');
            if ($code === '' || $nom === '') throw new RuntimeException('Le code et le nom sont obligatoires.');
            if ($frais < 0) throw new RuntimeException('Les frais ne peuvent pas être négatifs.');
            if ($id > 0) {
                // si un échéancier existe, les frais annuels = somme des tranches (modifiable dans « Échéancier »)
                $st = $pdo->prepare('SELECT COALESCE(SUM(montant),0) FROM tranches WHERE filiere_id = ?');
                $st->execute([$id]);
                $somme = (int)$st->fetchColumn(); if ($somme > 0) $frais = $somme;
                $pdo->prepare('UPDATE filieres SET code=?, nom=?, description=?, frais_scolarite=? WHERE id=?')->execute([$code, $nom, $desc ?: null, $frais, $id]);
                journaliser('filiere_modifiee', $code);
                flash('ok', 'Filière modifiée.');
            } else {
                $pdo->prepare('INSERT INTO filieres (code, nom, description, frais_scolarite) VALUES (?,?,?,?)')->execute([$code, $nom, $desc ?: null, $frais]);
                flash('ok', 'Filière ajoutée.');
            }
        } elseif ($action === 'delete') {
            $pdo->prepare('DELETE FROM filieres WHERE id = ?')->execute([(int)post('id')]);
            flash('ok', 'Filière supprimée.');
        }
    } catch (RuntimeException $ex) {
        flash('err', $ex->getMessage());
    } catch (PDOException $ex) {
        flash('err', message_erreur_bdd($ex));
    }
    redirect('admin/filieres.php');
}

$edit = null;
if (isset($_GET['edit'])) {
    $st = $pdo->prepare('SELECT * FROM filieres WHERE id = ?');
    $st->execute([(int)$_GET['edit']]);
    $edit = $st->fetch() ?: null;
}
$profs = $pdo->query("SELECT t.id, u.nom, u.prenom FROM enseignants t JOIN users u ON u.id = t.user_id WHERE u.statut = 'actif' ORDER BY u.nom")->fetchAll();
$filieres = $pdo->query(
    'SELECT f.*, (SELECT GROUP_CONCAT(CONCAT(u.prenom, \' \', u.nom) SEPARATOR \', \') FROM (SELECT r.filiere_id, t.user_id FROM responsables_filiere r JOIN enseignants t ON t.id = r.enseignant_id UNION SELECT r.filiere_id, e.user_id FROM responsables_etudiants r JOIN etudiants e ON e.id = r.etudiant_id) x JOIN users u ON u.id = x.user_id WHERE x.filiere_id = f.id) AS responsable, (SELECT COUNT(*) FROM etudiants e WHERE e.filiere_id = f.id) AS nb_etudiants,
                 (SELECT COUNT(*) FROM cours c WHERE c.filiere_id = f.id) AS nb_cours
     FROM filieres f ORDER BY f.code'
)->fetchAll();

$titre_page = 'Filières';
require __DIR__ . '/../includes/header.php';
?>
<div class="card">
  <h2><?= $edit ? 'Modifier la filière' : 'Ajouter une filière' ?></h2>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <div class="form-grid">
      <div><label>Code</label><input name="code" maxlength="20" required value="<?= e($edit['code'] ?? '') ?>" placeholder="SIL"></div>
      <div><label>Nom de la filière</label><input name="nom" maxlength="150" required value="<?= e($edit['nom'] ?? '') ?>"></div>
      <div><label>Frais de scolarité annuels (FCFA)</label><?php if (!empty($edit['id']) && $edit['frais_scolarite'] > 0): ?><small class="aide">Si un échéancier existe, c'est la somme de ses tranches (voir <a href="<?= e(url('admin/tranches.php?filiere=' . (int)$edit['id'])) ?>">Échéancier</a>).</small><?php endif; ?><input type="number" inputmode="numeric" min="0" step="1000" name="frais_scolarite" value="<?= (int)($edit['frais_scolarite'] ?? 0) ?>"></div>
      <div class="full"><p class="aide">Les responsables de filière (2 au maximum) et les délégués se nomment dans <a href="<?= e(url('admin/nominations.php')) ?>">Nominations</a>.</p></div>
      <div class="full"><label>Description (affichée sur le site)</label><textarea name="description" style="min-height:80px"><?= e($edit['description'] ?? '') ?></textarea></div>
    </div>
    <button class="btn" type="submit"><?= icon('check') ?> <?= $edit ? 'Enregistrer' : 'Ajouter' ?></button>
    <?php if ($edit): ?><a class="btn btn-gris" href="<?= e(url('admin/filieres.php')) ?>">Annuler</a><?php endif; ?>
  </form>
</div>

<div class="card">
  <h2>Liste des filières (<?= count($filieres) ?>)</h2>
  <?php if (!$filieres): ?><p class="vide">Aucune filière pour le moment.</p><?php else: ?>
  <div class="table-wrap"><table class="stack">
    <thead><tr><th>Code</th><th>Nom</th><th>Responsable</th><th>Frais / an</th><th>Étudiants</th><th>Cours</th><th></th></tr></thead><tbody>
    <?php foreach ($filieres as $f): ?>
      <tr><td data-label="Code"><b><?= e($f['code']) ?></b></td><td data-label="Nom"><?= e($f['nom']) ?></td><td data-label="Responsable"><?= e($f['responsable'] ?: '—') ?></td><td data-label="Frais / an"><?= e(fcfa($f['frais_scolarite'])) ?></td>
        <td data-label="Étudiants"><?= (int)$f['nb_etudiants'] ?></td><td data-label="Cours"><?= (int)$f['nb_cours'] ?></td>
        <td class="actions"><a class="btn btn-sm btn-gris" href="?edit=<?= (int)$f['id'] ?>"><?= icon('edit') ?> Modifier</a>
          <form method="post" data-confirm="Supprimer la filière <?= e($f['code']) ?> ?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
            <button class="btn btn-sm btn-danger" type="submit"><?= icon('trash') ?></button></form></td></tr>
    <?php endforeach; ?></tbody></table></div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
