<?php
require_once __DIR__ . '/../includes/auth.php';
$u = require_role('admin');
$pdo = db();
$n = fn(string $sql) => (int)$pdo->query($sql)->fetchColumn();   // requêtes fixes, aucune entrée utilisateur

$total_paye = $n('SELECT COALESCE(SUM(montant),0) FROM paiements');
$total_du = $n('SELECT COALESCE(SUM(f.frais_scolarite),0) FROM etudiants e JOIN filieres f ON f.id = e.filiere_id');
$recents = $pdo->query(
    'SELECT e.id, e.matricule, e.niveau, e.date_inscription, u.nom, u.prenom, f.code AS filiere
     FROM etudiants e JOIN users u ON u.id = e.user_id JOIN filieres f ON f.id = e.filiere_id
     WHERE u.statut = \'actif\' ORDER BY e.id DESC LIMIT 5'
)->fetchAll();
$par_filiere = $pdo->query(
    'SELECT f.code, f.nom, COUNT(e.id) AS nb FROM filieres f LEFT JOIN etudiants e ON e.filiere_id = f.id AND e.matricule IS NOT NULL GROUP BY f.id, f.code, f.nom ORDER BY f.code'
)->fetchAll();
$max = max(1, ...array_map('intval', array_column($par_filiere, 'nb') ?: [1]));
$non_lus = nb_messages_non_lus();

$titre_page = 'Tableau de bord';
require __DIR__ . '/../includes/header.php';
?>
<section class="welcome">
  <h2>Bonjour <?= e($u['prenom']) ?> 👋</h2>
  <p>Année académique <?= e(param('annee_academique')) ?> · <?= e(param('nom_universite')) ?></p>
</section>

<?php $val = nb_validations(); if ($val['total']): ?>
<div class="alert alert-warn"><?= icon('alert') ?> <b><?= (int)$val['total'] ?> élément(s) attendent ta validation</b> :
  <?= (int)$val['etudiants'] ?> étudiant(s), <?= (int)$val['enseignants'] ?> professeur(s), <?= (int)$val['paiements'] ?> paiement(s), <?= (int)($val['galerie'] + $val['ecrits']) ?> contribution(s).
  <a href="<?= e(url('admin/validations.php')) ?>">Ouvrir les validations →</a></div>
<?php endif; ?>
<div class="grid">
  <div class="stat"><span class="ic"><?= icon('users') ?></span><div><div class="n"><?= $n("SELECT COUNT(*) FROM etudiants e JOIN users u ON u.id = e.user_id WHERE u.statut IN ('actif','suspendu')") ?></div><div class="l">Étudiants</div></div></div>
  <div class="stat"><span class="ic"><?= icon('briefcase') ?></span><div><div class="n"><?= $n("SELECT COUNT(*) FROM enseignants t JOIN users u ON u.id = t.user_id WHERE u.statut IN ('actif','suspendu')") ?></div><div class="l">Professeurs</div></div></div>
  <div class="stat"><span class="ic"><?= icon('book') ?></span><div><div class="n"><?= $n('SELECT COUNT(*) FROM cours') ?></div><div class="l">Cours</div></div></div>
  <div class="stat"><span class="ic"><?= icon('wallet') ?></span><div><div class="n"><?= e(fcfa($total_paye)) ?></div><div class="l">Encaissé sur <?= e(fcfa($total_du)) ?></div></div></div>
  <a class="stat" href="<?= e(url('admin/messages.php')) ?>" style="text-decoration:none;color:inherit"><span class="ic"><?= icon('inbox') ?></span><div><div class="n"><?= $non_lus ?></div><div class="l">Message(s) non lu(s)</div></div></a>
</div>

<div class="tiles">
  <a class="tile" href="<?= e(url('admin/communiques.php')) ?>"><span class="ic"><?= icon('bell') ?></span>Publier un communiqué</a>
  <a class="tile" href="<?= e(url('admin/bulletins.php')) ?>"><span class="ic"><?= icon('file') ?></span>Générer les bulletins</a>
  <a class="tile" href="<?= e(url('admin/presences.php')) ?>"><span class="ic"><?= icon('check-sq') ?></span>Fiches de présence</a>
  <a class="tile" href="<?= e(url('admin/emploi.php')) ?>"><span class="ic"><?= icon('calendar') ?></span>Emploi du temps</a>
</div>

<div class="card">
  <h2><?= icon('layers') ?> Étudiants par filière</h2>
  <?php foreach ($par_filiere as $f): ?>
    <div style="margin-bottom:12px"><div style="display:flex;justify-content:space-between;font-size:.88rem;margin-bottom:4px"><span><b><?= e($f['code']) ?></b> <span class="muted"><?= e($f['nom']) ?></span></span><b><?= (int)$f['nb'] ?></b></div>
      <div class="progress" style="--p:<?= (int)round($f['nb'] * 100 / $max) ?>"><i></i></div></div>
  <?php endforeach; ?>
</div>

<div class="card">
  <h2><?= icon('user-plus') ?> Dernières inscriptions</h2>
  <?php if (!$recents): ?><p class="vide">Aucune inscription pour le moment.</p><?php else: ?>
  <div class="table-wrap"><table class="stack">
    <thead><tr><th>Matricule</th><th>Étudiant</th><th>Classe</th><th>Inscrit le</th></tr></thead><tbody>
    <?php foreach ($recents as $r): ?>
      <tr><td data-label="Matricule"><?= e($r['matricule']) ?></td><td data-label="Étudiant"><b><?= e($r['nom']) ?></b> <?= e($r['prenom']) ?></td>
        <td data-label="Classe"><span class="badge"><?= e($r['filiere'] . ' ' . $r['niveau']) ?></span></td><td data-label="Inscrit le"><?= e(date_fr($r['date_inscription'])) ?></td></tr>
    <?php endforeach; ?></tbody></table></div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
