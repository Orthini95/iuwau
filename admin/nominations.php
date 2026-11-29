<?php
/**
 * admin/nominations.php — L'administrateur nomme :
 *   - 2 responsables au plus par filière (professeurs) : appel + surveillance + rapports des délégués ;
 *   - 1 délégué par classe (filière + niveau d'étude) : liste de classe + rapports à l'administration.
 * Chaque personne nommée (ou révoquée) est notifiée ; son espace s'adapte immédiatement.
 */
require_once __DIR__ . '/../includes/auth.php';
$u = require_role('admin');
$pdo = db();
const MAX_RESPONSABLES = 2;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = post('action');
        $fid = (int)post('filiere_id');
        $st = $pdo->prepare('SELECT code FROM filieres WHERE id = ?'); $st->execute([$fid]);
        $code = $st->fetchColumn();
        if ($code === false) throw new RuntimeException('Filière introuvable.');
        $pdo->beginTransaction();

        if ($action === 'resp_add') {
            $tid = (int)post('enseignant_id');
            $q = $pdo->prepare("SELECT t.user_id FROM enseignants t JOIN users us ON us.id = t.user_id WHERE t.id = ? AND us.statut = 'actif'"); $q->execute([$tid]);
            $uid = $q->fetchColumn();
            if (!$uid) throw new RuntimeException('Choisis un professeur actif.');
            $n = $pdo->prepare('SELECT COUNT(*) FROM responsables_filiere WHERE filiere_id = ? FOR UPDATE'); $n->execute([$fid]);
            if ((int)$n->fetchColumn() >= MAX_RESPONSABLES) throw new RuntimeException('Cette filière a déjà ' . MAX_RESPONSABLES . ' responsables. Retire-en un d\'abord.');
            $pdo->prepare('INSERT INTO responsables_filiere (filiere_id, enseignant_id, nomme_par) VALUES (?,?,?)')->execute([$fid, $tid, $u['id']]);
            notifier((int)$uid, 'Nomination : responsable de filière', 'Tu as été nommé(e) responsable de la filière ' . $code . '. Tu fais l\'appel, assures la surveillance et reçois les rapports des délégués.', 'enseignant/filiere.php', 'succes');
            journaliser('nomination_responsable', $code . ' — enseignant #' . $tid);
            flash('ok', 'Responsable nommé(e) pour ' . $code . '. Il/elle a été notifié(e).');
        } elseif ($action === 'resp_del') {
            $tid = (int)post('enseignant_id');
            $q = $pdo->prepare('SELECT t.user_id FROM responsables_filiere r JOIN enseignants t ON t.id = r.enseignant_id WHERE r.filiere_id = ? AND r.enseignant_id = ?'); $q->execute([$fid, $tid]);
            if ($uid = $q->fetchColumn()) {
                $pdo->prepare('DELETE FROM responsables_filiere WHERE filiere_id = ? AND enseignant_id = ?')->execute([$fid, $tid]);
                notifier((int)$uid, 'Fin de ta responsabilité', 'Tu n\'es plus responsable de la filière ' . $code . '.', 'dashboard.php', 'info');
                journaliser('fin_responsable', $code . ' — enseignant #' . $tid);
                flash('ok', 'Responsable retiré(e).');
            }
        } elseif ($action === 'del_set') {
            $niveau = post('niveau'); $eid = (int)post('etudiant_id');
            if (!in_array($niveau, NIVEAUX, true)) throw new RuntimeException('Niveau invalide.');
            $q = $pdo->prepare("SELECT e.user_id FROM etudiants e JOIN users us ON us.id = e.user_id WHERE e.id = ? AND e.filiere_id = ? AND e.niveau = ? AND us.statut = 'actif'");
            $q->execute([$eid, $fid, $niveau]);
            $uid = $q->fetchColumn();
            if (!$uid) throw new RuntimeException('Le délégué doit être un étudiant actif de cette classe (' . $code . ' ' . $niveau . ').');
            // un étudiant ne peut être délégué que d'une seule classe
            $pdo->prepare('DELETE FROM delegues WHERE etudiant_id = ?')->execute([$eid]);
            $old = $pdo->prepare('SELECT e.user_id FROM delegues d JOIN etudiants e ON e.id = d.etudiant_id WHERE d.filiere_id = ? AND d.niveau = ?'); $old->execute([$fid, $niveau]);
            if ($ancien = $old->fetchColumn()) {
                $pdo->prepare('DELETE FROM delegues WHERE filiere_id = ? AND niveau = ?')->execute([$fid, $niveau]);
                if ((int)$ancien !== (int)$uid) notifier((int)$ancien, 'Fin de ta délégation', 'Tu n\'es plus délégué(e) de ' . $code . ' ' . $niveau . '.', 'dashboard.php', 'info');
            }
            $pdo->prepare('INSERT INTO delegues (filiere_id, niveau, etudiant_id, nomme_par) VALUES (?,?,?,?)')->execute([$fid, $niveau, $eid, $u['id']]);
            notifier((int)$uid, 'Nomination : délégué de classe', 'Tu as été nommé(e) délégué(e) de ' . $code . ' ' . $niveau . '. Un espace « Délégué » est disponible dans ton menu.', 'etudiant/delegation.php', 'succes');
            journaliser('nomination_delegue', $code . ' ' . $niveau . ' — étudiant #' . $eid);
            flash('ok', 'Délégué nommé pour ' . $code . ' ' . $niveau . '. Il/elle a été notifié(e).');
        } elseif ($action === 'del_del') {
            $niveau = post('niveau');
            $q = $pdo->prepare('SELECT e.user_id FROM delegues d JOIN etudiants e ON e.id = d.etudiant_id WHERE d.filiere_id = ? AND d.niveau = ?'); $q->execute([$fid, $niveau]);
            if ($uid = $q->fetchColumn()) {
                $pdo->prepare('DELETE FROM delegues WHERE filiere_id = ? AND niveau = ?')->execute([$fid, $niveau]);
                notifier((int)$uid, 'Fin de ta délégation', 'Tu n\'es plus délégué(e) de ' . $code . ' ' . $niveau . '.', 'dashboard.php', 'info');
                journaliser('fin_delegue', $code . ' ' . $niveau);
                flash('ok', 'Délégué retiré(e).');
            }
        }
        $pdo->commit();
    } catch (RuntimeException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('err', $ex->getMessage());
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('err', message_erreur_bdd($ex));
    }
    redirect('admin/nominations.php#f' . (int)post('filiere_id'));
}

$filieres = $pdo->query('SELECT id, code, nom FROM filieres ORDER BY code')->fetchAll();
$profs = $pdo->query("SELECT t.id, us.nom, us.prenom FROM enseignants t JOIN users us ON us.id = t.user_id WHERE us.statut = 'actif' ORDER BY us.nom")->fetchAll();
$resps = [];
foreach ($pdo->query('SELECT r.filiere_id, t.id AS tid, us.nom, us.prenom, us.photo, r.nomme_le FROM responsables_filiere r JOIN enseignants t ON t.id = r.enseignant_id JOIN users us ON us.id = t.user_id ORDER BY r.nomme_le') as $r) $resps[$r['filiere_id']][] = $r;
$deleg = [];
foreach ($pdo->query('SELECT d.filiere_id, d.niveau, e.id AS eid, us.nom, us.prenom, us.photo FROM delegues d JOIN etudiants e ON e.id = d.etudiant_id JOIN users us ON us.id = e.user_id') as $d) $deleg[$d['filiere_id']][$d['niveau']] = $d;
$cand = [];   // étudiants actifs par classe
foreach ($pdo->query("SELECT e.id, e.filiere_id, e.niveau, us.nom, us.prenom FROM etudiants e JOIN users us ON us.id = e.user_id WHERE us.statut = 'actif' ORDER BY us.nom, us.prenom") as $c) $cand[$c['filiere_id']][$c['niveau']][] = $c;

$titre_page = 'Nominations';
require __DIR__ . '/../includes/header.php';
?>
<div class="alert alert-info">Tu nommes ici <b>jusqu'à <?= MAX_RESPONSABLES ?> responsables par filière</b> (professeurs) et <b>1 délégué par classe</b> (filière + niveau d'étude). Les personnes nommées sont notifiées et leur espace s'adapte immédiatement.</div>

<?php foreach ($filieres as $f): $fr = $resps[$f['id']] ?? []; ?>
<div class="card" id="f<?= (int)$f['id'] ?>">
  <h2><?= icon('layers') ?> <?= e($f['code']) ?> <small class="muted">· <?= e($f['nom']) ?></small></h2>

  <h3 style="margin:10px 0 6px">Responsables de filière (<?= count($fr) ?>/<?= MAX_RESPONSABLES ?>)</h3>
  <?php if (!$fr): ?><p class="vide" style="padding:6px 0">Aucun responsable nommé.</p><?php endif; ?>
  <?php foreach ($fr as $r): ?>
    <div class="obs info" style="align-items:center">
      <div style="display:flex;gap:10px;align-items:center"><?= avatar($r, 'avatar-sm') ?><div><b><?= e($r['prenom'] . ' ' . mb_strtoupper($r['nom'])) ?></b><br><small>nommé(e) le <?= e(date('d/m/Y', strtotime($r['nomme_le']))) ?></small></div></div>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="resp_del"><input type="hidden" name="filiere_id" value="<?= (int)$f['id'] ?>"><input type="hidden" name="enseignant_id" value="<?= (int)$r['tid'] ?>"><button class="btn btn-sm btn-danger" type="submit"><?= icon('x') ?> Retirer</button></form>
    </div>
  <?php endforeach; ?>
  <?php if (count($fr) < MAX_RESPONSABLES): $deja = array_column($fr, 'tid'); ?>
    <form method="post" class="decision"><?= csrf_field() ?><input type="hidden" name="action" value="resp_add"><input type="hidden" name="filiere_id" value="<?= (int)$f['id'] ?>">
      <select name="enseignant_id" required aria-label="Professeur"><option value="">— Choisir un professeur —</option>
        <?php foreach ($profs as $p): if (in_array($p['id'], $deja)) continue; ?><option value="<?= (int)$p['id'] ?>"><?= e($p['prenom'] . ' ' . mb_strtoupper($p['nom'])) ?></option><?php endforeach; ?></select>
      <button class="btn btn-sm" type="submit"><?= icon('check') ?> Nommer responsable</button></form>
  <?php endif; ?>

  <h3 style="margin:18px 0 6px">Délégués de classe (1 par niveau)</h3>
  <div class="table-wrap"><table class="stack"><thead><tr><th>Niveau</th><th>Délégué actuel</th><th>Nommer / remplacer</th></tr></thead><tbody>
  <?php foreach (NIVEAUX as $niv): $d = $deleg[$f['id']][$niv] ?? null; $liste = $cand[$f['id']][$niv] ?? []; ?>
    <tr><td data-label="Niveau"><b><?= e($niv) ?></b> <small class="muted">(<?= count($liste) ?> étudiant<?= count($liste) > 1 ? 's' : '' ?>)</small></td>
      <td data-label="Délégué"><?php if ($d): ?><span style="display:inline-flex;gap:8px;align-items:center"><?= avatar($d, 'avatar-sm') ?><b><?= e($d['prenom'] . ' ' . mb_strtoupper($d['nom'])) ?></b></span>
        <form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="del_del"><input type="hidden" name="filiere_id" value="<?= (int)$f['id'] ?>"><input type="hidden" name="niveau" value="<?= e($niv) ?>"><button class="btn btn-sm btn-gris" type="submit">Retirer</button></form>
        <?php else: ?><span class="muted">Aucun</span><?php endif; ?></td>
      <td data-label="Nommer"><?php if ($liste): ?>
        <form method="post" class="decision"><?= csrf_field() ?><input type="hidden" name="action" value="del_set"><input type="hidden" name="filiere_id" value="<?= (int)$f['id'] ?>"><input type="hidden" name="niveau" value="<?= e($niv) ?>">
          <select name="etudiant_id" required aria-label="Étudiant"><option value="">— Choisir —</option><?php foreach ($liste as $c): ?><option value="<?= (int)$c['id'] ?>" <?= $d && $d['eid'] == $c['id'] ? 'selected' : '' ?>><?= e(mb_strtoupper($c['nom']) . ' ' . $c['prenom']) ?></option><?php endforeach; ?></select>
          <button class="btn btn-sm" type="submit">Valider</button></form>
        <?php else: ?><span class="muted">Aucun étudiant actif</span><?php endif; ?></td></tr>
  <?php endforeach; ?></tbody></table></div>
</div>
<?php endforeach; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
