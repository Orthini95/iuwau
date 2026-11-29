<?php
require_once __DIR__ . '/../includes/auth.php';
$u = require_role('etudiant');
$pdo = db();
$eid = etudiant_id_connecte();

$st = $pdo->prepare(
    "SELECT c.code, c.intitule, COUNT(p.id) AS total,
            SUM(p.statut = 'present') AS nb_p, SUM(p.statut = 'absent') AS nb_a,
            SUM(p.statut = 'retard') AS nb_r, SUM(p.statut = 'excuse') AS nb_e
     FROM presences p JOIN fiches_presence f ON f.id = p.fiche_id JOIN cours c ON c.id = f.cours_id
     WHERE p.etudiant_id = ? GROUP BY c.id, c.code, c.intitule ORDER BY c.code"
);
$st->execute([$eid]);
$resume = $st->fetchAll();

$st = $pdo->prepare(
    'SELECT f.date_seance, c.code, c.intitule, p.statut
     FROM presences p JOIN fiches_presence f ON f.id = p.fiche_id JOIN cours c ON c.id = f.cours_id
     WHERE p.etudiant_id = ? ORDER BY f.date_seance DESC, c.code LIMIT 15'
);
$st->execute([$eid]);
$dernieres = $st->fetchAll();
$classe_statut = ['present' => 'badge-ok', 'absent' => 'badge-ko', 'retard' => 'badge-warn', 'excuse' => ''];

$st = $pdo->prepare('SELECT type, gravite, description, date_faits FROM surveillance WHERE etudiant_id = ? AND visible_etudiant = 1 ORDER BY date_faits DESC LIMIT 10');
$st->execute([$eid]);
$observations = $st->fetchAll();
$titre_page = 'Mes présences';
require __DIR__ . '/../includes/header.php';
?>
<div class="card">
  <h2><?= icon('check-sq') ?> Bilan par cours</h2>
  <?php if (!$resume): ?><p class="vide">Aucune fiche de présence enregistrée pour toi pour le moment.</p><?php else: ?>
  <div class="table-wrap"><table class="stack">
    <thead><tr><th>Cours</th><th>Séances</th><th>Présent</th><th>Retard</th><th>Absent</th><th>Excusé</th><th>Taux</th></tr></thead><tbody>
    <?php foreach ($resume as $r): $taux = $r['total'] > 0 ? (int)round(($r['nb_p'] + $r['nb_r']) * 100 / $r['total']) : 0; ?>
      <tr><td data-label="Cours"><b><?= e($r['code']) ?></b> <?= e($r['intitule']) ?></td><td data-label="Séances"><?= (int)$r['total'] ?></td>
        <td data-label="Présent"><?= (int)$r['nb_p'] ?></td><td data-label="Retard"><?= (int)$r['nb_r'] ?></td>
        <td data-label="Absent"><?= (int)$r['nb_a'] ?></td><td data-label="Excusé"><?= (int)$r['nb_e'] ?></td>
        <td data-label="Taux"><span class="badge <?= $taux >= 80 ? 'badge-ok' : ($taux >= 60 ? 'badge-warn' : 'badge-ko') ?>"><?= $taux ?> %</span></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <p class="aide mt">Taux de présence = (présences + retards) ÷ nombre de séances.</p>
  <?php endif; ?>
</div>

<?php if ($dernieres): ?>
<div class="card">
  <h2><?= icon('clock') ?> Dernières séances</h2>
  <div class="table-wrap"><table class="stack">
    <thead><tr><th>Date</th><th>Cours</th><th>Statut</th></tr></thead><tbody>
    <?php foreach ($dernieres as $d): ?>
      <tr><td data-label="Date"><?= e(date_fr($d['date_seance'])) ?></td><td data-label="Cours"><?= e($d['code'] . ' — ' . $d['intitule']) ?></td>
        <td data-label="Statut"><span class="badge <?= $classe_statut[$d['statut']] ?>"><?= e(STATUTS_PRESENCE[$d['statut']]) ?></span></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
</div>
<?php endif; ?>
<?php if ($observations): ?>
<div class="card"><h2><?= icon('eye') ?> Observations de la direction</h2>
  <?php foreach ($observations as $o): ?><div class="obs <?= e($o['gravite']) ?>"><div><span class="badge <?= $o['type'] === 'felicitation' ? 'badge-ok' : 'badge-warn' ?>"><?= e(TYPES_INCIDENT[$o['type']] ?? $o['type']) ?></span> <small><?= e(date_fr($o['date_faits'])) ?></small><p style="margin:4px 0"><?= nl2br(e($o['description'])) ?></p></div></div><?php endforeach; ?>
</div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
