<?php
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)post('id');
    $action = post('action');
    if ($action === 'lu') $pdo->prepare('UPDATE messages_contact SET lu = 1 - lu WHERE id = ?')->execute([$id]);
    elseif ($action === 'tout_lu') { $pdo->exec('UPDATE messages_contact SET lu = 1'); flash('ok', 'Tous les messages sont marqués comme lus.'); }
    elseif ($action === 'delete') { $pdo->prepare('DELETE FROM messages_contact WHERE id = ?')->execute([$id]); flash('ok', 'Message supprimé.'); }
    redirect('admin/messages.php');
}
$messages = $pdo->query('SELECT * FROM messages_contact ORDER BY lu ASC, cree_le DESC, id DESC LIMIT 100')->fetchAll();

$titre_page = 'Messages reçus';
require __DIR__ . '/../includes/header.php';
?>
<?php if (!$messages): ?><div class="card"><p class="vide">Aucun message reçu pour le moment.</p></div><?php else: ?>
<form method="post" style="margin-bottom:14px"><?= csrf_field() ?><input type="hidden" name="action" value="tout_lu"><button class="btn btn-sm btn-gris" type="submit"><?= icon('check') ?> Tout marquer comme lu</button></form>
<?php foreach ($messages as $m): ?>
  <article class="comm <?= $m['lu'] ? '' : 'nouveau' ?>">
    <h3><?= e($m['sujet']) ?></h3>
    <div class="date"><?= e($m['nom']) ?> · <?= e($m['email']) ?> · <?= e(date('d/m/Y à H:i', strtotime($m['cree_le']))) ?> <?= $m['lu'] ? '' : '<span class="badge badge-ok">Nouveau</span>' ?></div>
    <p><?= e($m['message']) ?></p>
    <div class="btn-row mt">
      <a class="btn btn-sm" href="mailto:<?= e($m['email']) ?>?subject=<?= e(rawurlencode('Re: ' . $m['sujet'])) ?>"><?= icon('mail') ?> Répondre</a>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="lu"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><button class="btn btn-sm btn-gris" type="submit"><?= $m['lu'] ? 'Marquer non lu' : 'Marquer lu' ?></button></form>
      <form method="post" data-confirm="Supprimer ce message ?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$m['id'] ?>"><button class="btn btn-sm btn-danger" type="submit"><?= icon('trash') ?></button></form>
    </div>
  </article>
<?php endforeach; endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
