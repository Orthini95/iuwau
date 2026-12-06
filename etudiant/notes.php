<?php
require_once __DIR__ . '/../includes/auth.php';
$u = require_role('etudiant');
$pdo = db();
$eid = etudiant_id_connecte();
exiger_acces_scolarite($u, 'notes');

$semestre = get_str('s', 'S1');
if (!in_array($semestre, SEMESTRES, true)) $semestre = 'S1';
$d = bulletin_data($pdo, $eid, $semestre);

$titre_page = 'Mes notes';
require __DIR__ . '/../includes/header.php';
if (!param_bool('notes_publiees')) {
    echo '<div class="card"><p class="vide">Les notes ne sont pas encore publiées. Reviens bientôt.</p></div>';
    require __DIR__ . '/../includes/footer.php';
    exit;
}
?>
<div class="tabs">
  <?php foreach (SEMESTRES as $s): ?><a class="<?= $s === $semestre ? 'on' : '' ?>" href="?s=<?= e($s) ?>">Semestre <?= e(substr($s, 1)) ?></a><?php endforeach; ?>
</div>

<div class="grid">
  <div class="stat"><span class="ic"><?= icon('book') ?></span><div><div class="n"><?= $d['moyenne'] !== null ? e(nombre_fr($d['moyenne'])) : '—' ?></div><div class="l">Moyenne du semestre / 20</div></div></div>
  <div class="stat"><span class="ic"><?= icon('award') ?></span><div><div class="n"><?= e($d['mention']) ?></div><div class="l">Mention</div></div></div>
  <div class="stat"><span class="ic"><?= icon('star') ?></span><div><div class="n"><?= $d['rang'] !== null ? $d['rang'] . '<small style="font-size:.6em"> / ' . $d['effectif'] . '</small>' : '—' ?></div><div class="l">Rang dans la classe</div></div></div>
  <div class="stat"><span class="ic"><?= icon('check') ?></span><div><div class="n"><?= (int)$d['credits_valides'] ?><small style="font-size:.6em"> / <?= (int)$d['credits_total'] ?></small></div><div class="l">Crédits validés</div></div></div>
</div>

<div class="card">
  <h2><?= icon('file') ?> Relevé du semestre <?= e(substr($semestre, 1)) ?></h2>
  <?php if (!$d['lignes']): ?><p class="vide">Aucun cours n'est encore défini pour ce semestre.</p><?php else: ?>
  <div class="table-wrap"><table class="stack">
    <thead><tr><th>Code</th><th>Cours</th><th>Crédits</th><th>CC</th><th>Examen</th><th>Moyenne</th><th>Résultat</th></tr></thead>
    <tbody>
    <?php foreach ($d['lignes'] as $l): ?>
      <tr>
        <td data-label="Code"><b><?= e($l['code']) ?></b></td>
        <td data-label="Cours"><?= e($l['intitule']) ?></td>
        <td data-label="Crédits"><?= (int)$l['credits'] ?></td>
        <td data-label="CC"><?= $l['note_cc'] !== null ? e(nombre_fr($l['note_cc'])) : '—' ?></td>
        <td data-label="Examen"><?= $l['note_examen'] !== null ? e(nombre_fr($l['note_examen'])) : '—' ?></td>
        <td data-label="Moyenne"><b><?= $l['moyenne'] !== null ? e(nombre_fr($l['moyenne'])) : '—' ?></b></td>
        <td data-label="Résultat"><?php if ($l['moyenne'] === null): ?><span class="badge badge-warn">En attente</span>
          <?php elseif ($l['moyenne'] >= NOTE_PASSAGE): ?><span class="badge badge-ok">Validé</span>
          <?php else: ?><span class="badge badge-ko">Non validé</span><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="aide mt">Moyenne du cours = CC × <?= (int)(POIDS_CC * 100) ?> % + examen × <?= (int)(POIDS_EXAMEN * 100) ?> %. Moyenne du semestre pondérée par les crédits.</p>
  <?php if (param('bulletins_publies', '1') === '1' && in_array(param('bulletin_semestres', 'tous'), ['tous', $semestre], true)): ?>
    <p><a class="btn" href="<?= e(url('pdf/bulletin.php?semestre=' . $semestre)) ?>"><?= icon('download') ?> Télécharger mon bulletin (PDF)</a></p>
  <?php endif; ?>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
