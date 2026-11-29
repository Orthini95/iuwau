<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/vues.php';
$u = require_role('enseignant');
$pdo = db();
$tid = enseignant_id_connecte();

$st = $pdo->prepare(
    'SELECT c.id, c.code, c.intitule, c.niveau, c.semestre, c.credits, f.code AS filiere_code,
            (SELECT COUNT(*) FROM etudiants e WHERE e.filiere_id = c.filiere_id AND e.niveau = c.niveau) AS effectif
     FROM cours c JOIN filieres f ON f.id = c.filiere_id WHERE c.enseignant_id = ? ORDER BY f.code, c.niveau, c.code'
);
$st->execute([$tid]);
$cours = $st->fetchAll();
$seances = seances_enseignant($pdo, $tid);
$aujourdhui = array_values(array_filter($seances, fn($s) => $s['jour'] === jour_actuel()));
usort($aujourdhui, fn($a, $b) => $a['heure_debut'] <=> $b['heure_debut']);
$nb_etu = array_sum(array_column($cours, 'effectif'));

$titre_page = 'Espace professeur';
require __DIR__ . '/../includes/header.php';
$mes_filieres = filieres_du_responsable((int)$u['id']);
if ($mes_filieres): ?>
<div class="card"><b><?= icon('shield-check') ?> Responsable de filière : <?= e(implode(', ', array_column($mes_filieres, 'code'))) ?>.</b> <a class="btn btn-sm" href="<?= e(url('enseignant/filiere.php')) ?>">Ouvrir ma filière</a></div>
<?php endif;
?>
<section class="welcome">
  <h2>Bonjour <?= e($u['prenom']) ?> 👋</h2>
  <p><?= count($cours) ?> cours · <?= (int)$nb_etu ?> étudiant(s) concerné(s) · <?= count($seances) ?> séance(s) par semaine</p>
</section>

<div class="tiles">
  <a class="tile" href="<?= e(url('enseignant/notes.php')) ?>"><span class="ic"><?= icon('book') ?></span>Saisir les notes</a>
  <a class="tile" href="<?= e(url('enseignant/presences.php')) ?>"><span class="ic"><?= icon('check-sq') ?></span>Fiche de présence</a>
  <a class="tile" href="<?= e(url('enseignant/emploi.php')) ?>"><span class="ic"><?= icon('calendar') ?></span>Mon emploi du temps</a>
  <a class="tile" href="<?= e(url('communiques.php')) ?>"><span class="ic"><?= icon('bell') ?></span>Communiqués<small><?= nb_non_lus((int)$u['id'], 'enseignant') ?> non lu(s)</small></a>
</div>

<div class="card">
  <h2><?= icon('calendar') ?> Aujourd'hui · <?= e(jour_actuel()) ?></h2>
  <?php if (!$aujourdhui): ?><p class="vide">Aucune séance aujourd'hui.</p><?php else: afficher_emploi($aujourdhui, false); endif; ?>
</div>

<div class="card">
  <h2><?= icon('layers') ?> Mes cours</h2>
  <?php if (!$cours): ?><p class="vide">Aucun cours ne t'est attribué pour le moment. L'administration le fera prochainement.</p><?php else: ?>
  <div class="table-wrap"><table class="stack">
    <thead><tr><th>Code</th><th>Intitulé</th><th>Classe</th><th>Semestre</th><th>Crédits</th><th>Étudiants</th><th></th></tr></thead><tbody>
    <?php foreach ($cours as $c): ?>
      <tr><td data-label="Code"><b><?= e($c['code']) ?></b></td><td data-label="Intitulé"><?= e($c['intitule']) ?></td>
        <td data-label="Classe"><span class="badge"><?= e($c['filiere_code'] . ' ' . $c['niveau']) ?></span></td>
        <td data-label="Semestre"><?= e($c['semestre']) ?></td><td data-label="Crédits"><?= (int)$c['credits'] ?></td><td data-label="Étudiants"><?= (int)$c['effectif'] ?></td>
        <td class="actions"><a class="btn btn-sm" href="<?= e(url('enseignant/notes.php?cours=' . (int)$c['id'])) ?>">Notes</a>
          <a class="btn btn-sm btn-light" href="<?= e(url('enseignant/presences.php?cours=' . (int)$c['id'])) ?>">Présences</a></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
