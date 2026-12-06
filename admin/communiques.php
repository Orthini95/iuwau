<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/vues.php';
$u = require_role('admin');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = post('action');
        if ($action === 'save') {
            $id = (int)post('id'); $titre = post('titre'); $contenu = post('contenu'); $cible = post('cible'); $urgent = isset($_POST['urgent']) ? 1 : 0;
            if ($titre === '' || $contenu === '') throw new RuntimeException('Le titre et le contenu sont obligatoires.');
            if (!in_array($cible, ['tous', 'etudiants', 'enseignants'], true)) throw new RuntimeException('Destinataires invalides.');
            if ($id > 0) {
                $pdo->prepare('UPDATE communiques SET titre=?, contenu=?, cible=?, urgent=? WHERE id=?')->execute([$titre, $contenu, $cible, $urgent, $id]);
                flash('ok', 'Communiqué modifié.');
            } else {
                $pdo->prepare('INSERT INTO communiques (titre, contenu, cible, urgent, auteur_id) VALUES (?,?,?,?,?)')->execute([$titre, $contenu, $cible, $urgent, $u['id']]);
                require_once __DIR__ . '/../includes/webpush.php';
                push_annonce($cible, ($urgent ? '🔴 ' : '') . $titre, $contenu);
                flash('ok', 'Communiqué publié : il apparaît maintenant dans l\'espace des destinataires.');
            }
        } elseif ($action === 'delete') {
            $pdo->prepare('DELETE FROM communiques WHERE id = ?')->execute([(int)post('id')]);
            flash('ok', 'Communiqué supprimé.');
        }
    } catch (RuntimeException $ex) {
        flash('err', $ex->getMessage());
    } catch (PDOException $ex) {
        flash('err', message_erreur_bdd($ex));
    }
    redirect('admin/communiques.php');
}

$edit = null;
if (isset($_GET['edit'])) {
    $st = $pdo->prepare('SELECT * FROM communiques WHERE id = ?');
    $st->execute([(int)$_GET['edit']]);
    $edit = $st->fetch() ?: null;
}
comm_colonnes();
$liste = $pdo->query("SELECT c.*, CONCAT(us.prenom, ' ', us.nom) AS auteur_nom, us.role AS auteur_role FROM communiques c LEFT JOIN users us ON us.id = c.auteur_id ORDER BY c.cree_le DESC, c.id DESC LIMIT 100")->fetchAll();

$titre_page = 'Communiqués';
require __DIR__ . '/../includes/header.php';
?>
<div class="card">
  <h2><?= icon('bell') ?> <?= $edit ? 'Modifier le communiqué' : 'Publier un communiqué' ?></h2>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <div class="form-grid">
      <div class="full"><label>Titre</label><input name="titre" required maxlength="150" value="<?= e($edit['titre'] ?? '') ?>"></div>
      <div class="full"><label>Contenu</label><textarea name="contenu" required><?= e($edit['contenu'] ?? '') ?></textarea></div>
      <div><label>Destinataires</label><select name="cible">
        <option value="tous" <?= sel($edit['cible'] ?? 'tous', 'tous') ?>>Tout le monde</option>
        <option value="etudiants" <?= sel($edit['cible'] ?? '', 'etudiants') ?>>Étudiants uniquement</option>
        <option value="enseignants" <?= sel($edit['cible'] ?? '', 'enseignants') ?>>Professeurs uniquement</option></select></div>
      <div style="display:flex;align-items:flex-end"><label class="check"><input type="checkbox" name="urgent" value="1" <?= !empty($edit['urgent']) ? 'checked' : '' ?>> Marquer comme urgent</label></div>
    </div>
    <button class="btn" type="submit"><?= icon('check') ?> <?= $edit ? 'Enregistrer' : 'Publier' ?></button>
    <?php if ($edit): ?><a class="btn btn-gris" href="<?= e(url('admin/communiques.php')) ?>">Annuler</a><?php endif; ?>
  </form>
</div>

<h2>Communiqués publiés (<?= count($liste) ?>)</h2>
<?php if (!$liste): ?><div class="card"><p class="vide">Aucun communiqué.</p></div><?php endif; ?>
<?php foreach ($liste as $c): ?>
  <?php afficher_communiques([$c]); ?>
  <div class="btn-row" style="margin:-6px 0 18px">
    <a class="btn btn-sm btn-gris" href="?edit=<?= (int)$c['id'] ?>"><?= icon('edit') ?> Modifier</a>
    <form method="post" data-confirm="Supprimer ce communiqué ?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn btn-sm btn-danger" type="submit"><?= icon('trash') ?> Supprimer</button></form>
  </div>
<?php endforeach; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
