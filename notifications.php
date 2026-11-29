<?php
/** notifications.php — Notifications personnelles (inscription validée, sanction, paiement...). */
require_once __DIR__ . '/includes/auth.php';
$u = require_login(true);
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (post('action') === 'supprimer_tout') {
        $pdo->prepare('DELETE FROM notifications WHERE user_id = ?')->execute([$u['id']]);
        flash('ok', 'Notifications supprimées.');
    }
    redirect('notifications.php');
}
$st = $pdo->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY cree_le DESC, id DESC LIMIT 60');
$st->execute([$u['id']]);
$liste = $st->fetchAll();
$ids = array_column(array_filter($liste, fn($n) => !$n['lu']), 'id');

$espace = in_array($u['statut'], ['attente', 'refuse'], true) ? 'auth' : $u['role'];
$titre_page = 'Notifications';
if ($espace === 'auth') $main_class = 'wide';
require __DIR__ . '/includes/header.php';
if ($espace === 'auth') echo '<a class="back-link" href="' . e(url('en_attente.php')) . '">' . icon('arrow') . ' Retour</a><div class="auth-card"><h1>Notifications</h1>';
?>
<?php if (!$liste): ?><div class="card"><p class="vide">Aucune notification pour le moment.</p></div><?php else: ?>
  <?php foreach ($liste as $n): ?>
    <div class="notif <?= e($n['type']) ?> <?= $n['lu'] ? '' : 'nouveau' ?>">
      <span class="ic"><?= icon($n['type'] === 'succes' ? 'check' : ($n['type'] === 'alerte' ? 'alert' : 'bell')) ?></span>
      <div><b><?= e($n['titre']) ?></b><p style="margin:2px 0"><?= e($n['message']) ?></p>
        <small><?= e(date('d/m/Y à H:i', strtotime($n['cree_le']))) ?></small>
        <?php if ($n['lien'] && preg_match('#^[a-z_/]+\.php$#', $n['lien'])): ?> · <a href="<?= e(url($n['lien'])) ?>">Ouvrir</a><?php endif; ?></div>
    </div>
  <?php endforeach; ?>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="supprimer_tout"><button class="btn btn-sm btn-gris" type="submit"><?= icon('trash') ?> Tout effacer</button></form>
<?php endif; ?>
<?php
if ($espace === 'auth') echo '</div>';
require __DIR__ . '/includes/footer.php';
// Les notifications affichées sont marquées comme lues APRÈS l'affichage (le badge s'éteint à la page suivante)
if ($ids) {
    $in = implode(',', array_map('intval', $ids));
    $pdo->exec("UPDATE notifications SET lu = 1 WHERE id IN ($in)");
}
