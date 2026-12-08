<?php
/** verifier.php — Page publique : vérifier l'authenticité d'une attestation ou d'un reçu grâce à son code. */
require_once __DIR__ . '/../includes/auth.php';
$code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', get_str('code')));
$res = null; $recu = null;
if ($code !== '') {
    $st = db()->prepare(
        'SELECT e.matricule, e.niveau, e.annee_academique, e.date_inscription, u.nom, u.prenom, f.nom AS filiere
         FROM etudiants e JOIN users u ON u.id = e.user_id JOIN filieres f ON f.id = e.filiere_id
         WHERE e.code_verification = ?'
    );
    $st->execute([$code]);
    $res = $st->fetch() ?: false;
    if (!$res) {   // sinon : code d'un reçu de paiement (nom abrégé, aucun montant détaillé exposé)
        $st = db()->prepare(
            'SELECT p.reference, p.montant, p.date_paiement, p.annule_le, e.matricule, u.nom, u.prenom
             FROM paiements p JOIN etudiants e ON e.id = p.etudiant_id JOIN users u ON u.id = e.user_id WHERE p.code_verification = ?'
        );
        $st->execute([$code]);
        $recu = $st->fetch() ?: null;
    }
}

$espace = 'site';
$titre_page = 'Vérifier un document';
$description_page = "Vérifier l'authenticité d'un document (attestation, relevé de notes) délivré par l'Institut Universitaire West Africa Union.";
require __DIR__ . '/../includes/header.php';
?>
<section class="hero hero-small">
  <span class="blob b1"></span><span class="blob b2"></span>
  <div class="wrap"><span class="kicker" style="color:#ffd27a">Vérification</span><h1>Vérifier un document</h1><p class="lead">Saisis le code imprimé en bas du document.</p></div>
</section>
<section class="sec">
  <div class="wrap" style="max-width:560px">
    <form class="card" method="get">
      <label for="code">Code de vérification</label>
      <input id="code" name="code" value="<?= e($code) ?>" maxlength="20" placeholder="Ex. AB12CD34EF" autocomplete="off" required>
      <p class="mt"><button class="btn btn-block" type="submit"><?= icon('check') ?> Vérifier</button></p>
    </form>
    <?php if ($res): ?>
      <div class="card"><div class="success-ic"><?= icon('check') ?></div>
        <h2 class="center" style="justify-content:center">Attestation authentique</h2>
        <div class="ident">
          <div><span>Étudiant(e)</span><b><?= e(mb_strtoupper($res['nom']) . ' ' . $res['prenom']) ?></b></div>
          <div><span>Matricule</span><b><?= e($res['matricule']) ?></b></div>
          <div><span>Filière</span><b><?= e($res['filiere']) ?></b></div>
          <div><span>Niveau</span><b><?= e($res['niveau']) ?></b></div>
          <div><span>Année académique</span><b><?= e($res['annee_academique']) ?></b></div>
        </div></div>
    <?php elseif ($recu): ?>
      <div class="card"><div class="success-ic"><?= icon($recu['annule_le'] ? 'x' : 'check') ?></div>
        <h2 class="center" style="justify-content:center"><?= $recu['annule_le'] ? 'Reçu ANNULÉ' : 'Reçu authentique' ?></h2>
        <div class="ident">
          <div><span>Reçu</span><b><?= e($recu['reference']) ?></b></div>
          <div><span>Étudiant(e)</span><b><?= e(mb_strtoupper(mb_substr($recu['nom'], 0, 1)) . '. ' . $recu['prenom']) ?></b></div>
          <div><span>Montant</span><b><?= e(fcfa($recu['montant'])) ?></b></div>
          <div><span>Date</span><b><?= e(date_fr($recu['date_paiement'])) ?></b></div>
        </div></div>
    <?php elseif ($res === false): ?>
      <div class="alert alert-err">Aucun document ne correspond à ce code. Vérifie la saisie ou contacte l'administration.</div>
    <?php endif; ?>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
