<?php
/**
 * admin/nominations.php — L'administrateur nomme :
 *   - 2 responsables au plus par filière (étudiants de la filière) : appel + surveillance + rapports des délégués ;
 *   - 1 délégué par classe (filière + niveau d'étude) : liste de classe + rapports à l'administration.
 * Chaque personne nommée (ou révoquée) est notifiée ; son espace s'adapte immédiatement.
 */
require_once __DIR__ . '/../includes/auth.php';
$u = require_role('admin', 'secretaire');
$SELF = $u['role'] === 'secretaire' ? 'secretaire/nominations.php' : 'admin/nominations.php';
$pdo = db();
/** Trouve un étudiant actif par matricule, e-mail ou « nom prénom » exact (une seule personne), dans la filière (et la classe) indiquées. */
function etudiant_par_reference(PDO $pdo, string $ref, int $fid, ?string $niveau = null): int
{
    $ref = trim($ref);
    if ($ref === '') throw new RuntimeException('Saisis le matricule (ou l\'e-mail) de l\'étudiant.');
    $w = "us.statut = 'actif' AND e.filiere_id = ?" . ($niveau ? ' AND e.niveau = ?' : '');
    $par = $niveau ? [$fid, $niveau] : [$fid];
    $q = $pdo->prepare("SELECT e.id FROM etudiants e JOIN users us ON us.id = e.user_id WHERE $w AND (e.matricule = ? OR us.email = ?) LIMIT 2");
    $q->execute(array_merge($par, [$ref, $ref]));
    $ids = $q->fetchAll(PDO::FETCH_COLUMN);
    if (count($ids) === 1) return (int)$ids[0];
    $q = $pdo->prepare("SELECT e.id FROM etudiants e JOIN users us ON us.id = e.user_id WHERE $w AND (CONCAT(us.nom, ' ', us.prenom) = ? OR CONCAT(us.prenom, ' ', us.nom) = ?) LIMIT 3");
    $q->execute(array_merge($par, [$ref, $ref]));
    $ids = $q->fetchAll(PDO::FETCH_COLUMN);
    if (count($ids) === 1) return (int)$ids[0];
    if (count($ids) > 1) throw new RuntimeException('Plusieurs étudiants portent ce nom : utilise le matricule.');
    throw new RuntimeException('Aucun étudiant actif trouvé avec « ' . $ref . ' » dans cette ' . ($niveau ? 'classe.' : 'filière.'));
}

const MAX_RESPONSABLES = 2;
resp_etu_table();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = post('action');
        $fid = (int)post('filiere_id');
        $st = $pdo->prepare('SELECT code FROM filieres WHERE id = ?'); $st->execute([$fid]);
        $code = $st->fetchColumn();
        if ($code === false) throw new RuntimeException('Filière introuvable.');
        $pdo->beginTransaction();

        if ($action === 'resp_add') {
            $rang = (int)post('rang'); $eid = (int)post('etudiant_id') ?: etudiant_par_reference($pdo, post('ref'), $fid);
            if (!in_array($rang, [1, 2], true)) throw new RuntimeException('Choisis la place : 1er ou 2ème responsable.');
            $pris = $pdo->prepare('SELECT COUNT(*) FROM responsables_etudiants WHERE filiere_id = ? AND rang = ? FOR UPDATE'); $pris->execute([$fid, $rang]);
            if ((int)$pris->fetchColumn() > 0) throw new RuntimeException('La place de ' . ($rang === 1 ? '1er' : '2ème') . ' responsable est déjà prise. Retire d\'abord la personne en place.');
            $q = $pdo->prepare("SELECT e.user_id FROM etudiants e JOIN users us ON us.id = e.user_id WHERE e.id = ? AND e.filiere_id = ? AND us.statut = 'actif'"); $q->execute([$eid, $fid]);
            $uid = $q->fetchColumn();
            if (!$uid) throw new RuntimeException('Le responsable doit être un étudiant actif de cette filière (' . $code . ').');
            $deja = $pdo->prepare('SELECT COUNT(*) FROM responsables_etudiants WHERE filiere_id = ? AND etudiant_id = ?'); $deja->execute([$fid, $eid]);
            if ((int)$deja->fetchColumn() > 0) throw new RuntimeException('Cet étudiant est déjà responsable de cette filière.');
            $pdo->prepare('INSERT INTO responsables_etudiants (filiere_id, etudiant_id, nomme_par, rang) VALUES (?,?,?,?)')->execute([$fid, $eid, $u['id'], $rang]);
            notifier((int)$uid, 'Nomination : responsable de filière', 'Tu as été nommé(e) ' . ($rang === 1 ? '1er' : '2ème') . ' responsable de la filière ' . $code . '. Un espace « Responsable » est disponible dans ton menu : annonces, surveillance, rapports des délégués, liste des étudiants.', 'enseignant/filiere.php', 'succes');
            journaliser('nomination_responsable', $code . ' — étudiant #' . $eid);
            flash('ok', 'Responsable nommé(e) pour ' . $code . '. Il/elle a été notifié(e).');
        } elseif ($action === 'resp_del') {
            $tid = (int)post('enseignant_id'); $eid = (int)post('etudiant_id');
            if ($eid) { $q = $pdo->prepare('SELECT e.user_id FROM responsables_etudiants r JOIN etudiants e ON e.id = r.etudiant_id WHERE r.filiere_id = ? AND r.etudiant_id = ?'); $q->execute([$fid, $eid]); }
            else { $q = $pdo->prepare('SELECT t.user_id FROM responsables_filiere r JOIN enseignants t ON t.id = r.enseignant_id WHERE r.filiere_id = ? AND r.enseignant_id = ?'); $q->execute([$fid, $tid]); }
            if ($uid = $q->fetchColumn()) {
                if ($eid) $pdo->prepare('DELETE FROM responsables_etudiants WHERE filiere_id = ? AND etudiant_id = ?')->execute([$fid, $eid]);
                else $pdo->prepare('DELETE FROM responsables_filiere WHERE filiere_id = ? AND enseignant_id = ?')->execute([$fid, $tid]);
                notifier((int)$uid, 'Fin de ta responsabilité', 'Tu n\'es plus responsable de la filière ' . $code . '.', 'dashboard.php', 'info');
                journaliser('fin_responsable', $code . ' — enseignant #' . $tid);
                flash('ok', 'Responsable retiré(e).');
            }
        } elseif ($action === 'del_set') {
            $niveau = post('niveau');
            if (!in_array($niveau, NIVEAUX, true)) throw new RuntimeException('Niveau invalide.');
            $eid = (int)post('etudiant_id') ?: etudiant_par_reference($pdo, post('ref'), $fid, $niveau);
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
        if ($pdo->inTransaction()) $pdo->commit();
    } catch (RuntimeException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('err', $ex->getMessage());
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('err', message_erreur_bdd($ex));
    }
    redirect($SELF . '#f' . (int)post('filiere_id'));
}

$filieres = $pdo->query('SELECT id, code, nom FROM filieres ORDER BY code')->fetchAll();
$resps = [];
foreach ($pdo->query('SELECT r.filiere_id, t.id AS tid, 0 AS eid, us.nom, us.prenom, us.photo, r.nomme_le, \'Professeur\' AS qui, 0 AS rang FROM responsables_filiere r JOIN enseignants t ON t.id = r.enseignant_id JOIN users us ON us.id = t.user_id
  UNION ALL SELECT r.filiere_id, 0, e.id, us.nom, us.prenom, us.photo, r.nomme_le, \'Étudiant\', r.rang FROM responsables_etudiants r JOIN etudiants e ON e.id = r.etudiant_id JOIN users us ON us.id = e.user_id ORDER BY nomme_le') as $r) $resps[$r['filiere_id']][] = $r;
$deleg = [];
foreach ($pdo->query('SELECT d.filiere_id, d.niveau, e.id AS eid, us.nom, us.prenom, us.photo FROM delegues d JOIN etudiants e ON e.id = d.etudiant_id JOIN users us ON us.id = e.user_id') as $d) $deleg[$d['filiere_id']][$d['niveau']] = $d;
$nb_classe = [];   // effectifs actifs par classe (une seule requête groupée)
foreach ($pdo->query("SELECT e.filiere_id, e.niveau, COUNT(*) AS n FROM etudiants e JOIN users us ON us.id = e.user_id WHERE us.statut = 'actif' GROUP BY e.filiere_id, e.niveau") as $c) $nb_classe[$c['filiere_id']][$c['niveau']] = (int)$c['n'];

$titre_page = 'Nominations';
require __DIR__ . '/../includes/header.php';
?>
<div class="alert alert-info">Tu nommes ici <b>2 responsables par filière</b> (1er et 2ème, étudiants de la filière) et <b>1 délégué par classe</b> (filière + niveau d'étude). Les personnes nommées sont notifiées et leur espace s'adapte immédiatement.</div>

<?php foreach ($filieres as $f): $fr = $resps[$f['id']] ?? []; ?>
<div class="card" id="f<?= (int)$f['id'] ?>">
  <h2><?= icon('layers') ?> <?= e($f['code']) ?> <small class="muted">· <?= e($f['nom']) ?></small></h2>

  <h3 style="margin:10px 0 6px">Responsables de filière (2 places)</h3>
  <?php foreach ($fr as $r): if ($r['rang'] > 0) continue; ?>
    <div class="obs info" style="align-items:center">
      <div style="display:flex;gap:10px;align-items:center"><?= avatar($r, 'avatar-sm') ?><div><b><?= e($r['prenom'] . ' ' . mb_strtoupper($r['nom'])) ?></b><br><small>Professeur (ancienne nomination) · à retirer pour passer aux étudiants</small></div></div>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="resp_del"><input type="hidden" name="filiere_id" value="<?= (int)$f['id'] ?>"><input type="hidden" name="enseignant_id" value="<?= (int)$r['tid'] ?>"><input type="hidden" name="etudiant_id" value="0"><button class="btn btn-sm btn-danger" type="submit"><?= icon('x') ?> Retirer</button></form>
    </div>
  <?php endforeach; ?>
  <?php foreach ([1 => '1er responsable', 2 => '2ème responsable'] as $rg => $lib):
    $tenant = null; foreach ($fr as $r) if ((int)$r['rang'] === $rg) $tenant = $r; $deja = array_column(array_filter($fr, fn($x) => $x['rang'] > 0), 'eid'); ?>
    <div class="obs info" style="align-items:center;flex-wrap:wrap;gap:8px">
      <b style="min-width:130px"><?= e($lib) ?></b>
      <?php if ($tenant): ?>
        <div style="display:flex;gap:10px;align-items:center;flex:1"><?= avatar($tenant, 'avatar-sm') ?><div><b><?= e($tenant['prenom'] . ' ' . mb_strtoupper($tenant['nom'])) ?></b><br><small>nommé(e) le <?= e(date('d/m/Y', strtotime($tenant['nomme_le']))) ?></small></div></div>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="resp_del"><input type="hidden" name="filiere_id" value="<?= (int)$f['id'] ?>"><input type="hidden" name="enseignant_id" value="0"><input type="hidden" name="etudiant_id" value="<?= (int)$tenant['eid'] ?>"><button class="btn btn-sm btn-danger" type="submit"><?= icon('x') ?> Retirer</button></form>
      <?php else: ?>
        <form method="post" class="decision" style="flex:1"><?= csrf_field() ?><input type="hidden" name="action" value="resp_add"><input type="hidden" name="filiere_id" value="<?= (int)$f['id'] ?>"><input type="hidden" name="rang" value="<?= $rg ?>">
          <input name="ref" required maxlength="150" placeholder="Matricule ou e-mail de l'étudiant" aria-label="<?= e($lib) ?>" autocomplete="off">
          <button class="btn btn-sm" type="submit"><?= icon('check') ?> Nommer</button></form>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>

  <h3 style="margin:18px 0 6px">Délégués de classe (1 par niveau)</h3>
  <div class="table-wrap"><table class="stack"><thead><tr><th>Niveau</th><th>Délégué actuel</th><th>Nommer / remplacer</th></tr></thead><tbody>
  <?php foreach (NIVEAUX as $niv): $d = $deleg[$f['id']][$niv] ?? null; $nbc = $nb_classe[$f['id']][$niv] ?? 0; ?>
    <tr><td data-label="Niveau"><b><?= e($niv) ?></b> <small class="muted">(<?= $nbc ?> étudiant<?= $nbc > 1 ? 's' : '' ?>)</small></td>
      <td data-label="Délégué"><?php if ($d): ?><span style="display:inline-flex;gap:8px;align-items:center"><?= avatar($d, 'avatar-sm') ?><b><?= e($d['prenom'] . ' ' . mb_strtoupper($d['nom'])) ?></b></span>
        <form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="del_del"><input type="hidden" name="filiere_id" value="<?= (int)$f['id'] ?>"><input type="hidden" name="niveau" value="<?= e($niv) ?>"><button class="btn btn-sm btn-gris" type="submit">Retirer</button></form>
        <?php else: ?><span class="muted">Aucun</span><?php endif; ?></td>
      <td data-label="Nommer"><?php if ($nbc): ?>
        <form method="post" class="decision"><?= csrf_field() ?><input type="hidden" name="action" value="del_set"><input type="hidden" name="filiere_id" value="<?= (int)$f['id'] ?>"><input type="hidden" name="niveau" value="<?= e($niv) ?>">
          <input name="ref" required maxlength="150" placeholder="Matricule ou e-mail" aria-label="Étudiant" autocomplete="off">
          <button class="btn btn-sm" type="submit">Valider</button></form>
        <?php else: ?><span class="muted">Aucun étudiant actif</span><?php endif; ?></td></tr>
  <?php endforeach; ?></tbody></table></div>
</div>
<?php endforeach; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
