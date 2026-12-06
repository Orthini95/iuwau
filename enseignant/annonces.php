<?php
/** enseignant/annonces.php — Le responsable de filière envoie des annonces aux étudiants de SA filière (toute la filière ou un niveau). */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/vues.php';
require_once __DIR__ . '/../includes/webpush.php';
$u = require_role('enseignant', 'etudiant');
require_responsable();
$pdo = db();
$fils = filieres_du_responsable((int)$u['id']);
$ids = array_map('intval', array_column($fils, 'id'));
comm_colonnes();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = post('action');
        if ($action === 'annonce') {
            $f = (int)post('filiere'); $niv = post('niveau');
            if (!in_array($f, $ids, true)) throw new RuntimeException('Tu ne peux écrire qu\'aux étudiants de ta filière.');
            if ($niv !== '' && !in_array($niv, NIVEAUX, true)) throw new RuntimeException('Niveau invalide.');
            $titre = trim(post('titre')); $txt = trim(post('contenu'));
            if ($titre === '' || mb_strlen($titre) > 150) throw new RuntimeException('Donne un titre (150 caractères maximum).');
            if (mb_strlen($txt) < 5 || mb_strlen($txt) > 2000) throw new RuntimeException('Le message doit faire de 5 à 2000 caractères.');
            $n = $pdo->prepare('SELECT COUNT(*) FROM communiques WHERE auteur_id = ? AND cree_le > DATE_SUB(NOW(), INTERVAL 1 DAY)'); $n->execute([$u['id']]);
            if ($n->fetchColumn() >= 10) throw new RuntimeException('Limite atteinte : 10 annonces par jour.');
            $urg = isset($_POST['urgent']) ? 1 : 0;
            $pdo->prepare('INSERT INTO communiques (titre, contenu, cible, urgent, auteur_id, filiere_id, niveau) VALUES (?,?,?,?,?,?,?)')
                ->execute([$titre, $txt, 'etudiants', $urg, $u['id'], $f, $niv !== '' ? $niv : null]);
            journaliser('annonce_responsable', $titre);
            push_annonce('etudiants', ($urg ? '🔴 ' : '') . 'Annonce de ta filière : ' . $titre, $txt, $f, $niv !== '' ? $niv : null);
            flash('ok', 'Annonce envoyée aux étudiants concernés.');
        } elseif ($action === 'supprimer') {
            $pdo->prepare('DELETE FROM communiques WHERE id = ? AND auteur_id = ?')->execute([(int)post('id'), $u['id']]);
            flash('ok', 'Annonce supprimée.');
        }
    } catch (RuntimeException $ex) {
        flash('err', $ex->getMessage());
    }
    redirect('enseignant/annonces.php');
}

$mes = $pdo->prepare("SELECT c.*, f.code FROM communiques c LEFT JOIN filieres f ON f.id = c.filiere_id WHERE c.auteur_id = ? ORDER BY c.cree_le DESC LIMIT 30");
$mes->execute([$u['id']]);
$mes = $mes->fetchAll();
$titre_page = 'Annonces de ma filière';
require __DIR__ . '/../includes/header.php';
?>
<div class="card">
  <h2><?= icon('bell') ?> Annoncer aux étudiants de ma filière</h2>
  <p class="aide">Seuls les étudiants de <?= e(implode(', ', array_column($fils, 'code'))) ?> la voient (et reçoivent la notification sur leur téléphone s'ils l'ont activée).</p>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="annonce">
    <div class="form-grid">
      <div class="full"><label for="t">Titre</label><input id="t" name="titre" required maxlength="150"></div>
      <div class="full"><label for="c">Message</label><textarea id="c" name="contenu" required minlength="5" maxlength="2000" style="min-height:110px"></textarea></div>
      <div><label for="f">Filière</label><select id="f" name="filiere"><?php foreach ($fils as $f): ?><option value="<?= (int)$f['id'] ?>"><?= e($f['code'] . ' — ' . $f['nom']) ?></option><?php endforeach; ?></select></div>
      <div><label for="n">Niveau</label><select id="n" name="niveau"><option value="">Toute la filière</option><?php foreach (NIVEAUX as $nv): ?><option><?= e($nv) ?></option><?php endforeach; ?></select></div>
      <div style="display:flex;align-items:flex-end"><label class="check"><input type="checkbox" name="urgent" value="1"> Urgent</label></div>
    </div>
    <button class="btn" type="submit"><?= icon('upload') ?> Envoyer</button>
  </form>
</div>
<h2>Mes annonces (<?= count($mes) ?>)</h2>
<?php if (!$mes): ?><div class="card"><p class="vide">Aucune annonce envoyée.</p></div><?php endif; ?>
<?php foreach ($mes as $c): ?>
  <?php afficher_communiques([$c]); ?>
  <div class="btn-row" style="margin:-6px 0 18px"><form method="post" data-confirm="Supprimer cette annonce ?"><?= csrf_field() ?><input type="hidden" name="action" value="supprimer"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><button class="btn btn-sm btn-danger" type="submit"><?= icon('trash') ?> Supprimer</button></form></div>
<?php endforeach; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
