<?php
require_once __DIR__ . '/../includes/auth.php';
$u = require_role('secretaire');
$pdo = db();

$encaisse = (int)$pdo->query('SELECT COALESCE(SUM(montant),0) FROM paiements WHERE annule_le IS NULL')->fetchColumn();
$attendu  = (int)$pdo->query('SELECT COALESCE(SUM(f.frais_scolarite),0) FROM etudiants e JOIN filieres f ON f.id = e.filiere_id JOIN users u ON u.id = e.user_id WHERE u.statut = \'actif\'')->fetchColumn();
$en_attente = nb_declarations_attente();
$aujourdhui = (int)$pdo->query('SELECT COALESCE(SUM(montant),0) FROM paiements WHERE annule_le IS NULL AND date_paiement = CURDATE()')->fetchColumn();
$derniers = $pdo->query(
    'SELECT p.reference AS recu_numero, p.montant, p.mode, p.date_paiement, u.nom, u.prenom
     FROM paiements p JOIN etudiants e ON e.id = p.etudiant_id JOIN users u ON u.id = e.user_id
     WHERE p.annule_le IS NULL ORDER BY p.id DESC LIMIT 8'
)->fetchAll();

$titre_page = 'Espace secrétariat';
require __DIR__ . '/../includes/header.php';
?>
<section class="welcome">
  <h2>Bonjour <?= e($u['prenom']) ?> 👋</h2>
  <p><?= (int)$en_attente ?> paiement(s) déclaré(s) à vérifier · <?= e(fcfa($aujourdhui)) ?> encaissés aujourd'hui</p>
</section>

<div class="tiles">
  <a class="tile" href="<?= e(url('secretaire/etudiants.php')) ?>"><span class="ic"><?= icon('user') ?></span>Étudiants<small>Payé · dû · reste</small></a>
  <a class="tile" href="<?= e(url('secretaire/paiements.php')) ?>"><span class="ic"><?= icon('wallet') ?></span>Paiements<small><?= (int)$en_attente ?> à vérifier</small></a>
  <a class="tile" href="<?= e(url('secretaire/moyens.php')) ?>"><span class="ic"><?= icon('building') ?></span>Où payer</a>
  <a class="tile" href="<?= e(url('secretaire/emplois.php')) ?>"><span class="ic"><?= icon('calendar') ?></span>Emplois du temps</a>
  <a class="tile" href="<?= e(url('communiques.php')) ?>"><span class="ic"><?= icon('bell') ?></span>Annonces<small><?= nb_non_lus((int)$u['id'], 'secretaire') ?> non lu(s)</small></a>
</div>

<div class="grid">
  <div class="stat"><span class="ic"><?= icon('wallet') ?></span><div><div class="n"><?= e(fcfa($encaisse)) ?></div><div class="l">Total encaissé</div></div></div>
  <div class="stat"><span class="ic"><?= icon('layers') ?></span><div><div class="n"><?= e(fcfa(max(0, $attendu - $encaisse))) ?></div><div class="l">Reste à recouvrer</div></div></div>
  <div class="stat"><span class="ic"><?= icon('inbox') ?></span><div><div class="n"><?= (int)$en_attente ?></div><div class="l">Déclarations en attente</div></div></div>
</div>

<a class="card param-raccourci" href="<?= e(url('relances.php')) ?>"><?= icon('wallet') ?> <span><b>Relances de paiement</b><small>WhatsApp en un clic</small></span></a>
<a class="card param-raccourci" href="<?= e(url('secretaire/reinitialisations.php')) ?>"><?= icon('key') ?> <span><b>Mots de passe oubliés</b><small>Générer un code quand l'administrateur est absent</small></span></a>
<div class="card">
  <h2><?= icon('wallet') ?> Derniers paiements</h2>
  <?php if (!$derniers): ?><p class="vide">Aucun paiement enregistré.</p><?php else: ?>
  <div class="table-wrap"><table class="stack"><thead><tr><th>Reçu</th><th>Étudiant</th><th>Montant</th><th>Mode</th><th>Date</th></tr></thead><tbody>
  <?php foreach ($derniers as $p): ?>
    <tr><td data-label="Reçu"><b><?= e($p['recu_numero']) ?></b></td><td data-label="Étudiant"><?= e($p['nom'] . ' ' . $p['prenom']) ?></td>
      <td data-label="Montant"><?= e(fcfa((int)$p['montant'])) ?></td><td data-label="Mode"><?= e($p['mode']) ?></td><td data-label="Date"><?= e(date_fr($p['date_paiement'])) ?></td></tr>
  <?php endforeach; ?></tbody></table></div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
