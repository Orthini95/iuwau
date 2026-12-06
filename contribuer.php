<?php
/** contribuer.php — Étudiants et professeurs proposent une photo ou un écrit. Publication après validation de l'administration. */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/uploads.php';
if (($cu = user()) && in_array($cu['role'], ['admin', 'secretaire'], true)) {   // le personnel valide les contributions, il n'en propose pas
    flash('ok', 'Les contributions des étudiants et professeurs se valident depuis ton espace.');
    redirect($cu['role'] === 'admin' ? 'admin/validations.php' : 'dashboard.php');
}
$u = require_role('etudiant', 'enseignant');
$pdo = db();
$ouvert = param_bool('contributions_ouvertes');

$st = $pdo->prepare("SELECT (SELECT COUNT(*) FROM galerie WHERE auteur_id = ? AND statut = 'attente') + (SELECT COUNT(*) FROM ecrits WHERE auteur_id = ? AND statut = 'attente')");
$st->execute([$u['id'], $u['id']]);
$en_attente = (int)$st->fetchColumn();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!$ouvert) throw new RuntimeException('Les contributions sont fermées pour le moment.');
        if ($en_attente >= 5) throw new RuntimeException('Tu as déjà 5 propositions en attente : patiente le temps qu\'elles soient examinées.');
        $type = post('type');
        if ($type === 'photo') {
            $titre = trim(post('titre')); $leg = trim(post('legende')); $cat = post('categorie'); $date = post('date_souvenir') ?: null;
            if ($titre === '' || mb_strlen($titre) > 150) throw new RuntimeException('Donne un titre à ta photo (150 caractères maximum).');
            if (!in_array($cat, CATEGORIES_GALERIE, true)) $cat = 'Souvenirs';
            if ($date && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date > date('Y-m-d'))) throw new RuntimeException('Date invalide.');
            if (!upload_present('image')) throw new RuntimeException('Choisis une photo.');
            [$img, $mini] = enregistrer_image('image', 'galerie', 1600, false, true);
            $pdo->prepare('INSERT INTO galerie (titre, legende, image, miniature, categorie, date_souvenir, auteur_id) VALUES (?,?,?,?,?,?,?)')
                ->execute([$titre, mb_substr($leg, 0, 255) ?: null, $img, $mini, $cat, $date, $u['id']]);
            notifier_admins('Photo à valider', $u['prenom'] . ' ' . $u['nom'] . ' propose « ' . $titre . ' ».', 'admin/validations.php?t=galerie');
        } elseif ($type === 'ecrit') {
            $titre = trim(post('titre')); $cat = post('categorie'); $res = trim(post('resume')); $txt = trim(post('contenu'));
            if ($titre === '' || mb_strlen($titre) > 150) throw new RuntimeException('Donne un titre à ton écrit.');
            if (!in_array($cat, CATEGORIES_ECRITS, true)) throw new RuntimeException('Catégorie invalide.');
            if (mb_strlen($txt) < 80) throw new RuntimeException('Ton texte est trop court (80 caractères minimum).');
            if (mb_strlen($txt) > 20000) throw new RuntimeException('Ton texte est trop long (20 000 caractères maximum).');
            $img = null;
            if (upload_present('image')) [$img] = enregistrer_image('image', 'ecrits', 1200);
            $pdo->prepare('INSERT INTO ecrits (titre, categorie, resume, contenu, image, auteur_id, auteur_nom) VALUES (?,?,?,?,?,?,?)')
                ->execute([$titre, $cat, mb_substr($res, 0, 255) ?: null, $txt, $img, $u['id'], $u['prenom'] . ' ' . mb_strtoupper($u['nom'])]);
            notifier_admins('Écrit à valider', $u['prenom'] . ' ' . $u['nom'] . ' propose « ' . $titre . ' ».', 'admin/validations.php?t=ecrits');
        } else {
            throw new RuntimeException('Action inconnue.');
        }
        journaliser('contribution', $type);
        flash('ok', 'Merci ! Ta proposition sera publiée après validation de l\'administration.');
    } catch (RuntimeException $ex) {
        flash('err', $ex->getMessage());
    } catch (PDOException $ex) {
        flash('err', message_erreur_bdd($ex));
    }
    redirect('contribuer.php');
}

$mes = $pdo->prepare("(SELECT 'Photo' AS genre, titre, statut, motif_refus, cree_le FROM galerie WHERE auteur_id = ?) UNION ALL (SELECT 'Écrit', titre, statut, motif_refus, cree_le FROM ecrits WHERE auteur_id = ?) ORDER BY cree_le DESC LIMIT 20");
$mes->execute([$u['id'], $u['id']]);
$mes = $mes->fetchAll();
$libs = ['attente' => ['En attente', 'badge-warn'], 'publie' => ['Publié', 'badge-ok'], 'refuse' => ['Refusé', 'badge-ko']];

$titre_page = 'Contribuer';
require __DIR__ . '/includes/header.php';
?>
<?php if (!$ouvert): ?><div class="alert alert-info">Les propositions sont fermées pour le moment.</div><?php else: ?>
<div class="alert alert-info">Toute proposition est relue par l'administration avant d'apparaître sur le site officiel. Tu seras notifié(e) de la décision.</div>
<div class="card">
  <h2><?= icon('camera') ?> Proposer une photo souvenir</h2>
  <form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="type" value="photo">
    <div class="form-grid">
      <div><label for="ph_titre">Titre</label><input id="ph_titre" name="titre" required maxlength="150"></div>
      <div><label for="ph_cat">Catégorie</label><select id="ph_cat" name="categorie"><?php foreach (CATEGORIES_GALERIE as $c): ?><option><?= e($c) ?></option><?php endforeach; ?></select></div>
      <div><label for="ph_date">Date du souvenir</label><input type="date" id="ph_date" name="date_souvenir" max="<?= date('Y-m-d') ?>"></div>
      <div><label for="ph_img">Photo (tous formats d’image, 6 Mo max)</label><input type="file" id="ph_img" name="image" accept="image/*" required></div>
      <div class="full"><label for="ph_leg">Légende</label><input id="ph_leg" name="legende" maxlength="255"></div>
    </div>
    <button class="btn" type="submit"><?= icon('upload') ?> Envoyer pour validation</button>
  </form>
</div>
<div class="card">
  <h2><?= icon('pen') ?> Proposer un écrit</h2>
  <form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="type" value="ecrit">
    <div class="form-grid">
      <div><label for="ec_titre">Titre</label><input id="ec_titre" name="titre" required maxlength="150"></div>
      <div><label for="ec_cat">Catégorie</label><select id="ec_cat" name="categorie"><?php foreach (CATEGORIES_ECRITS as $c): ?><option><?= e($c) ?></option><?php endforeach; ?></select></div>
      <div class="full"><label for="ec_res">Résumé (une phrase)</label><input id="ec_res" name="resume" maxlength="255"></div>
      <div class="full"><label for="ec_txt">Texte</label><textarea id="ec_txt" name="contenu" required minlength="80" maxlength="20000" style="min-height:200px"></textarea></div>
      <div class="full"><label for="ec_img">Image d'illustration (facultatif)</label><input type="file" id="ec_img" name="image" accept="image/*"></div>
    </div>
    <button class="btn" type="submit"><?= icon('upload') ?> Envoyer pour validation</button>
  </form>
</div>
<?php endif; ?>
<?php if ($mes): ?>
<div class="card"><h2>Mes propositions</h2>
  <div class="table-wrap"><table class="stack"><thead><tr><th>Type</th><th>Titre</th><th>Date</th><th>Statut</th></tr></thead><tbody>
  <?php foreach ($mes as $m): ?><tr><td data-label="Type"><?= e($m['genre']) ?></td><td data-label="Titre"><?= e($m['titre']) ?><?= $m['motif_refus'] ? '<br><small class="muted">Motif : ' . e($m['motif_refus']) . '</small>' : '' ?></td>
    <td data-label="Date"><?= e(date('d/m/Y', strtotime($m['cree_le']))) ?></td><td data-label="Statut"><span class="badge <?= $libs[$m['statut']][1] ?>"><?= e($libs[$m['statut']][0]) ?></span></td></tr><?php endforeach; ?>
  </tbody></table></div></div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
