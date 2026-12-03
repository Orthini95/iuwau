<?php
/** fil.php — Fil d'actualité : tout le monde (étudiants et enseignants) peut publier, réagir et commenter. */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/uploads.php';
require_once __DIR__ . '/includes/fil.php';
$u = require_role(...fil_roles());
if ($_SERVER['REQUEST_METHOD'] === 'POST') fil_traiter_post($u);
$moi = (int)$u['id'];
$pdo = db();
$avant = (int)get_str('avant');
$par = 12;
$posts = fil_sur(function () use ($pdo, $moi, $avant, $par) {
    $st = $pdo->prepare(fil_select_posts() . 'WHERE p.supprime = 0 ' . ($avant ? 'AND p.id < :avant ' : '') . 'ORDER BY p.id DESC LIMIT ' . ($par + 1));
    $st->bindValue(':moi', $moi, PDO::PARAM_INT);
    if ($avant) $st->bindValue(':avant', $avant, PDO::PARAM_INT);
    $st->execute();
    return $st->fetchAll();
});
$suite = count($posts) > $par; $posts = array_slice($posts, 0, $par);
$comp = fil_compteurs(array_column($posts, 'id'));
$titre_page = 'Fil d\'actualité';
require __DIR__ . '/includes/header.php';
?>
<div class="fil-col">
<?php if (!$avant): ?>
<div class="card fil-compose">
  <form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="action" value="publier">
    <div class="fil-tete"><?= avatar($u) ?><textarea name="texte" rows="2" maxlength="3000" placeholder="Quoi de neuf, <?= e($u['prenom']) ?> ?" aria-label="Publication"></textarea></div>
    <div class="fil-outils">
      <label class="chat-photo" title="Ajouter une photo"><?= icon('camera') ?><input type="file" name="image" accept="image/*"></label>
      <label class="msg-case fil-anon"><input type="checkbox" name="anonyme" value="1"> <?= icon('eye-slash') ?> Anonyme</label>
      <button class="btn btn-sm" type="submit">Publier</button>
    </div>
    <p class="aide fil-note" hidden></p>
    <p class="aide">En mode anonyme, les autres étudiants ne voient pas ton nom, mais l'administration peut le retrouver en cas d'abus. Pas d'insultes ni de contenu illégal.</p>
  </form>
</div>
<?php endif; ?>

<?php if (!$posts): ?><div class="card"><p class="vide">Aucune publication pour le moment. Sois le premier à publier !</p></div><?php endif; ?>
<?php foreach ($posts as $p) echo fil_carte($p, $moi, $comp); ?>
<?php if ($suite): ?><p class="fil-suite"><a class="btn btn-light" href="<?= e(url('fil.php?avant=' . (int)end($posts)['id'])) ?>">Voir plus de publications</a></p><?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
