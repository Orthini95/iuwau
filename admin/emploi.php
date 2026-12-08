<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/vues.php';
require_role('admin');
$pdo = db();

$cours = $pdo->query(
    'SELECT c.id, c.code, c.intitule, c.niveau, c.filiere_id, c.enseignant_id, f.code AS filiere
     FROM cours c JOIN filieres f ON f.id = c.filiere_id ORDER BY f.code, c.niveau, c.code'
)->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $action = post('action');
        if ($action === 'add') {
            $cours_id = (int)post('cours_id'); $jour = post('jour'); $debut = post('heure_debut'); $fin = post('heure_fin'); $salle = post('salle');
            $c = null;
            foreach ($cours as $x) if ((int)$x['id'] === $cours_id) $c = $x;
            if (!$c || !in_array($jour, JOURS, true) || $debut === '' || $fin === '') throw new RuntimeException('Cours, jour et horaires sont obligatoires.');
            if ($fin <= $debut) throw new RuntimeException('L\'heure de fin doit être après l\'heure de début.');

            // Détection des conflits : même salle, même professeur ou même classe sur un créneau qui se chevauche
            $st = $pdo->prepare(
                'SELECT s.salle, c.code, c.enseignant_id, c.filiere_id, c.niveau FROM emploi_du_temps s JOIN cours c ON c.id = s.cours_id
                 WHERE s.jour = ? AND s.heure_debut < ? AND s.heure_fin > ?'
            );
            $st->execute([$jour, $fin, $debut]);
            foreach ($st->fetchAll() as $o) {
                if ($salle !== '' && strcasecmp((string)$o['salle'], $salle) === 0) throw new RuntimeException('Conflit : la salle « ' . $salle . ' » est déjà occupée (cours ' . $o['code'] . ') à ce moment-là.');
                if ($c['enseignant_id'] && (int)$o['enseignant_id'] === (int)$c['enseignant_id']) throw new RuntimeException('Conflit : ce professeur donne déjà un autre cours (' . $o['code'] . ') à ce moment-là.');
                if ((int)$o['filiere_id'] === (int)$c['filiere_id'] && $o['niveau'] === $c['niveau']) throw new RuntimeException('Conflit : la classe ' . $c['filiere'] . ' ' . $c['niveau'] . ' a déjà un cours (' . $o['code'] . ') à ce moment-là.');
            }
            $pdo->prepare('INSERT INTO emploi_du_temps (cours_id, jour, heure_debut, heure_fin, salle) VALUES (?,?,?,?,?)')->execute([$cours_id, $jour, $debut, $fin, $salle ?: null]);
            require_once __DIR__ . '/../includes/webpush.php';
            notifier_programme((int)$cours_id, 'nouvelle séance le ' . $jour . ' de ' . substr($debut, 0, 5) . ' à ' . substr($fin, 0, 5) . ($salle !== '' ? ' en ' . $salle : ''));
            flash('ok', 'Séance ajoutée.');
        } elseif ($action === 'delete') {
            $sc = $pdo->prepare('SELECT cours_id, jour, heure_debut FROM emploi_du_temps WHERE id = ?'); $sc->execute([(int)post('id')]); $sc = $sc->fetch();
            $pdo->prepare('DELETE FROM emploi_du_temps WHERE id = ?')->execute([(int)post('id')]);
            if ($sc) { require_once __DIR__ . '/../includes/webpush.php'; notifier_programme((int)$sc['cours_id'], 'séance du ' . $sc['jour'] . ' à ' . substr($sc['heure_debut'], 0, 5) . ' annulée'); }
            flash('ok', 'Séance supprimée.');
        }
    } catch (RuntimeException $ex) {
        flash('err', $ex->getMessage());
    } catch (PDOException $ex) {
        flash('err', message_erreur_bdd($ex));
    }
    redirect('admin/emploi.php');
}

$seances = $pdo->query(
    'SELECT s.id, s.jour, s.heure_debut, s.heure_fin, s.salle, c.code, c.intitule, c.niveau, f.code AS filiere, u.nom AS ens_nom, u.prenom AS ens_prenom
     FROM emploi_du_temps s JOIN cours c ON c.id = s.cours_id JOIN filieres f ON f.id = c.filiere_id
     LEFT JOIN enseignants t ON t.id = c.enseignant_id LEFT JOIN users u ON u.id = t.user_id'
)->fetchAll();
$ordre = array_flip(JOURS);
usort($seances, fn($a, $b) => [$ordre[$a['jour']], $a['heure_debut']] <=> [$ordre[$b['jour']], $b['heure_debut']]);

$titre_page = 'Emploi du temps';
require __DIR__ . '/../includes/header.php';
?>
<?php if (!$cours): ?>
  <div class="alert alert-err">Crée d'abord des <a href="<?= e(url('admin/cours.php')) ?>">cours</a>.</div>
<?php else: ?>
<div class="card">
  <h2><?= icon('plus') ?> Ajouter une séance</h2>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="add">
    <div class="form-grid">
      <div class="full"><label>Cours</label><select name="cours_id" required><?php foreach ($cours as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['filiere'] . ' ' . $c['niveau'] . ' — ' . $c['code'] . ' ' . $c['intitule']) ?></option><?php endforeach; ?></select></div>
      <div><label>Jour</label><select name="jour"><?php foreach (JOURS as $j): ?><option><?= e($j) ?></option><?php endforeach; ?></select></div>
      <div><label>Début</label><input type="time" name="heure_debut" required></div>
      <div><label>Fin</label><input type="time" name="heure_fin" required></div>
      <div><label>Salle</label><input name="salle" placeholder="Salle A1"></div>
    </div>
    <button class="btn" type="submit"><?= icon('check') ?> Ajouter</button>
    <p class="aide">Les conflits de salle, de professeur ou de classe sont détectés automatiquement.</p>
  </form>
</div>
<?php endif; ?>

<div class="card">
  <h2>Toutes les séances (<?= count($seances) ?>)</h2>
  <?php if (!$seances): ?><p class="vide">Aucune séance programmée.</p><?php else: ?>
  <div class="table-wrap"><table class="stack">
    <thead><tr><th>Jour</th><th>Horaire</th><th>Cours</th><th>Classe</th><th>Professeur</th><th>Salle</th><th></th></tr></thead><tbody>
    <?php foreach ($seances as $s): ?>
      <tr><td data-label="Jour"><b><?= e($s['jour']) ?></b></td><td data-label="Horaire"><?= e(heure_fr($s['heure_debut']) . ' – ' . heure_fr($s['heure_fin'])) ?></td>
        <td data-label="Cours"><?= e($s['code'] . ' — ' . $s['intitule']) ?></td><td data-label="Classe"><span class="badge"><?= e($s['filiere'] . ' ' . $s['niveau']) ?></span></td>
        <td data-label="Professeur"><?= $s['ens_nom'] ? e($s['ens_prenom'] . ' ' . $s['ens_nom']) : '<span class="muted">—</span>' ?></td><td data-label="Salle"><?= e($s['salle']) ?></td>
        <td class="actions"><form method="post" data-confirm="Supprimer cette séance ?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button class="btn btn-sm btn-danger" type="submit"><?= icon('trash') ?></button></form></td></tr>
    <?php endforeach; ?></tbody></table></div>
  <?php endif; ?>
</div>
<p class="mt"><a class="btn btn-light" href="<?= e(url('admin/emplois_pdf.php')) ?>"><?= icon('download') ?> Emplois du temps en PDF (par classe ou professeur)</a></p>
<?php require __DIR__ . '/../includes/footer.php'; ?>
