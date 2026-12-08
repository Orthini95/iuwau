<?php
/** enseignant/filiere.php — Tableau de bord du responsable de filière. */
require_once __DIR__ . '/../includes/auth.php';
$u = require_role('enseignant', 'etudiant');
require_responsable();
$pdo = db();
$fils = filieres_du_responsable((int)$u['id']);
$ids = implode(',', array_map('intval', array_column($fils, 'id')));
$seuil = (int)param('seuil_assiduite');

$nb_etu = (int)$pdo->query("SELECT COUNT(*) FROM etudiants e JOIN users us ON us.id = e.user_id WHERE us.statut = 'actif' AND e.filiere_id IN ($ids)")->fetchColumn();
$nb_cours = (int)$pdo->query("SELECT COUNT(*) FROM cours WHERE filiere_id IN ($ids)")->fetchColumn();
$nb_incidents = (int)$pdo->query("SELECT COUNT(*) FROM surveillance s JOIN etudiants e ON e.id = s.etudiant_id WHERE e.filiere_id IN ($ids) AND s.date_faits >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) AND s.type <> 'felicitation'")->fetchColumn();

// Assiduité par étudiant (présent + retard + excusé / séances faites)
$rows = $pdo->query("SELECT e.id, e.matricule, us.nom, us.prenom, f.code, e.niveau, COUNT(p.id) AS total,
        SUM(p.statut IN ('present','retard','excuse')) AS ok, SUM(p.statut = 'absent') AS abs_
    FROM etudiants e JOIN users us ON us.id = e.user_id JOIN filieres f ON f.id = e.filiere_id
    LEFT JOIN presences p ON p.etudiant_id = e.id
    WHERE us.statut = 'actif' AND e.filiere_id IN ($ids) GROUP BY e.id ORDER BY us.nom")->fetchAll();
$a_surveiller = [];
$tot = 0; $okk = 0;
foreach ($rows as $r) {
    $tot += (int)$r['total']; $okk += (int)$r['ok'];
    if ($r['total'] > 0) {
        $taux = round(100 * $r['ok'] / $r['total']);
        if ($taux < $seuil) $a_surveiller[] = $r + ['taux' => $taux];
    }
}
$taux_global = $tot ? round(100 * $okk / $tot) : null;

$co = [];
foreach ($fils as $ff) foreach (responsables_user_ids((int)$ff['id']) as $ru) {
    if ($ru === (int)$u['id']) continue;
    $x = $pdo->prepare('SELECT prenom, nom FROM users WHERE id = ?'); $x->execute([$ru]);
    if ($r = $x->fetch()) $co[] = ['code' => $ff['code']] + $r;
}
$dels = $pdo->query("SELECT f.code, d.niveau, us.prenom, us.nom, us.photo FROM delegues d JOIN filieres f ON f.id = d.filiere_id JOIN etudiants e ON e.id = d.etudiant_id JOIN users us ON us.id = e.user_id WHERE d.filiere_id IN ($ids) ORDER BY f.code, d.niveau")->fetchAll();
$nb_rap = nb_rapports_nouveaux($u);
$titre_page = 'Ma filière';
require __DIR__ . '/../includes/header.php';
?>
<div class="card">
  <h2><?= icon('shield-check') ?> Responsable de <?= e(implode(', ', array_column($fils, 'code'))) ?></h2>
  <p class="aide">Tu représentes ta filière : tu suis la discipline, annonces aux étudiants, reçois les rapports des délégués<?= $u['role'] === 'enseignant' ? ' et fais l\'appel' : '' ?>.</p>
  <div class="grid" style="margin-bottom:14px">
    <div class="stat"><div><div class="n"><?= $nb_etu ?></div><div class="l">Étudiants</div></div></div>
    <div class="stat"><div><div class="n"><?= $nb_cours ?></div><div class="l">Cours</div></div></div>
    <div class="stat"><div><div class="n"><?= $taux_global === null ? '—' : $taux_global . ' %' ?></div><div class="l">Assiduité globale</div></div></div>
    <div class="stat"><div><div class="n"><?= $nb_incidents ?></div><div class="l">Incidents (30 j)</div></div></div>
  </div>
  <div class="btn-row">
    <?php if ($u['role'] === 'enseignant'): ?><a class="btn" href="<?= e(url('enseignant/presences.php')) ?>"><?= icon('check') ?> Faire l'appel</a><?php endif; ?>
    <a class="btn btn-light" href="<?= e(url('enseignant/surveillance.php')) ?>"><?= icon('eye') ?> Surveillance</a>
    <a class="btn btn-light" href="<?= e(url('enseignant/annonces.php')) ?>"><?= icon('bell') ?> Annoncer aux étudiants</a>
    <a class="btn btn-light" href="<?= e(url('liste_etudiants.php')) ?>"><?= icon('download') ?> Liste des étudiants</a>
    <a class="btn btn-light" href="<?= e(url('enseignant/rapports.php')) ?>"><?= icon('chat') ?> Rapports des délégués<?= $nb_rap ? ' (' . $nb_rap . ')' : '' ?></a>
  </div>
</div>
<div class="card">
  <h2><?= icon('users') ?> Équipe de ma filière</h2>
  <p><b>Co-responsable(s) :</b> <?= $co ? e(implode(', ', array_map(fn($c) => $c['code'] . ' : ' . $c['prenom'] . ' ' . mb_strtoupper($c['nom']), $co))) : 'aucun(e) — tu es seul(e) responsable.' ?></p>
  <p><b>Délégués :</b></p>
  <?php if (!$dels): ?><p class="muted">Aucun délégué nommé pour le moment. L'administration les nomme dans « Nominations ».</p><?php else: ?>
  <div class="chips"><?php foreach ($dels as $x): ?><span class="chip" style="display:inline-flex;gap:6px;align-items:center;margin:2px"><?= avatar($x, 'avatar-sm') ?> <?= e($x['code'] . ' ' . $x['niveau'] . ' : ' . $x['prenom'] . ' ' . mb_strtoupper($x['nom'])) ?></span><?php endforeach; ?></div><?php endif; ?>
</div>
<div class="card">
  <h2><?= icon('alert') ?> À surveiller (assiduité &lt; <?= $seuil ?> %)</h2>
  <?php if (!$a_surveiller): ?><p class="vide">Personne sous le seuil. 👏</p><?php else: ?>
  <div class="table-wrap"><table class="stack"><thead><tr><th>Étudiant</th><th>Classe</th><th>Absences</th><th>Assiduité</th><th></th></tr></thead><tbody>
  <?php foreach ($a_surveiller as $r): ?>
    <tr><td data-label="Étudiant"><b><?= e(mb_strtoupper($r['nom'])) ?></b> <?= e($r['prenom']) ?></td><td data-label="Classe"><?= e($r['code'] . ' ' . $r['niveau']) ?></td>
      <td data-label="Absences"><?= (int)$r['abs_'] ?></td><td data-label="Assiduité"><span class="badge badge-ko"><?= (int)$r['taux'] ?> %</span></td>
      <td class="actions"><a class="btn btn-sm btn-light" href="<?= e(url('enseignant/surveillance.php?e=' . (int)$r['id'])) ?>">Signaler</a></td></tr>
  <?php endforeach; ?></tbody></table></div><?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
