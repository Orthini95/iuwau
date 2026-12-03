<?php
/** fil.php — Fil d'actualité : tout le monde (étudiants et enseignants) peut publier, réagir et commenter. */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/uploads.php';
require_once __DIR__ . '/includes/fil.php';
require_once __DIR__ . '/includes/vues.php';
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
$suggestions = []; $annonces = [];
if (!$avant) {
    if ($u['role'] === 'etudiant') {
        $sg = $pdo->prepare("SELECT u.id, u.nom, u.prenom, u.photo FROM users u JOIN etudiants e ON e.user_id = u.id
            WHERE e.filiere_id = (SELECT filiere_id FROM etudiants WHERE user_id = :moi) AND u.id <> :moi2 AND u.statut = 'actif'
              AND NOT EXISTS (SELECT 1 FROM amities a WHERE (a.demandeur_id = u.id AND a.destinataire_id = :moi3) OR (a.demandeur_id = :moi4 AND a.destinataire_id = u.id))
            ORDER BY RAND() LIMIT 8");
        try { $sg->execute([':moi' => $moi, ':moi2' => $moi, ':moi3' => $moi, ':moi4' => $moi]); $suggestions = $sg->fetchAll(); } catch (Throwable $e) { $suggestions = []; }
    }
    $cb = cibles_role($u['role']);
    $an = $pdo->prepare('SELECT id, titre, urgent, cree_le FROM communiques WHERE cible IN (' . implode(',', array_fill(0, count($cb), '?')) . ') ORDER BY cree_le DESC, id DESC LIMIT 3');
    $an->execute($cb); $annonces = $an->fetchAll();
}
$bloc_suggestions = function (bool $bande) use ($suggestions): string {
    if (!$suggestions) return '';
    $h = '<section class="card fil-sugg' . ($bande ? ' fil-sugg-mobile' : '') . '"><h2>' . icon('users') . ' Camarades de ta filière</h2><div class="' . ($bande ? 'fil-sugg-bande' : 'fil-sugg-liste') . '">';
    foreach ($suggestions as $x) $h .= '<a class="fil-sugg-item" href="' . e(url('membre.php?id=' . (int)$x['id'])) . '">' . avatar($x) . '<span><b>' . e($x['prenom']) . '</b><small>' . e($x['nom']) . '</small></span></a>';
    return $h . '</div></section>';
};
$bloc_annonces = function () use ($annonces): string {
    if (!$annonces) return '';
    $h = '<section class="card fil-annonces"><h2>' . icon('bell') . ' Annonces de l\'université</h2>';
    foreach ($annonces as $a) $h .= '<a href="' . e(url('communiques.php')) . '" class="fil-annonce"><b>' . ($a['urgent'] ? '<span class="badge badge-ko">Urgent</span> ' : '') . e($a['titre']) . '</b><small>' . e(fil_ago($a['cree_le'])) . '</small></a>';
    return $h . '</section>';
};
$titre_page = 'Fil d\'actualité';
require __DIR__ . '/includes/header.php';
?>
<div class="fil-layout">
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
<?= $bloc_suggestions(true) ?>
<?php endif; ?>

<?php if (!$posts): ?><div class="card"><p class="vide">Aucune publication pour le moment. Sois le premier à publier !</p></div><?php endif; ?>
<?php foreach ($posts as $p) echo fil_carte($p, $moi, $comp); ?>
<?php if ($suite): ?><p class="fil-suite"><a class="btn btn-light" href="<?= e(url('fil.php?avant=' . (int)end($posts)['id'])) ?>">Voir plus de publications</a></p><?php endif; ?>
</div>
<aside class="fil-aside">
  <a class="card fil-moi" href="<?= e(url('membre.php?id=' . $moi)) ?>"><?= avatar($u, 'avatar-grand') ?><span><b><?= e($u['prenom'] . ' ' . $u['nom']) ?></b><small>Voir ma page</small></span></a>
  <?= $bloc_annonces() ?>
  <?= $bloc_suggestions(false) ?>
  <?php if ($u['role'] === 'etudiant'): ?><a class="card fil-raccourci" href="<?= e(url('etudiant/messages.php')) ?>"><?= icon('chat') ?> Mes messages</a><?php endif; ?>
</aside>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
