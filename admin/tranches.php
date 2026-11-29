<?php
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');
$pdo = db();
$filieres = $pdo->query('SELECT id, code, nom, frais_scolarite FROM filieres ORDER BY code')->fetchAll();
$fid = (int)($_GET['filiere'] ?? $_POST['filiere'] ?? ($filieres[0]['id'] ?? 0));

function recalculer_frais(PDO $pdo, int $fid): void
{
    $pdo->prepare('UPDATE filieres SET frais_scolarite = (SELECT COALESCE(SUM(montant),0) FROM tranches WHERE filiere_id = ?) WHERE id = ?')->execute([$fid, $fid]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $fid > 0) {
    try {
        $action = post('action');
        if ($action === 'save') {
            $id = (int)post('id'); $lib = post('libelle'); $montant = (int)post('montant'); $date = post('date_limite');
            if ($lib === '') throw new RuntimeException('Donne un nom à la tranche (ex. « 1re tranche »).');
            if ($montant <= 0) throw new RuntimeException('Le montant doit être supérieur à 0.');
            if ($date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) throw new RuntimeException('Date invalide.');
            if ($id > 0) {
                $pdo->prepare('UPDATE tranches SET libelle=?, montant=?, date_limite=? WHERE id=? AND filiere_id=?')->execute([$lib, $montant, $date ?: null, $id, $fid]);
            } else {
                $st = $pdo->prepare('SELECT COALESCE(MAX(numero),0) + 1 FROM tranches WHERE filiere_id = ?');
                $st->execute([$fid]);
                $pdo->prepare('INSERT INTO tranches (filiere_id, numero, libelle, montant, date_limite) VALUES (?,?,?,?,?)')->execute([$fid, (int)$st->fetchColumn(), $lib, $montant, $date ?: null]);
            }
            recalculer_frais($pdo, $fid);
            journaliser('tranche_enregistree', 'filière #' . $fid . ' : ' . $lib . ' ' . $montant);
            flash('ok', 'Tranche enregistrée. Frais annuels de la filière mis à jour.');
        } elseif ($action === 'delete') {
            $pdo->prepare('DELETE FROM tranches WHERE id = ? AND filiere_id = ?')->execute([(int)post('id'), $fid]);
            // renumérotation 1..n
            $ids = $pdo->prepare('SELECT id FROM tranches WHERE filiere_id = ? ORDER BY numero');
            $ids->execute([$fid]);
            $pdo->prepare('UPDATE tranches SET numero = numero + 100 WHERE filiere_id = ?')->execute([$fid]);
            $n = 1;
            foreach ($ids->fetchAll(PDO::FETCH_COLUMN) as $tid) $pdo->prepare('UPDATE tranches SET numero = ? WHERE id = ?')->execute([$n++, $tid]);
            recalculer_frais($pdo, $fid);
            journaliser('tranche_supprimee', 'filière #' . $fid);
            flash('ok', 'Tranche supprimée.');
        }
    } catch (RuntimeException $ex) {
        flash('err', $ex->getMessage());
    } catch (PDOException $ex) {
        flash('err', message_erreur_bdd($ex));
    }
    redirect('admin/tranches.php?filiere=' . $fid);
}

$tranches = $fid ? tranches_filiere($pdo, $fid) : [];
$edit = null;
foreach ($tranches as $t) if ((int)$t['id'] === (int)($_GET['edit'] ?? 0)) $edit = $t;
$fil = null;
foreach ($filieres as $f) if ((int)$f['id'] === $fid) $fil = $f;

$titre_page = 'Échéancier de scolarité';
require __DIR__ . '/../includes/header.php';
?>
<div class="card">
  <h2><?= icon('layers') ?> Choisir la filière</h2>
  <form method="get" class="form-grid">
    <div><label>Filière</label><select name="filiere"><?php foreach ($filieres as $f): ?><option value="<?= (int)$f['id'] ?>" <?= (int)$f['id'] === $fid ? 'selected' : '' ?>><?= e($f['code'] . ' — ' . $f['nom']) ?></option><?php endforeach; ?></select></div>
    <div class="full"><button class="btn">Afficher</button></div>
  </form>
</div>

<?php if ($fil): ?>
<div class="card">
  <h2><?= icon('wallet') ?> <?= $edit ? 'Modifier la tranche' : 'Ajouter une tranche' ?> · <?= e($fil['code']) ?></h2>
  <p class="muted">Les versements d'un étudiant remplissent les tranches dans l'ordre. Les frais annuels de la filière sont la somme des tranches (actuellement <b><?= e(fcfa($fil['frais_scolarite'])) ?></b>).</p>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="filiere" value="<?= $fid ?>"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <div class="form-grid">
      <div><label>Nom</label><input name="libelle" required maxlength="60" value="<?= e($edit['libelle'] ?? '') ?>" placeholder="1re tranche (inscription)"></div>
      <div><label>Montant (FCFA)</label><input type="number" name="montant" min="1" step="500" required value="<?= (int)($edit['montant'] ?? 0) ?: '' ?>"></div>
      <div><label>Date limite (facultatif)</label><input type="date" name="date_limite" value="<?= e($edit['date_limite'] ?? '') ?>"></div>
    </div>
    <p><button class="btn"><?= $edit ? 'Enregistrer' : 'Ajouter la tranche' ?></button> <?php if ($edit): ?><a class="btn btn-light" href="<?= e(url('admin/tranches.php?filiere=' . $fid)) ?>">Annuler</a><?php endif; ?></p>
  </form>
</div>

<div class="card">
  <h2><?= icon('list') ?> Tranches de <?= e($fil['code']) ?></h2>
  <?php if (!$tranches): ?><p class="vide">Aucune tranche : la scolarité se paie en une fois (<?= e(fcfa($fil['frais_scolarite'])) ?>).</p><?php else: ?>
  <div class="table-wrap"><table class="stack"><thead><tr><th>N°</th><th>Nom</th><th>Montant</th><th>Cumul à payer</th><th>Date limite</th><th></th></tr></thead><tbody>
  <?php $cumul = 0; foreach ($tranches as $t): $cumul += (int)$t['montant']; ?>
    <tr><td data-label="N°"><?= (int)$t['numero'] ?></td><td data-label="Nom"><b><?= e($t['libelle']) ?></b></td><td data-label="Montant"><?= e(fcfa($t['montant'])) ?></td>
      <td data-label="Cumul"><?= e(fcfa($cumul)) ?></td><td data-label="Date limite"><?= $t['date_limite'] ? e(date_fr($t['date_limite'])) : '—' ?></td>
      <td class="actions"><a class="btn btn-sm btn-light" href="<?= e(url('admin/tranches.php?filiere=' . $fid . '&edit=' . (int)$t['id'])) ?>">Modifier</a>
        <form method="post" data-confirm="Supprimer cette tranche ?"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="filiere" value="<?= $fid ?>"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><button class="btn btn-sm btn-danger">Supprimer</button></form></td></tr>
  <?php endforeach; ?></tbody></table></div>
  <?php endif; ?>
</div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
