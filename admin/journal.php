<?php
/** admin/journal.php — Journal d'audit : qui a fait quoi, quand, depuis quelle adresse IP. */
require_once __DIR__ . '/../includes/auth.php';
$u = require_role('admin');
$pdo = db();
$q = get_str('q'); $page = max(1, (int)get_str('p', '1')); $par = 40;
$where = ''; $params = [];
if ($q !== '') { $where = 'WHERE j.action LIKE ? OR j.details LIKE ? OR us.email LIKE ? OR j.ip LIKE ?'; $params = array_fill(0, 4, "%$q%"); }
$st = $pdo->prepare("SELECT COUNT(*) FROM journal j LEFT JOIN users us ON us.id = j.user_id $where"); $st->execute($params);
$total = (int)$st->fetchColumn();
$st = $pdo->prepare("SELECT j.*, us.email FROM journal j LEFT JOIN users us ON us.id = j.user_id $where ORDER BY j.id DESC LIMIT $par OFFSET " . (($page - 1) * $par));
$st->execute($params);
$lignes = $st->fetchAll();
$pages = max(1, (int)ceil($total / $par));
$bloques = (int)$pdo->query("SELECT COUNT(DISTINCT identifiant) FROM tentatives_connexion WHERE succes = 0 AND cree_le > DATE_SUB(NOW(), INTERVAL 24 HOUR)")->fetchColumn();
$titre_page = 'Journal d\'audit';
require __DIR__ . '/../includes/header.php';
?>
<div class="card">
  <h2><?= icon('shield-check') ?> Journal d'audit</h2>
  <p class="aide"><?= $total ?> événement(s) · <?= $bloques ?> identifiant(s) avec échecs de connexion ces dernières 24 h.</p>
  <form method="get" class="toolbar"><div><label for="q">Rechercher</label><input id="q" name="q" value="<?= e($q) ?>" placeholder="action, email, IP…"></div><div class="fit"><button class="btn" type="submit"><?= icon('search') ?> Filtrer</button></div></form>
  <?php if (!$lignes): ?><p class="vide">Rien à afficher.</p><?php else: ?>
  <div class="table-wrap"><table class="stack"><thead><tr><th>Date</th><th>Utilisateur</th><th>Action</th><th>Détails</th><th>IP</th></tr></thead><tbody>
  <?php foreach ($lignes as $l): ?><tr><td data-label="Date"><?= e(date('d/m/Y H:i', strtotime($l['cree_le']))) ?></td><td data-label="Utilisateur"><?= e($l['email'] ?: '—') ?></td><td data-label="Action"><b><?= e($l['action']) ?></b></td><td data-label="Détails"><?= e($l['details']) ?></td><td data-label="IP"><?= e($l['ip']) ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <div class="btn-row">
    <?php if ($page > 1): ?><a class="btn btn-sm btn-gris" href="?q=<?= urlencode($q) ?>&p=<?= $page - 1 ?>"><?= icon('chevron-l') ?> Précédent</a><?php endif; ?>
    <span class="muted">Page <?= $page ?> / <?= $pages ?></span>
    <?php if ($page < $pages): ?><a class="btn btn-sm btn-gris" href="?q=<?= urlencode($q) ?>&p=<?= $page + 1 ?>">Suivant <?= icon('chevron-r') ?></a><?php endif; ?>
  </div><?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
