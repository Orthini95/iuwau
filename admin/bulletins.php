<?php
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');
$pdo = db();
$filieres = $pdo->query('SELECT id, code, nom FROM filieres ORDER BY code')->fetchAll();

$fid = (int)($_GET['f'] ?? ($filieres[0]['id'] ?? 0));
$niveau = get_str('n', 'L2');
if (!in_array($niveau, NIVEAUX, true)) $niveau = 'L2';
$semestre = get_str('s', 'S1');
if (!in_array($semestre, SEMESTRES, true)) $semestre = 'S1';

$c = $pdo->prepare('SELECT COUNT(*) FROM etudiants WHERE filiere_id = ? AND niveau = ?'); $c->execute([$fid, $niveau]);
$nb_classe = (int)$c->fetchColumn();
$pg = pagination($nb_classe, 50);   // classes de plusieurs milliers d'étudiants : on pagine
$st = $pdo->prepare('SELECT e.id, e.matricule, u.nom, u.prenom FROM etudiants e JOIN users u ON u.id = e.user_id WHERE e.filiere_id = ? AND e.niveau = ? ORDER BY u.nom, u.prenom LIMIT ' . (int)$pg['par_page'] . ' OFFSET ' . (int)$pg['offset']);
$st->execute([$fid, $niveau]);
$etudiants = $st->fetchAll();
$moyennes = $fid ? moyennes_classe($pdo, $fid, $niveau, $semestre) : [];

$titre_page = 'Bulletins';
require __DIR__ . '/../includes/header.php';
?>
<div class="card">
  <h2><?= icon('file') ?> Choisir la classe</h2>
  <form method="get" class="toolbar">
    <div><label>Filière</label><select name="f"><?php foreach ($filieres as $fi): ?><option value="<?= (int)$fi['id'] ?>" <?= sel($fid, $fi['id']) ?>><?= e($fi['code'] . ' — ' . $fi['nom']) ?></option><?php endforeach; ?></select></div>
    <div><label>Niveau</label><select name="n"><?php foreach (NIVEAUX as $nv): ?><option <?= sel($niveau, $nv) ?>><?= e($nv) ?></option><?php endforeach; ?></select></div>
    <div><label>Semestre</label><select name="s"><?php foreach (SEMESTRES as $s): ?><option value="<?= e($s) ?>" <?= sel($semestre, $s) ?>>Semestre <?= e(substr($s, 1)) ?></option><?php endforeach; ?></select></div>
    <div class="fit"><button class="btn" type="submit">Afficher</button></div>
  </form>
</div>

<div class="card">
  <h2>Résultats (<?= $nb_classe ?> étudiant(s))</h2>
  <?php if (!$etudiants): ?><p class="vide">Aucun étudiant dans cette classe.</p><?php else: ?>
  <p><?php for ($lot = 1; $lot <= max(1, (int)ceil($nb_classe / 100)); $lot++): ?><a class="btn" style="margin:0 6px 6px 0" href="<?= e(url('pdf/bulletin.php?filiere=' . $fid . '&niveau=' . $niveau . '&semestre=' . $semestre . '&lot=' . $lot)) ?>"><?= icon('download') ?> <?= $nb_classe > 100 ? 'Bulletins ' . (($lot - 1) * 100 + 1) . ' à ' . min($lot * 100, $nb_classe) : 'Générer tous les bulletins (un seul PDF)' ?></a><?php endfor; ?></p>
  <div class="table-wrap"><table class="stack">
    <thead><tr><th>Matricule</th><th>Étudiant</th><th>Moyenne</th><th>Rang</th><th>Décision</th><th></th></tr></thead><tbody>
    <?php foreach ($etudiants as $et):
        $m = $moyennes[(int)$et['id']]['moyenne'] ?? null; $rang = rang_dans($moyennes, (int)$et['id']); ?>
      <tr><td data-label="Matricule"><?= e($et['matricule']) ?></td><td data-label="Étudiant"><b><?= e($et['nom']) ?></b> <?= e($et['prenom']) ?></td>
        <td data-label="Moyenne"><b><?= $m !== null ? e(nombre_fr($m)) : '—' ?></b></td><td data-label="Rang"><?= $rang !== null ? $rang . ' / ' . count($moyennes) : '—' ?></td>
        <td data-label="Décision"><?php if ($m === null): ?><span class="badge badge-warn">En attente</span><?php elseif ($m >= NOTE_PASSAGE): ?><span class="badge badge-ok">Admis(e)</span><?php else: ?><span class="badge badge-ko">Ajourné(e)</span><?php endif; ?> <?= e(mention($m)) ?></td>
        <td class="actions"><a class="btn btn-sm btn-light" href="<?= e(url('pdf/bulletin.php?id=' . (int)$et['id'] . '&semestre=' . $semestre)) ?>"><?= icon('download') ?> Bulletin</a></td></tr>
    <?php endforeach; ?></tbody></table></div>
  <?= html_pagination($pg) ?>
  <p class="aide mt">Seuls les cours ayant une note de contrôle continu ET d'examen entrent dans la moyenne.</p>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
