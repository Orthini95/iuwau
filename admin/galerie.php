<?php
/** admin/galerie.php — Gérer la galerie : ajouter (publié directement), dépublier, supprimer. Les propositions se valident dans « Validations ». */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/uploads.php';
$u = require_role('admin');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = post('action');
        if ($action === 'add') {
            $titre = trim(post('titre')); $cat = post('categorie'); $date = post('date_souvenir') ?: null;
            if ($titre === '' || mb_strlen($titre) > 150) throw new RuntimeException('Titre obligatoire (150 caractères maximum).');
            if (!in_array($cat, CATEGORIES_GALERIE, true)) $cat = 'Souvenirs';
            if ($date && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || strtotime($date) === false)) throw new RuntimeException('Date invalide.');
            if (!upload_present('image')) throw new RuntimeException('Choisis une photo.');
            [$img, $mini] = enregistrer_image('image', 'galerie', 1600, false, true);
            $pdo->prepare("INSERT INTO galerie (titre, legende, image, miniature, categorie, date_souvenir, statut, auteur_id) VALUES (?,?,?,?,?,?, 'publie', ?)")
                ->execute([$titre, mb_substr(trim(post('legende')), 0, 255) ?: null, $img, $mini, $cat, $date, $u['id']]);
            journaliser('galerie_ajout', $titre);
            flash('ok', 'Photo publiée.');
        } elseif ($action === 'masquer' || $action === 'publier') {
            $pdo->prepare('UPDATE galerie SET statut = ? WHERE id = ? AND statut IN (\'publie\',\'refuse\')')->execute([$action === 'publier' ? 'publie' : 'refuse', (int)post('id')]);
            flash('ok', $action === 'publier' ? 'Photo publiée.' : 'Photo retirée du site.');
        } elseif ($action === 'delete') {
            $st = $pdo->prepare('SELECT image, miniature FROM galerie WHERE id = ?'); $st->execute([(int)post('id')]);
            if ($g = $st->fetch()) {
                $pdo->prepare('DELETE FROM galerie WHERE id = ?')->execute([(int)post('id')]);
                supprimer_fichier($g['image']); supprimer_fichier($g['miniature']);
                journaliser('galerie_suppr', '#' . (int)post('id'));
                flash('ok', 'Photo supprimée.');
            }
        }
    } catch (RuntimeException $ex) {
        flash('err', $ex->getMessage());
    } catch (PDOException $ex) {
        flash('err', message_erreur_bdd($ex));
    }
    redirect('admin/galerie.php');
}
$liste = $pdo->query("SELECT * FROM galerie WHERE statut <> 'attente' ORDER BY cree_le DESC")->fetchAll();
$nb = nb_validations();
$titre_page = 'Galerie';
require __DIR__ . '/../includes/header.php';
?>
<?php if ($nb['galerie']): ?><div class="alert alert-warn"><?= (int)$nb['galerie'] ?> photo(s) proposée(s) attendent ta décision : <a href="<?= e(url('admin/validations.php?t=galerie')) ?>">les examiner</a>.</div><?php endif; ?>
<div class="card">
  <h2><?= icon('camera') ?> Ajouter une photo</h2>
  <form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="action" value="add">
    <div class="form-grid">
      <div><label for="titre">Titre</label><input id="titre" name="titre" required maxlength="150"></div>
      <div><label for="categorie">Catégorie</label><select id="categorie" name="categorie"><?php foreach (CATEGORIES_GALERIE as $c): ?><option><?= e($c) ?></option><?php endforeach; ?></select></div>
      <div><label for="date_souvenir">Date du souvenir</label><input type="date" id="date_souvenir" name="date_souvenir"></div>
      <div><label for="image">Photo (JPG ou PNG)</label><input type="file" id="image" name="image" accept="image/jpeg,image/png" required></div>
      <div class="full"><label for="legende">Légende</label><input id="legende" name="legende" maxlength="255"></div>
    </div>
    <button class="btn" type="submit"><?= icon('upload') ?> Publier</button>
  </form>
</div>
<div class="card"><h2>Photos (<?= count($liste) ?>)</h2>
  <?php if (!$liste): ?><p class="vide">Aucune photo.</p><?php else: ?>
  <div class="gallery">
    <?php foreach ($liste as $g): ?>
      <div class="card" style="padding:8px;margin:0">
        <img src="<?= e(upload_url($g['miniature'])) ?>" alt="" style="width:100%;aspect-ratio:4/3;object-fit:cover;border-radius:12px">
        <p style="margin:6px 2px"><b><?= e($g['titre']) ?></b><br><span class="badge <?= $g['statut'] === 'publie' ? 'badge-ok' : 'badge-ko' ?>"><?= $g['statut'] === 'publie' ? 'Publiée' : 'Retirée' ?></span></p>
        <div class="btn-row" style="margin:0">
          <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$g['id'] ?>"><input type="hidden" name="action" value="<?= $g['statut'] === 'publie' ? 'masquer' : 'publier' ?>"><button class="btn btn-sm btn-gris" type="submit"><?= $g['statut'] === 'publie' ? 'Retirer' : 'Republier' ?></button></form>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$g['id'] ?>"><input type="hidden" name="action" value="delete"><button class="btn btn-sm btn-danger" type="submit" aria-label="Supprimer"><?= icon('trash') ?></button></form>
        </div>
      </div>
    <?php endforeach; ?>
  </div><?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
