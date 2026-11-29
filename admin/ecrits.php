<?php
/** admin/ecrits.php — Rédiger / gérer les écrits du site. Les propositions se valident dans « Validations ». */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/uploads.php';
$u = require_role('admin');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = post('action');
        if ($action === 'save') {
            $id = (int)post('id'); $titre = trim(post('titre')); $cat = post('categorie'); $res = trim(post('resume')); $txt = trim(post('contenu'));
            $auteur = trim(post('auteur_nom')) ?: ($u['prenom'] . ' ' . mb_strtoupper($u['nom']));
            if ($titre === '' || $txt === '') throw new RuntimeException('Titre et texte obligatoires.');
            if (!in_array($cat, CATEGORIES_ECRITS, true)) throw new RuntimeException('Catégorie invalide.');
            if (mb_strlen($txt) > 20000) throw new RuntimeException('Texte trop long (20 000 caractères maximum).');
            $img = null; $ancienne = null;
            if ($id) { $st = $pdo->prepare('SELECT image FROM ecrits WHERE id = ?'); $st->execute([$id]); $ancienne = $st->fetchColumn() ?: null; $img = $ancienne; }
            if (upload_present('image')) { [$img] = enregistrer_image('image', 'ecrits', 1200); }
            if ($id) {
                $pdo->prepare('UPDATE ecrits SET titre=?, categorie=?, resume=?, contenu=?, image=?, auteur_nom=? WHERE id=?')->execute([$titre, $cat, mb_substr($res, 0, 255) ?: null, $txt, $img, mb_substr($auteur, 0, 120), $id]);
                if ($img !== $ancienne) supprimer_fichier($ancienne);
                flash('ok', 'Écrit modifié.');
            } else {
                $pdo->prepare("INSERT INTO ecrits (titre, categorie, resume, contenu, image, auteur_id, auteur_nom, statut) VALUES (?,?,?,?,?,?,?, 'publie')")
                    ->execute([$titre, $cat, mb_substr($res, 0, 255) ?: null, $txt, $img, $u['id'], mb_substr($auteur, 0, 120)]);
                flash('ok', 'Écrit publié.');
            }
            journaliser('ecrit_enregistre', $titre);
        } elseif ($action === 'masquer' || $action === 'publier') {
            $pdo->prepare('UPDATE ecrits SET statut = ? WHERE id = ? AND statut IN (\'publie\',\'refuse\')')->execute([$action === 'publier' ? 'publie' : 'refuse', (int)post('id')]);
            flash('ok', $action === 'publier' ? 'Écrit publié.' : 'Écrit retiré du site.');
        } elseif ($action === 'delete') {
            $st = $pdo->prepare('SELECT image FROM ecrits WHERE id = ?'); $st->execute([(int)post('id')]);
            if (($row = $st->fetch()) !== false) {
                $pdo->prepare('DELETE FROM ecrits WHERE id = ?')->execute([(int)post('id')]);
                supprimer_fichier($row['image']);
                journaliser('ecrit_suppr', '#' . (int)post('id'));
                flash('ok', 'Écrit supprimé.');
            }
        }
    } catch (RuntimeException $ex) {
        flash('err', $ex->getMessage());
    } catch (PDOException $ex) {
        flash('err', message_erreur_bdd($ex));
    }
    redirect('admin/ecrits.php');
}
$edit = null;
if (isset($_GET['edit'])) { $st = $pdo->prepare('SELECT * FROM ecrits WHERE id = ?'); $st->execute([(int)$_GET['edit']]); $edit = $st->fetch() ?: null; }
$liste = $pdo->query("SELECT id, titre, categorie, auteur_nom, statut, cree_le FROM ecrits WHERE statut <> 'attente' ORDER BY cree_le DESC")->fetchAll();
$nb = nb_validations();
$titre_page = 'Écrits';
require __DIR__ . '/../includes/header.php';
?>
<?php if ($nb['ecrits']): ?><div class="alert alert-warn"><?= (int)$nb['ecrits'] ?> écrit(s) proposé(s) attendent ta décision : <a href="<?= e(url('admin/validations.php?t=ecrits')) ?>">les examiner</a>.</div><?php endif; ?>
<div class="card">
  <h2><?= icon('pen') ?> <?= $edit ? 'Modifier l\'écrit' : 'Rédiger un écrit' ?></h2>
  <form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <div class="form-grid">
      <div><label for="titre">Titre</label><input id="titre" name="titre" required maxlength="150" value="<?= e($edit['titre'] ?? '') ?>"></div>
      <div><label for="categorie">Catégorie</label><select id="categorie" name="categorie"><?php foreach (CATEGORIES_ECRITS as $c): ?><option <?= sel($edit['categorie'] ?? '', $c) ?>><?= e($c) ?></option><?php endforeach; ?></select></div>
      <div><label for="auteur_nom">Auteur (vide = toi)</label><input id="auteur_nom" name="auteur_nom" maxlength="120" value="<?= e($edit['auteur_nom'] ?? '') ?>"></div>
      <div><label for="image">Image (facultatif)</label><input type="file" id="image" name="image" accept="image/jpeg,image/png"></div>
      <div class="full"><label for="resume">Résumé</label><input id="resume" name="resume" maxlength="255" value="<?= e($edit['resume'] ?? '') ?>"></div>
      <div class="full"><label for="contenu">Texte</label><textarea id="contenu" name="contenu" required style="min-height:220px"><?= e($edit['contenu'] ?? '') ?></textarea></div>
    </div>
    <button class="btn" type="submit"><?= icon('check') ?> <?= $edit ? 'Enregistrer' : 'Publier' ?></button>
    <?php if ($edit): ?><a class="btn btn-gris" href="<?= e(url('admin/ecrits.php')) ?>">Annuler</a><?php endif; ?>
  </form>
</div>
<div class="card"><h2>Écrits (<?= count($liste) ?>)</h2>
  <?php if (!$liste): ?><p class="vide">Aucun écrit.</p><?php else: ?>
  <div class="table-wrap"><table class="stack"><thead><tr><th>Titre</th><th>Catégorie</th><th>Auteur</th><th>Statut</th><th></th></tr></thead><tbody>
  <?php foreach ($liste as $x): ?><tr><td data-label="Titre"><b><?= e($x['titre']) ?></b></td><td data-label="Catégorie"><?= e($x['categorie']) ?></td><td data-label="Auteur"><?= e($x['auteur_nom']) ?></td>
    <td data-label="Statut"><span class="badge <?= $x['statut'] === 'publie' ? 'badge-ok' : 'badge-ko' ?>"><?= $x['statut'] === 'publie' ? 'Publié' : 'Retiré' ?></span></td>
    <td class="actions"><a class="btn btn-sm btn-gris" href="?edit=<?= (int)$x['id'] ?>"><?= icon('edit') ?></a>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$x['id'] ?>"><input type="hidden" name="action" value="<?= $x['statut'] === 'publie' ? 'masquer' : 'publier' ?>"><button class="btn btn-sm btn-gris" type="submit"><?= $x['statut'] === 'publie' ? 'Retirer' : 'Republier' ?></button></form>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$x['id'] ?>"><input type="hidden" name="action" value="delete"><button class="btn btn-sm btn-danger" type="submit" aria-label="Supprimer"><?= icon('trash') ?></button></form></td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
