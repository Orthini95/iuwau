<?php
/** membre.php — Page publique d'un membre : infos selon sa confidentialité + ses publications (hors anonymes). */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/uploads.php';
require_once __DIR__ . '/includes/fil.php';
$u = require_role(...fil_roles());
if ($_SERVER['REQUEST_METHOD'] === 'POST') fil_traiter_post($u);
$moi = (int)$u['id'];
$uid = (int)get_str('id');
$m = fil_sur(fn() => fil_profil($uid, $moi));
if (!$m) { flash('err', 'Profil introuvable.'); redirect('fil.php'); }
$soi = $uid === $moi;
$rel = (!$soi && $u['role'] === 'etudiant' && $m['role'] === 'etudiant') ? msg_relation($moi, $uid) : null;
$st = db()->prepare(fil_select_posts() . 'WHERE p.supprime = 0 AND p.anonyme = 0 AND p.auteur_id = :a ORDER BY p.id DESC LIMIT 30');
$st->execute([':moi' => $moi, ':a' => $uid]);
$posts = $st->fetchAll();
$comp = fil_compteurs(array_column($posts, 'id'));
$titre_page = $m['prenom'] . ' ' . $m['nom'];
require __DIR__ . '/includes/header.php';
?>
<div class="fil-col">
<div class="card membre-tete">
  <?= avatar($m, 'avatar-grand') ?>
  <div class="msg-qui"><h2><?= e($m['prenom'] . ' ' . $m['nom']) ?></h2><small><?= $m['role'] === 'enseignant' ? 'Enseignant' : 'Étudiant(e)' ?> · IUWAU</small></div>
  <?php if ($soi): ?><a class="btn btn-sm" href="<?= e(url('ma_page.php')) ?>"><?= icon('edit') ?> Modifier ma page</a>
  <?php elseif ($rel !== null): ?>
    <form method="post" action="<?= e(url('etudiant/messages.php')) ?>" class="msg-btns"><?= csrf_field() ?><input type="hidden" name="cible" value="<?= $uid ?>">
      <?php if ($rel === ''): ?><button class="btn btn-sm" name="action" value="demander"><?= icon('user-plus') ?> Ajouter</button>
      <?php elseif ($rel === 'amis'): ?><button class="btn btn-sm" name="action" value="ouvrir"><?= icon('chat') ?> Écrire</button>
      <?php elseif ($rel === 'envoyee'): ?><span class="badge badge-warn">Demande envoyée</span>
      <?php elseif ($rel === 'recue'): ?><button class="btn btn-sm" name="action" value="accepter">Accepter</button><?php endif; ?></form>
  <?php endif; ?>
</div>
<?php if ($m['champs']): ?><div class="card"><dl class="membre-infos"><?php foreach ($m['champs'] as $k => $v): ?><dt><?= e($k) ?></dt><dd><?= nl2br(e($v)) ?></dd><?php endforeach; ?></dl></div><?php endif; ?>
<h3 class="fil-titre">Publications</h3>
<?php if (!$posts): ?><div class="card"><p class="vide">Aucune publication pour le moment.</p></div><?php endif; ?>
<?php foreach ($posts as $p) echo fil_carte($p, $moi, $comp); ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
