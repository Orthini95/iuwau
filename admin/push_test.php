<?php
/** admin/push_test.php — Vérifie que le serveur sait envoyer des notifications téléphone. */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/webpush.php';
$u = require_role('admin');
$res = wp_autotest();
$nb = 0; $dest = [];
try { wp_table(); $nb = (int)db()->query('SELECT COUNT(*) FROM push_abonnements')->fetchColumn(); $dest = db()->query('SELECT us.role, COUNT(*) n FROM push_abonnements pa JOIN users us ON us.id = pa.user_id GROUP BY us.role')->fetchAll(); } catch (Throwable $e) {}
$titre_page = 'Notifications téléphone';
require __DIR__ . '/../includes/header.php';
?>
<div class="card">
  <h2><?= icon('bell') ?> Test des notifications téléphone</h2>
  <p class="aide">Ces vérifications tournent sur le serveur actuel (Vercel si tu es sur le site en ligne).</p>
  <div class="table-wrap"><table class="stack"><tbody>
  <?php foreach ($res as $k => $v): ?><tr><td data-label="Test"><?= e($k) ?></td><td data-label="Résultat"><?= $v === true ? '<span class="badge badge-ok">OK</span>' : ($v === false ? '<span class="badge badge-ko">ÉCHEC</span>' : e((string)$v)) ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <p>Appareils abonnés : <b><?= $nb ?></b><?php foreach ($dest as $d): ?> · <?= e($d['role']) ?> : <?= (int)$d['n'] ?><?php endforeach; ?></p>
  <p class="aide">Tout est « OK » ? Va dans <a href="<?= e(url('profil.php')) ?>">Mon profil</a> → « Notifications sur mon téléphone » → Activer → Envoyer un test.</p>
</div>
<?php require __DIR__ . '/../includes/footer.php';
