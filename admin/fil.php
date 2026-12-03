<?php
/** admin/fil.php — Modération du fil d'actualité : contenus signalés et publications récentes (auteur réel visible, même si anonyme). */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/uploads.php';
require_once __DIR__ . '/../includes/fil.php';
$u = require_role('admin');
$pdo = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = post('action'); $id = (int)post('id');
    fil_sur(function () use ($pdo, $a, $id, $u) {
        if ($a === 'supprimer_post') { $pdo->prepare('UPDATE fil_posts SET supprime = 1 WHERE id = ?')->execute([$id]); journaliser('fil_suppression', 'post #' . $id, (int)$u['id']); }
        elseif ($a === 'supprimer_com') { $pdo->prepare('UPDATE fil_commentaires SET supprime = 1 WHERE id = ?')->execute([$id]); journaliser('fil_suppression', 'commentaire #' . $id, (int)$u['id']); }
        elseif ($a === 'classer') { $pdo->prepare('UPDATE fil_signalements SET traite = 1 WHERE id = ?')->execute([$id]); }
        elseif ($a === 'avertir') {
            $x = $pdo->prepare('SELECT auteur_id FROM fil_posts WHERE id = ?'); $x->execute([$id]);
            if ($aid = $x->fetchColumn()) notifier((int)$aid, 'Avertissement', 'Une de tes publications ne respecte pas les règles du fil. Merci de rester respectueux.', 'fil.php', 'alerte');
        }
    });
    flash('ok', 'Action effectuée.');
    redirect('admin/fil.php');
}
$d = fil_sur(function () use ($pdo) {
    $sig = $pdo->query("SELECT s.*, ur.prenom AS rp, ur.nom AS rn,
        IF(s.cible='post', (SELECT texte FROM fil_posts WHERE id = s.cible_id), (SELECT texte FROM fil_commentaires WHERE id = s.cible_id)) AS texte,
        IF(s.cible='post', (SELECT CONCAT(u.prenom,' ',u.nom) FROM fil_posts p JOIN users u ON u.id=p.auteur_id WHERE p.id = s.cible_id), (SELECT CONCAT(u.prenom,' ',u.nom) FROM fil_commentaires p JOIN users u ON u.id=p.auteur_id WHERE p.id = s.cible_id)) AS auteur
        FROM fil_signalements s JOIN users ur ON ur.id = s.signale_par ORDER BY s.traite, s.cree_le DESC LIMIT 60")->fetchAll();
    $st = $pdo->prepare(fil_select_posts() . 'WHERE p.supprime = 0 ORDER BY p.id DESC LIMIT 30'); $st->execute([':moi' => 0]);
    return [$sig, $st->fetchAll()];
});
[$sig, $posts] = $d;
$comp = fil_compteurs(array_column($posts, 'id'));
$titre_page = 'Modération du fil';
require __DIR__ . '/../includes/header.php';
?>
<div class="card"><h2><?= icon('alert') ?> Contenus signalés</h2>
  <?php if (!$sig): ?><p class="vide">Aucun signalement.</p><?php endif; ?>
  <?php foreach ($sig as $s): ?>
  <div class="msg-signale<?= $s['traite'] ? ' traite' : '' ?>"><p><b><?= e($s['cible'] === 'post' ? 'Publication' : 'Commentaire') ?> de <?= e((string)$s['auteur']) ?></b> <small>(signalé par <?= e($s['rp'] . ' ' . $s['rn']) ?>)</small></p>
    <blockquote><?= nl2br(e((string)($s['texte'] ?? '[supprimé]'))) ?></blockquote>
    <?php if (!$s['traite']): ?><form method="post" class="msg-btns"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$s['cible_id'] ?>">
      <button class="btn btn-sm btn-danger" name="action" value="<?= $s['cible'] === 'post' ? 'supprimer_post' : 'supprimer_com' ?>" data-confirm="Supprimer ce contenu ?">Supprimer</button></form>
      <form method="post" class="msg-btns mt"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button class="btn btn-sm btn-light" name="action" value="classer">Classer sans suite</button></form>
    <?php else: ?><span class="badge badge-ok">Traité</span><?php endif; ?></div>
  <?php endforeach; ?></div>
<h3 class="fil-titre">Publications récentes</h3>
<div class="fil-col"><?php foreach ($posts as $p): echo fil_carte($p, 0, $comp, true); endforeach; ?></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
