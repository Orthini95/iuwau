<?php
/**
 * surveillance.php — Suivi disciplinaire (retards, indiscipline, tricherie, félicitations...).
 * Partagé par l'administration (tous les étudiants) et le responsable de filière (ses filières seulement).
 */
require_once __DIR__ . '/helpers.php';

/** Identifiants des filières que l'utilisateur peut surveiller (null = toutes). */
function filieres_surveillables(array $u): ?array
{
    if ($u['role'] === 'admin') return null;
    return array_map('intval', array_column(filieres_du_responsable((int)$u['id']), 'id'));
}

function page_surveillance(array $u, string $retour): void
{
    $pdo = db();
    $fils = filieres_surveillables($u);
    $filtre = $fils === null ? '' : ($fils ? ' AND e.filiere_id IN (' . implode(',', $fils) . ')' : ' AND 1=0');

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            if (post('action') === 'add') {
                $eid = (int)post('etudiant_id');
                if (!$eid && trim(post('matricule')) !== '') {   // grands effectifs : recherche par matricule
                    $m = $pdo->prepare("SELECT e.id FROM etudiants e WHERE e.matricule = ?$filtre"); $m->execute([strtoupper(trim(post('matricule')))]);
                    $eid = (int)$m->fetchColumn();
                }
                $type = post('type'); $grav = post('gravite');
                $date = post('date_faits') ?: date('Y-m-d'); $desc = trim(post('description'));
                if (!isset(TYPES_INCIDENT[$type]) || !isset(GRAVITES[$grav])) throw new RuntimeException('Type ou gravité invalide.');
                if ($desc === '' || mb_strlen($desc) > 1000) throw new RuntimeException('Décris les faits (1000 caractères maximum).');
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || strtotime($date) === false || $date > date('Y-m-d')) throw new RuntimeException('Date invalide.');
                $st = $pdo->prepare("SELECT e.id, e.user_id FROM etudiants e JOIN users us ON us.id = e.user_id WHERE e.id = ? AND us.statut = 'actif'$filtre");
                $st->execute([$eid]);
                $cible = $st->fetch();
                if (!$cible) throw new RuntimeException('Étudiant introuvable dans ton périmètre.');
                $visible = isset($_POST['visible_etudiant']) ? 1 : 0;
                $pdo->prepare('INSERT INTO surveillance (etudiant_id, auteur_id, type, gravite, description, date_faits, visible_etudiant) VALUES (?,?,?,?,?,?,?)')
                    ->execute([$eid, $u['id'], $type, $grav, $desc, $date, $visible]);
                if ($visible) notifier((int)$cible['user_id'], $type === 'felicitation' ? 'Félicitations' : 'Observation disciplinaire', TYPES_INCIDENT[$type] . ' du ' . date_fr($date) . '.', 'etudiant/presences.php', $type === 'felicitation' ? 'succes' : 'alerte');
                if ($grav === 'grave' && $u['role'] !== 'admin') notifier_admins('Incident grave signalé', TYPES_INCIDENT[$type] . ' — signalé par ' . $u['prenom'] . ' ' . $u['nom'], 'admin/surveillance.php');
                journaliser('surveillance_ajout', TYPES_INCIDENT[$type] . ' étudiant #' . $eid);
                flash('ok', 'Observation enregistrée.');
            } elseif (post('action') === 'delete') {
                $st = $pdo->prepare("SELECT s.id FROM surveillance s JOIN etudiants e ON e.id = s.etudiant_id WHERE s.id = ?$filtre" . ($u['role'] === 'admin' ? '' : ' AND s.auteur_id = ' . (int)$u['id']));
                $st->execute([(int)post('id')]);
                if ($st->fetchColumn()) {
                    $pdo->prepare('DELETE FROM surveillance WHERE id = ?')->execute([(int)post('id')]);
                    journaliser('surveillance_suppr', '#' . (int)post('id'));
                    flash('ok', 'Observation supprimée.');
                } else {
                    throw new RuntimeException('Tu ne peux supprimer que tes propres observations.');
                }
            }
        } catch (RuntimeException $ex) {
            flash('err', $ex->getMessage());
        } catch (PDOException $ex) {
            flash('err', message_erreur_bdd($ex));
        }
        redirect($retour);
    }

    $nb_etus = (int)$pdo->query("SELECT COUNT(*) FROM etudiants e JOIN users us ON us.id = e.user_id WHERE us.statut = 'actif'$filtre")->fetchColumn();
    $liste_deroulante = $nb_etus > 0 && $nb_etus <= 300;   // au-delà : saisie du matricule (une liste de 10 000 noms serait lourde)
    $etus = $liste_deroulante ? $pdo->query("SELECT e.id, e.matricule, us.nom, us.prenom, f.code, e.niveau FROM etudiants e JOIN users us ON us.id = e.user_id JOIN filieres f ON f.id = e.filiere_id WHERE us.statut = 'actif'$filtre ORDER BY us.nom, us.prenom")->fetchAll() : [];
    $fe_mat = '';
    if (isset($_GET['e']) && (int)$_GET['e'] && !$liste_deroulante) { $mm = $pdo->prepare('SELECT matricule FROM etudiants WHERE id = ?'); $mm->execute([(int)$_GET['e']]); $fe_mat = (string)$mm->fetchColumn(); }
    $fe = (int)($_GET['e'] ?? 0);
    $liste = $pdo->query("SELECT s.*, us.nom, us.prenom, e.matricule, f.code, e.niveau, a.prenom AS a_prenom, a.nom AS a_nom
        FROM surveillance s JOIN etudiants e ON e.id = s.etudiant_id JOIN users us ON us.id = e.user_id JOIN filieres f ON f.id = e.filiere_id
        LEFT JOIN users a ON a.id = s.auteur_id WHERE 1=1$filtre" . ($fe ? ' AND e.id = ' . $fe : '') . ' ORDER BY s.date_faits DESC, s.id DESC LIMIT 100')->fetchAll();
    ?>
<div class="card">
  <h2><?= icon('eye') ?> Nouvelle observation</h2>
  <?php if (!$nb_etus): ?><p class="vide">Aucun étudiant dans ton périmètre.</p><?php else: ?>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="add">
    <div class="form-grid">
      <div class="full"><?php if ($liste_deroulante): ?><label for="etudiant_id">Étudiant</label><select id="etudiant_id" name="etudiant_id" required><option value="">— Choisir —</option>
        <?php foreach ($etus as $x): ?><option value="<?= (int)$x['id'] ?>" <?= sel($fe, $x['id']) ?>><?= e(mb_strtoupper($x['nom']) . ' ' . $x['prenom'] . ' · ' . $x['code'] . ' ' . $x['niveau']) ?></option><?php endforeach; ?></select>
        <?php else: ?><label for="matricule">Matricule de l'étudiant</label><input id="matricule" name="matricule" required maxlength="30" value="<?= e($fe_mat) ?>" placeholder="ex. M26000123" autocomplete="off"><?php endif; ?></div>
      <div><label for="type">Type</label><select id="type" name="type"><?php foreach (TYPES_INCIDENT as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
      <div><label for="gravite">Gravité</label><select id="gravite" name="gravite"><?php foreach (GRAVITES as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
      <div><label for="date_faits">Date des faits</label><input type="date" id="date_faits" name="date_faits" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>"></div>
      <div class="full"><label for="description">Description</label><textarea id="description" name="description" required maxlength="1000" style="min-height:90px"></textarea></div>
      <div class="full"><label class="check"><input type="checkbox" name="visible_etudiant" value="1" checked> Visible par l'étudiant (il est notifié)</label></div>
    </div>
    <button class="btn" type="submit"><?= icon('check') ?> Enregistrer</button>
  </form><?php endif; ?>
</div>
<div class="card">
  <h2>Observations récentes (<?= count($liste) ?>)</h2>
  <?php if (!$liste): ?><p class="vide">Aucune observation.</p><?php else: ?>
  <?php foreach ($liste as $o): ?>
    <div class="obs <?= e($o['gravite']) ?>">
      <div><b><?= e(mb_strtoupper($o['nom']) . ' ' . $o['prenom']) ?></b> <small>· <?= e($o['code'] . ' ' . $o['niveau']) ?> · <?= e(date_fr($o['date_faits'])) ?></small><br>
        <span class="badge <?= $o['type'] === 'felicitation' ? 'badge-ok' : ($o['gravite'] === 'grave' ? 'badge-ko' : 'badge-warn') ?>"><?= e(TYPES_INCIDENT[$o['type']]) ?> · <?= e(GRAVITES[$o['gravite']]) ?></span>
        <?= $o['visible_etudiant'] ? '' : '<span class="badge">Interne</span>' ?>
        <p style="margin:6px 0 2px"><?= nl2br(e($o['description'])) ?></p>
        <small>Par <?= e(trim(($o['a_prenom'] ?? '') . ' ' . ($o['a_nom'] ?? '')) ?: '—') ?></small></div>
      <?php if ($u['role'] === 'admin' || (int)$o['auteur_id'] === (int)$u['id']): ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$o['id'] ?>"><button class="btn btn-sm btn-danger" type="submit" aria-label="Supprimer"><?= icon('trash') ?></button></form>
      <?php endif; ?>
    </div>
  <?php endforeach; endif; ?>
</div>
<?php
}
