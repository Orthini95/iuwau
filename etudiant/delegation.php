<?php
/**
 * etudiant/delegation.php — Espace du délégué de classe (nommé par l'administration).
 * Droits : voir la liste et l'assiduité de sa classe, envoyer des rapports à l'administration et aux responsables de sa filière.
 */
require_once __DIR__ . '/../includes/auth.php';
$u = require_delegue();
$pdo = db();
$d = delegation_de((int)$u['id']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $sujet = trim(post('sujet')); $msg = trim(post('message'));
        if ($sujet === '' || mb_strlen($sujet) > 150) throw new RuntimeException('Donne un sujet à ton rapport (150 caractères maximum).');
        if (mb_strlen($msg) < 15 || mb_strlen($msg) > 2000) throw new RuntimeException('Décris la situation (15 à 2000 caractères).');
        $n = $pdo->prepare("SELECT COUNT(*) FROM rapports_delegue WHERE delegue_id = ? AND statut = 'nouveau'"); $n->execute([$d['id']]);
        if ($n->fetchColumn() >= 5) throw new RuntimeException('Tu as déjà 5 rapports en attente de réponse.');
        $pdo->prepare('INSERT INTO rapports_delegue (delegue_id, sujet, message) VALUES (?,?,?)')->execute([$d['id'], $sujet, $msg]);
        $titre = 'Rapport du délégué ' . $d['code'] . ' ' . $d['niveau'];
        notifier_admins($titre, $sujet, 'admin/rapports.php', 'info');
        $rs = $pdo->prepare('SELECT t.user_id FROM responsables_filiere r JOIN enseignants t ON t.id = r.enseignant_id WHERE r.filiere_id = ?'); $rs->execute([$d['filiere_id']]);
        foreach ($rs->fetchAll(PDO::FETCH_COLUMN) as $uid) notifier((int)$uid, $titre, $sujet, 'enseignant/rapports.php', 'info');
        journaliser('rapport_delegue', $sujet);
        flash('ok', 'Rapport envoyé à l\'administration et aux responsables de ta filière.');
    } catch (RuntimeException $ex) {
        flash('err', $ex->getMessage());
    }
    redirect('etudiant/delegation.php');
}

$seuil = (int)param('seuil_assiduite');
$st = $pdo->prepare("SELECT e.id, e.matricule, e.telephone, us.nom, us.prenom, us.photo, COUNT(p.id) AS total, SUM(p.statut IN ('present','retard','excuse')) AS ok
    FROM etudiants e JOIN users us ON us.id = e.user_id LEFT JOIN presences p ON p.etudiant_id = e.id
    WHERE e.filiere_id = ? AND e.niveau = ? AND us.statut = 'actif' GROUP BY e.id ORDER BY us.nom, us.prenom");
$st->execute([$d['filiere_id'], $d['niveau']]);
$classe = $st->fetchAll();
$mes = $pdo->prepare('SELECT * FROM rapports_delegue WHERE delegue_id = ? ORDER BY cree_le DESC LIMIT 10'); $mes->execute([$d['id']]); $mes = $mes->fetchAll();
$resp = $pdo->prepare('SELECT us.prenom, us.nom FROM responsables_filiere r JOIN enseignants t ON t.id = r.enseignant_id JOIN users us ON us.id = t.user_id WHERE r.filiere_id = ?'); $resp->execute([$d['filiere_id']]);
$resp = $resp->fetchAll();

$titre_page = 'Délégué de classe';
require __DIR__ . '/../includes/header.php';
?>
<div class="card">
  <h2><?= icon('shield-check') ?> Tu es délégué(e) de <?= e($d['code'] . ' ' . $d['niveau']) ?></h2>
  <p>Nommé(e) par l'administration. Tu représentes ta classe : tu remontes les problèmes (cours non assurés, salle, absences d'enseignants, demandes collectives) à l'administration et aux responsables de ta filière<?= $resp ? ' (' . e(implode(' et ', array_map(fn($r) => $r['prenom'] . ' ' . mb_strtoupper($r['nom']), $resp))) . ')' : '' ?>, et tu suis l'assiduité de ta classe.</p>
</div>

<div class="card">
  <h2><?= icon('chat') ?> Envoyer un rapport</h2>
  <form method="post"><?= csrf_field() ?>
    <div class="form-grid">
      <div class="full"><label for="sujet">Sujet</label><input id="sujet" name="sujet" required maxlength="150"></div>
      <div class="full"><label for="message">Message</label><textarea id="message" name="message" required minlength="15" maxlength="2000" style="min-height:120px"></textarea></div>
    </div>
    <button class="btn" type="submit"><?= icon('upload') ?> Envoyer</button>
  </form>
  <?php if ($mes): ?><div class="table-wrap mt"><table class="stack"><thead><tr><th>Date</th><th>Sujet</th><th>Réponse</th></tr></thead><tbody>
    <?php foreach ($mes as $m): ?><tr><td data-label="Date"><?= e(date('d/m/Y', strtotime($m['cree_le']))) ?></td><td data-label="Sujet"><?= e($m['sujet']) ?></td><td data-label="Réponse"><?= $m['statut'] === 'traite' ? e($m['reponse']) : '<span class="badge badge-warn">En attente</span>' ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</div>

<div class="card">
  <h2><?= icon('users') ?> Ma classe (<?= count($classe) ?> étudiants)</h2>
  <div class="table-wrap"><table class="stack"><thead><tr><th>Étudiant</th><th>Matricule</th><th>Téléphone</th><th>Assiduité</th></tr></thead><tbody>
  <?php foreach ($classe as $c): $taux = $c['total'] ? (int)round(100 * $c['ok'] / $c['total']) : null; ?>
    <tr><td data-label="Étudiant"><span style="display:inline-flex;gap:8px;align-items:center"><?= avatar($c, 'avatar-sm') ?><b><?= e(mb_strtoupper($c['nom'])) ?></b> <?= e($c['prenom']) ?></span></td>
      <td data-label="Matricule"><?= e($c['matricule']) ?></td><td data-label="Téléphone"><?= e($c['telephone'] ?: '—') ?></td>
      <td data-label="Assiduité"><?= $taux === null ? '<span class="muted">—</span>' : '<span class="badge ' . ($taux < $seuil ? 'badge-ko' : 'badge-ok') . '">' . $taux . ' %</span>' ?></td></tr>
  <?php endforeach; ?></tbody></table></div>
  <p class="aide">Seuil d'assiduité de l'établissement : <?= $seuil ?> %. Les notes et les informations privées des camarades ne sont pas visibles.</p>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
