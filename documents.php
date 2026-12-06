<?php
/**
 * documents.php — Fichiers PDF / Word partagés.
 *  - admin et secrétariat : publier, supprimer (par classe, filière ou pour tous)
 *  - étudiants : voir et télécharger (sous réserve de la règle « Documents de cours » : scolarité payée)
 *  - enseignants : consultation
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/partage.php';
$u = require_role('etudiant', 'enseignant', 'admin', 'secretaire');
$pdo = db();
$staff = in_array($u['role'], ['admin', 'secretaire'], true);
if (!$staff && !dl_autorise('documents_actif')) { flash('err', 'La rubrique Documents est désactivée.'); redirect(accueil_du_role($u['role'])); }
docs_table();

if ($staff && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = post('action');
        if ($action === 'ajouter') {
            $titre = post('titre'); $fid = (int)post('filiere'); $niv = post('niveau');
            if ($titre === '') throw new RuntimeException('Donne un titre au document.');
            if ($niv !== '' && !in_array($niv, NIVEAUX, true)) throw new RuntimeException('Niveau invalide.');
            if ($fid === 0) $niv = '';
            [$chemin, $ext, $taille, $nom] = docs_enregistrer('fichier');
            $pdo->prepare('INSERT INTO documents_partages (titre, description, filiere_id, niveau, chemin, nom_origine, ext, taille, auteur_id) VALUES (?,?,?,?,?,?,?,?,?)')
                ->execute([mb_substr($titre, 0, 160), mb_substr(post('description'), 0, 400), $fid ?: null, $niv !== '' ? $niv : null, $chemin, $nom, $ext, $taille, $u['id']]);
            journaliser('document_partage', $titre);
            flash('ok', 'Document publié.');
        } elseif ($action === 'supprimer') {
            $st = $pdo->prepare('SELECT chemin FROM documents_partages WHERE id = ?'); $st->execute([(int)post('id')]);
            if ($c = $st->fetchColumn()) { try { supprimer_fichier((string)$c); } catch (Throwable $e) {} }
            $pdo->prepare('DELETE FROM documents_partages WHERE id = ?')->execute([(int)post('id')]);
            flash('ok', 'Document supprimé.');
        }
    } catch (RuntimeException $ex) { flash('err', $ex->getMessage()); }
    catch (PDOException $ex) { flash('err', message_erreur_bdd($ex)); }
    redirect('documents.php');
}

if ($u['role'] === 'etudiant') exiger_acces_scolarite($u, 'cours');
$liste = docs_liste($pdo, $u);
$filieres = $staff ? $pdo->query('SELECT id, code, nom FROM filieres ORDER BY code')->fetchAll() : [];
$peut_dl = $staff || dl_autorise('doc_telechargement') || $u['role'] === 'enseignant';
$titre_page = 'Documents';
require __DIR__ . '/includes/header.php';
?>
<?php if ($staff): ?>
<div class="card">
  <h2><?= icon('upload') ?> Partager un fichier</h2>
  <form method="post" enctype="multipart/form-data" class="grid-form"><?= csrf_field() ?><input type="hidden" name="action" value="ajouter">
    <div><label for="titre">Titre *</label><input id="titre" name="titre" required maxlength="160" placeholder="Ex. Cours de réseaux — chapitre 1"></div>
    <div><label for="description">Description</label><input id="description" name="description" maxlength="400" placeholder="Facultatif"></div>
    <div><label for="filiere">Destinataires</label><select id="filiere" name="filiere"><option value="0">Tous les étudiants</option><?php foreach ($filieres as $f): ?><option value="<?= (int)$f['id'] ?>"><?= e($f['code'] . ' — ' . $f['nom']) ?></option><?php endforeach; ?></select></div>
    <div><label for="niveau">Niveau</label><select id="niveau" name="niveau"><option value="">Tous les niveaux</option><?php foreach (NIVEAUX as $n): ?><option><?= e($n) ?></option><?php endforeach; ?></select></div>
    <div><label for="fichier">Fichier PDF ou Word (.docx) — <?= (int)max(1, min(4, (int)param('doc_max_mo', '4'))) ?> Mo max *</label><input id="fichier" type="file" name="fichier" accept=".pdf,.docx,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document" required></div>
    <div class="fit"><button class="btn" type="submit"><?= icon('upload') ?> Publier</button></div>
  </form>
  <p class="aide">Les étudiants concernés le trouvent dans « Documents ». Pour exiger un paiement avant l'accès : <a href="<?= e(url('admin/parametres.php#finances')) ?>">Paramètres → Scolarité</a> (« Documents de cours »).</p>
</div>
<?php endif; ?>
<div class="card">
  <h2><?= icon('file') ?> Documents partagés</h2>
  <?php if (!$liste): ?><p class="vide">Aucun document pour le moment.</p><?php else: ?>
  <div class="table-wrap"><table class="stack"><thead><tr><th>Document</th><th>Pour</th><th>Taille</th><th>Date</th><th></th></tr></thead><tbody>
  <?php foreach ($liste as $d): ?>
    <tr><td data-label="Document"><b><?= e($d['titre']) ?></b><?php if ($d['description']): ?><br><small><?= e($d['description']) ?></small><?php endif; ?></td>
    <td data-label="Pour"><?= e($d['filiere_id'] ? $d['filiere_code'] . ($d['niveau'] ? ' ' . $d['niveau'] : '') : 'Tous') ?></td>
    <td data-label="Taille"><span class="badge"><?= e(strtoupper($d['ext'])) ?></span> <?= e(docs_taille((int)$d['taille'])) ?></td>
    <td data-label="Date"><?= e(date('d/m/Y', strtotime($d['cree_le']))) ?></td>
    <td class="actions">
      <?php if ($peut_dl): ?><a class="btn btn-sm" href="<?= e(url('fichier_document.php?id=' . (int)$d['id'])) ?>"><?= icon('download') ?> Télécharger</a><?php else: ?><span class="badge">Consultation seule</span><?php endif; ?>
      <?php if ($staff): ?><form method="post" style="display:inline" data-confirm="Supprimer ce document ?"><?= csrf_field() ?><input type="hidden" name="action" value="supprimer"><input type="hidden" name="id" value="<?= (int)$d['id'] ?>"><button class="btn btn-sm btn-danger" type="submit"><?= icon('trash') ?></button></form><?php endif; ?>
    </td></tr>
  <?php endforeach; ?></tbody></table></div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
