<?php
/** etudiant/scolarite.php — Ma scolarité : tranches, où payer, déclaration avec preuve, historique et reçus. */
require_once __DIR__ . '/../includes/auth.php';
$u = require_role('etudiant');
$pdo = db();
$eid = etudiant_id_connecte();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $preuve = null;
    try {
        $montant = (int)post('montant'); $mode = post('mode'); $ref = ref_normaliser(post('reference_transaction')); $date = post('date_paiement');
        if ($montant < 1000 || $montant > 5000000) throw new RuntimeException('Montant invalide.');
        $sit0 = situation_scolarite($pdo, $eid);
        if ($sit0['reste'] <= 0) throw new RuntimeException('Ta scolarité est déjà soldée : aucun paiement à déclarer.');
        if ($montant > $sit0['reste']) throw new RuntimeException('Le montant dépasse ce qu\'il te reste à payer (' . fcfa($sit0['reste']) . '). Vérifie le montant.');
        $jr = $pdo->prepare('SELECT COUNT(*) FROM declarations_paiement WHERE etudiant_id = ? AND cree_le > DATE_SUB(NOW(), INTERVAL 1 DAY)'); $jr->execute([$eid]);
        if ($jr->fetchColumn() >= 5) throw new RuntimeException('Trop de déclarations aujourd\'hui. Réessaie demain ou va au secrétariat.');
        if (!in_array($mode, MODES_PAIEMENT, true) || $mode === 'Espèces') throw new RuntimeException('Pour un paiement en espèces, va au secrétariat : le reçu est établi sur place.');
        if ($ref === '' || mb_strlen($ref) > 60) throw new RuntimeException('Indique la référence de la transaction (reçue par SMS ou sur le bordereau).');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date > date('Y-m-d') || $date < date('Y-m-d', strtotime('-120 days'))) throw new RuntimeException('Date invalide.');
        if (reference_deja_utilisee($pdo, $ref)) throw new RuntimeException('Cette référence de transaction est déjà enregistrée. Si tu penses à une erreur, contacte le secrétariat.');
        $att = $pdo->prepare("SELECT COUNT(*) FROM declarations_paiement WHERE etudiant_id = ? AND statut = 'attente'"); $att->execute([$eid]);
        if ($att->fetchColumn() >= 3) throw new RuntimeException('Tu as déjà 3 déclarations en attente de confirmation.');
        if (upload_present('preuve')) $preuve = enregistrer_preuve('preuve');
        elseif (param_bool('preuve_obligatoire')) throw new RuntimeException('Joins une capture d\'écran du SMS de confirmation ou une photo du bordereau.');
        $pdo->prepare('INSERT INTO declarations_paiement (etudiant_id, montant, mode, reference_transaction, preuve, date_paiement) VALUES (?,?,?,?,?,?)')->execute([$eid, $montant, $mode, $ref, $preuve, $date]);
        notifier_personnel_finance('Paiement à confirmer', $u['prenom'] . ' ' . $u['nom'] . ' déclare ' . fcfa($montant) . ' (' . $mode . ').');
        journaliser('paiement_declare', fcfa($montant));
        flash('ok', 'Déclaration envoyée. Le secrétariat va la vérifier et tu seras notifié(e). Tu n\'as rien d\'autre à faire.');
    } catch (RuntimeException $ex) {
        if ($preuve) supprimer_fichier('storage/preuves/' . $preuve);
        flash('err', $ex->getMessage());
    } catch (PDOException $ex) {
        if ($preuve) supprimer_fichier('storage/preuves/' . $preuve);
        flash('err', message_erreur_bdd($ex));
    }
    redirect('etudiant/scolarite.php');
}
$decl = $pdo->prepare('SELECT * FROM declarations_paiement WHERE etudiant_id = ? ORDER BY cree_le DESC LIMIT 10');
$decl->execute([$eid]);
$decl = $decl->fetchAll();

$scol = situation_scolarite($pdo, $eid);
$st = $pdo->prepare('SELECT * FROM paiements WHERE etudiant_id = ? ORDER BY date_paiement DESC, id DESC');
$st->execute([$eid]);
$paiements = $st->fetchAll();
$badge = ['Soldé' => 'badge-ok', 'Partiel' => 'badge-warn', 'Impayé' => 'badge-ko'][$scol['statut']];
$moyens = moyens_paiement_actifs($pdo);
$bloques = [];
foreach (RUBRIQUES_RESTREINTES as $cle => $lib) { if ($r = restriction_scolarite($pdo, $u, $cle)) $bloques[] = $r; }

$titre_page = 'Ma scolarité';
require __DIR__ . '/../includes/header.php';
?>
<?php if ($bloques): $b = $bloques[0]; foreach ($bloques as $x) if ($x['manque'] > $b['manque']) $b = $x; ?>
<div class="alert alert-err"><b>Accès limité.</b> Tu dois d'abord payer <b><?= e(fcfa($b['manque'])) ?></b> pour débloquer : <?= e(implode(', ', array_column($bloques, 'rubrique'))) ?>.</div>
<?php endif; ?>
<div class="grid">
  <div class="stat"><span class="ic"><?= icon('layers') ?></span><div><div class="n"><?= e(fcfa($scol['du'])) ?></div><div class="l">Frais de scolarité</div></div></div>
  <div class="stat"><span class="ic"><?= icon('check') ?></span><div><div class="n"><?= e(fcfa($scol['paye'])) ?></div><div class="l">Déjà payé</div></div></div>
  <div class="stat"><span class="ic"><?= icon('wallet') ?></span><div><div class="n"><?= e(fcfa($scol['reste'])) ?></div><div class="l">Reste à payer</div></div></div>
</div>

<div class="card">
  <h2>Avancement du paiement <span class="badge <?= $badge ?>"><?= e($scol['statut']) ?></span></h2>
  <div class="progress" role="progressbar" aria-valuenow="<?= (int)$scol['pourcent'] ?>" aria-valuemin="0" aria-valuemax="100" style="--p:<?= (int)$scol['pourcent'] ?>"><i></i></div>
  <p class="aide mt"><?= (int)$scol['pourcent'] ?> % des frais sont réglés.</p>
  <?php if ($scol['tranches']): ?><div class="table-wrap mt"><table class="stack"><thead><tr><th>Tranche</th><th>Montant</th><th>Échéance</th><th>Réglé</th><th>État</th></tr></thead><tbody>
    <?php foreach ($scol['tranches'] as $t): ?><tr><td data-label="Tranche"><?= e($t['libelle']) ?></td><td data-label="Montant"><?= e(fcfa($t['montant'])) ?></td>
      <td data-label="Échéance"><?= $t['date_limite'] ? e(date_fr($t['date_limite'])) : '—' ?></td><td data-label="Réglé"><?= e(fcfa($t['paye'])) ?></td>
      <td data-label="État"><span class="badge <?= $t['soldee'] ? 'badge-ok' : ($t['en_retard'] ? 'badge-ko' : 'badge-warn') ?>"><?= $t['soldee'] ? 'Soldée' : ($t['en_retard'] ? 'En retard' : 'À payer') ?></span></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</div>

<div class="card">
  <h2><?= icon('wallet') ?> Où payer</h2>
  <?php if (!$moyens): ?><p class="vide">Les moyens de paiement seront bientôt affichés ici. Rapproche-toi du secrétariat.</p><?php endif; ?>
  <div class="moyens">
  <?php foreach ($moyens as $m): ?>
    <div class="moyen"><span class="badge"><?= e(TYPES_MOYEN[$m['type']]) ?></span><b><?= e($m['libelle']) ?></b>
      <?php if ($m['titulaire']): ?><small>Au nom de : <?= e($m['titulaire']) ?></small><?php endif; ?>
      <code class="numero"><?= e($m['numero']) ?></code>
      <?php if ($m['details']): ?><small><?= e($m['details']) ?></small><?php endif; ?></div>
  <?php endforeach; ?>
  </div>
  <p class="aide">Indique ton <b>matricule</b> comme motif. Après le paiement, garde le SMS ou le bordereau et déclare ton paiement ci-dessous.</p>
</div>

<div class="card">
  <h2><?= icon('upload') ?> J'ai payé : déclarer mon paiement</h2>
  <p class="aide">Ton paiement n'est comptabilisé qu'<b>après vérification</b> par le secrétariat, qui le compare au relevé. Une référence ne peut être utilisée qu'une seule fois. Pour un paiement en espèces, va directement au secrétariat.</p>
  <form method="post" enctype="multipart/form-data"><?= csrf_field() ?>
    <div class="form-grid">
      <div><label for="montant">Montant (FCFA)</label><input type="number" id="montant" name="montant" min="1000" step="500" required inputmode="numeric"></div>
      <div><label for="mode">Moyen utilisé</label><select id="mode" name="mode"><?php foreach (MODES_PAIEMENT as $m): if ($m === 'Espèces') continue; ?><option><?= e($m) ?></option><?php endforeach; ?></select></div>
      <div><label for="reference_transaction">Référence de la transaction</label><input id="reference_transaction" name="reference_transaction" required maxlength="60" autocomplete="off"></div>
      <div><label for="date_paiement">Date du paiement</label><input type="date" id="date_paiement" name="date_paiement" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required></div>
      <div class="full"><label for="preuve">Capture d'écran du SMS ou photo du bordereau <?= param_bool('preuve_obligatoire') ? '(obligatoire)' : '(conseillé)' ?></label>
        <input type="file" id="preuve" name="preuve" accept="application/pdf,image/*" <?= param_bool('preuve_obligatoire') ? 'required' : '' ?>>
        <p class="aide">PDF ou image (tous formats), 4 Mo maximum. Le fichier est stocké de façon privée : seuls le secrétariat et toi pouvez le voir.</p></div>
    </div>
    <button class="btn" type="submit"><?= icon('check') ?> Envoyer la déclaration</button>
  </form>
  <?php if ($decl): ?><div class="table-wrap mt"><table class="stack"><thead><tr><th>Date</th><th>Montant</th><th>Référence</th><th>Preuve</th><th>Statut</th></tr></thead><tbody>
    <?php foreach ($decl as $d): ?><tr><td data-label="Date"><?= e(date_fr($d['date_paiement'])) ?></td><td data-label="Montant"><?= e(fcfa($d['montant'])) ?></td><td data-label="Référence"><?= e($d['reference_transaction']) ?></td>
      <td data-label="Preuve"><?= $d['preuve'] ? '<a href="' . e(url('fichier_preuve.php?id=' . (int)$d['id'])) . '">Voir</a>' : '—' ?></td>
      <td data-label="Statut"><span class="badge <?= ['attente' => 'badge-warn', 'valide' => 'badge-ok', 'refuse' => 'badge-ko'][$d['statut']] ?>"><?= ['attente' => 'En attente', 'valide' => 'Confirmé', 'refuse' => 'Refusé'][$d['statut']] ?></span><?= $d['motif_refus'] ? '<br><small>' . e($d['motif_refus']) . '</small>' : '' ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</div>

<div class="card">
  <h2><?= icon('clock') ?> Historique des paiements</h2>
  <?php if (!$paiements): ?><p class="vide">Aucun paiement enregistré pour le moment.</p><?php else: ?>
  <div class="table-wrap"><table class="stack">
    <thead><tr><th>Reçu</th><th>Date</th><th>Motif</th><th>Mode</th><th>Montant</th><th></th></tr></thead><tbody>
    <?php foreach ($paiements as $p): $an = !empty($p['annule_le']); ?>
      <tr<?= $an ? ' class="annule"' : '' ?>><td data-label="Reçu"><?= e($p['reference']) ?></td><td data-label="Date"><?= e(date_fr($p['date_paiement'])) ?></td>
        <td data-label="Motif"><?= e($p['motif']) ?></td><td data-label="Mode"><?= e($p['mode']) ?></td>
        <td data-label="Montant"><b><?= e(fcfa($p['montant'])) ?></b></td>
        <td class="actions"><?= $an ? '<span class="badge badge-ko">Annulé</span>' : (!dl_autorise('dl_recu_pdf') ? '' : '<a class="btn btn-sm btn-light" href="' . e(url('pdf/recu.php?id=' . (int)$p['id'])) . '">' . icon('download') . ' Reçu</a>') ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
