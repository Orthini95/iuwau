<?php
/** secretaire/etudiants.php — Liste des étudiants avec scolarité due, payée et reste (secrétariat / administration). */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/finance.php';
$u = require_role('secretaire', 'admin');
$pdo = db();
$q = trim((string)($_GET['q'] ?? '')); $fid = (int)($_GET['f'] ?? 0);
$niv = in_array($_GET['n'] ?? '', NIVEAUX, true) ? $_GET['n'] : '';
$etat = in_array($_GET['etat'] ?? '', ['solde', 'impaye', 'rien'], true) ? $_GET['etat'] : '';
$filieres = $pdo->query('SELECT id, code, nom FROM filieres ORDER BY code')->fetchAll();

$w = ["us.statut = 'actif'"]; $a = [];
if ($q !== '') { $w[] = '(us.nom LIKE ? OR us.prenom LIKE ? OR e.matricule LIKE ? OR us.email LIKE ?)'; $l = '%' . addcslashes($q, '%_') . '%'; array_push($a, $l, $l, $l, $l); }
if ($fid) { $w[] = 'e.filiere_id = ?'; $a[] = $fid; }
if ($niv !== '') { $w[] = 'e.niveau = ?'; $a[] = $niv; }
if ($etat === 'solde') $w[] = 'COALESCE(p.s,0) >= f.frais_scolarite';
elseif ($etat === 'impaye') $w[] = 'COALESCE(p.s,0) < f.frais_scolarite';
elseif ($etat === 'rien') $w[] = 'COALESCE(p.s,0) = 0';
$from = " FROM etudiants e JOIN users us ON us.id = e.user_id JOIN filieres f ON f.id = e.filiere_id
    LEFT JOIN (SELECT etudiant_id, SUM(montant) AS s FROM paiements WHERE annule_le IS NULL GROUP BY etudiant_id) p ON p.etudiant_id = e.id WHERE " . implode(' AND ', $w);

$t = $pdo->prepare('SELECT COUNT(*) n, COALESCE(SUM(f.frais_scolarite),0) du, COALESCE(SUM(COALESCE(p.s,0)),0) paye, COALESCE(SUM(GREATEST(f.frais_scolarite-COALESCE(p.s,0),0)),0) reste' . $from);
$t->execute($a); $tot = $t->fetch();
$cols = 'e.matricule, e.niveau, us.nom, us.prenom, us.email, e.telephone, f.code AS filiere, f.frais_scolarite AS du, COALESCE(p.s,0) AS paye';

if (isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="etudiants_scolarite.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); fputcsv($o, ['Matricule', 'Nom', 'Prénom', 'Filière', 'Niveau', 'Téléphone', 'Dû', 'Payé', 'Reste'], ';');
    $s = $pdo->prepare('SELECT ' . $cols . $from . ' ORDER BY us.nom, us.prenom'); $s->execute($a);
    while ($r = $s->fetch()) fputcsv($o, [$r['matricule'], $r['nom'], $r['prenom'], $r['filiere'], $r['niveau'], $r['telephone'], $r['du'], $r['paye'], max(0, $r['du'] - $r['paye'])], ';');
    exit;
}
$pg = pagination((int)$tot['n'], 50);
$s = $pdo->prepare('SELECT ' . $cols . $from . ' ORDER BY us.nom, us.prenom LIMIT ' . (int)$pg['par_page'] . ' OFFSET ' . (int)$pg['offset']);
$s->execute($a); $liste = $s->fetchAll();
$titre_page = 'Étudiants et scolarité';
require __DIR__ . '/../includes/header.php';
?>
<div class="grid">
  <div class="stat"><span class="ic"><?= icon('user') ?></span><div><div class="n"><?= (int)$tot['n'] ?></div><div class="l">Étudiants</div></div></div>
  <div class="stat"><span class="ic"><?= icon('layers') ?></span><div><div class="n"><?= e(fcfa((int)$tot['du'])) ?></div><div class="l">Scolarité due</div></div></div>
  <div class="stat"><span class="ic"><?= icon('wallet') ?></span><div><div class="n"><?= e(fcfa((int)$tot['paye'])) ?></div><div class="l">Somme payée</div></div></div>
  <div class="stat"><span class="ic"><?= icon('inbox') ?></span><div><div class="n"><?= e(fcfa((int)$tot['reste'])) ?></div><div class="l">Reste à payer</div></div></div>
</div>
<div class="card">
  <form method="get" class="toolbar">
    <div><label>Recherche</label><input type="search" name="q" value="<?= e($q) ?>" placeholder="Nom, matricule, e-mail"></div>
    <div><label>Filière</label><select name="f"><option value="0">Toutes</option><?php foreach ($filieres as $fi): ?><option value="<?= (int)$fi['id'] ?>" <?= sel($fid, $fi['id']) ?>><?= e($fi['code']) ?></option><?php endforeach; ?></select></div>
    <div><label>Niveau</label><select name="n"><option value="">Tous</option><?php foreach (NIVEAUX as $nv): ?><option <?= sel($niv, $nv) ?>><?= e($nv) ?></option><?php endforeach; ?></select></div>
    <div><label>Situation</label><select name="etat"><option value="">Toutes</option><option value="solde" <?= sel($etat, 'solde') ?>>Soldés</option><option value="impaye" <?= sel($etat, 'impaye') ?>>Il reste à payer</option><option value="rien" <?= sel($etat, 'rien') ?>>Rien payé</option></select></div>
    <div class="fit"><button class="btn" type="submit">Filtrer</button> <a class="btn btn-light" href="<?= e(url('secretaire/etudiants.php?' . http_build_query(array_filter(['q' => $q, 'f' => $fid, 'n' => $niv, 'etat' => $etat]) + ['export' => 1]))) ?>"><?= icon('download') ?> Excel (CSV)</a></div>
  </form>
</div>
<div class="card">
  <h2><?= (int)$tot['n'] ?> étudiant(s)</h2>
  <?php if (!$liste): ?><p class="vide">Aucun étudiant pour ce filtre.</p><?php else: ?>
  <div class="table-wrap"><table class="stack"><thead><tr><th>Étudiant</th><th>Matricule</th><th>Classe</th><th>Dû</th><th>Payé</th><th>Reste</th><th></th></tr></thead><tbody>
  <?php foreach ($liste as $r): $reste = max(0, (int)$r['du'] - (int)$r['paye']); ?>
    <tr><td data-label="Étudiant"><b><?= e(mb_strtoupper($r['nom']) . ' ' . $r['prenom']) ?></b></td><td data-label="Matricule"><?= e($r['matricule']) ?></td><td data-label="Classe"><?= e($r['filiere'] . ' ' . $r['niveau']) ?></td>
    <td data-label="Dû"><?= e(fcfa((int)$r['du'])) ?></td><td data-label="Payé"><?= e(fcfa((int)$r['paye'])) ?></td><td data-label="Reste"><b><?= e(fcfa($reste)) ?></b></td>
    <td data-label=""><?= $reste === 0 ? '<span class="badge badge-ok">Soldé</span>' : ((int)$r['paye'] === 0 ? '<span class="badge badge-ko">Rien payé</span>' : '<span class="badge badge-warn">Partiel</span>') ?>
      <a class="btn btn-sm btn-light" href="<?= e(url('secretaire/paiements.php?matricule=' . urlencode($r['matricule']))) ?>">Paiements</a></td></tr>
  <?php endforeach; ?></tbody></table></div>
  <?= html_pagination($pg) ?>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
