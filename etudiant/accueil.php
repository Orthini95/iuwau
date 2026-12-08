<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/vues.php';
$u = require_role('etudiant');
$pdo = db();
$eid = etudiant_id_connecte();
rappel_tranche($pdo, $u);

$st = $pdo->prepare('SELECT e.*, f.code AS filiere_code, f.nom AS filiere_nom FROM etudiants e JOIN filieres f ON f.id = e.filiere_id WHERE e.id = ?');
$st->execute([$eid]);
$etu = $st->fetch();

// Moyenne générale = moyenne des semestres, pondérée par les crédits comptés
$somme = 0; $credits = 0;
foreach (SEMESTRES as $s) {
    $classe = moyennes_classe($pdo, (int)$etu['filiere_id'], $etu['niveau'], $s);
    if (isset($classe[$eid])) { $somme += $classe[$eid]['moyenne'] * $classe[$eid]['credits']; $credits += $classe[$eid]['credits']; }
}
$moy_gen = $credits > 0 ? round($somme / $credits, 2) : null;
$scol = situation_scolarite($pdo, $eid);

$aujourdhui = array_values(array_filter(seances_etudiant($pdo, (int)$etu['filiere_id'], $etu['niveau']), fn($s) => $s['jour'] === jour_actuel()));
usort($aujourdhui, fn($a, $b) => $a['heure_debut'] <=> $b['heure_debut']);

$st = $pdo->query("SELECT * FROM communiques WHERE cible IN ('tous','etudiants') ORDER BY cree_le DESC, id DESC LIMIT 2");
$derniers = $st->fetchAll();

$titre_page = 'Mon espace';
require __DIR__ . '/../includes/header.php';
$deleg = delegation_de((int)$u['id']);
if ($deleg): ?>
<div class="card"><b><?= icon('shield-check') ?> Tu es délégué(e) de <?= e($deleg['code'] . ' ' . $deleg['niveau']) ?>.</b> <a class="btn btn-sm" href="<?= e(url('etudiant/delegation.php')) ?>">Ouvrir mon espace délégué</a></div>
<?php endif;
?>
<?php
$restrictions = [];
foreach (array_keys(RUBRIQUES_RESTREINTES) as $rub) { if ($r = restriction_scolarite($pdo, $u, $rub)) $restrictions[] = $r['rubrique']; }
if ($restrictions): ?>
<div class="alert alert-err"><b><?= icon('lock') ?> Accès limité :</b> <?= e(implode(', ', $restrictions)) ?>. Règle d'abord ta scolarité (voir <a href="<?= e(url('etudiant/scolarite.php')) ?>">Ma scolarité</a>).</div>
<?php endif; ?>
<section class="welcome">
  <h2>Bonjour <?= e($u['prenom']) ?> 👋</h2>
  <p><?= e($etu['filiere_code'] . ' · ' . $etu['niveau'] . ' · Matricule ' . $etu['matricule']) ?></p>
</section>

<div class="grid">
  <div class="stat"><span class="ic"><?= icon('book') ?></span><div><div class="n"><?= $moy_gen !== null ? e(nombre_fr($moy_gen)) . '<small style="font-size:.6em"> /20</small>' : '—' ?></div><div class="l">Moyenne générale · <?= e(mention($moy_gen)) ?></div></div></div>
  <div class="stat"><span class="ic"><?= icon('wallet') ?></span><div><div class="n"><?= e(fcfa($scol['reste'])) ?></div><div class="l">Reste à payer (<?= e($scol['statut']) ?>)</div></div></div>
  <div class="stat"><span class="ic"><?= icon('bell') ?></span><div><div class="n"><?= nb_non_lus((int)$u['id'], 'etudiant') ?></div><div class="l">Communiqué(s) non lu(s)</div></div></div>
</div>

<div class="card">
  <h2><?= icon('calendar') ?> Aujourd'hui · <?= e(jour_actuel()) ?></h2>
  <?php if (!$aujourdhui): ?><p class="vide">Pas de cours aujourd'hui. Profites-en pour réviser !</p><?php else: afficher_emploi($aujourdhui, true); endif; ?>
</div>

<div class="tiles">
<?php if (dl_autorise('dl_attestation')): ?>  <a class="tile" href="<?= e(url('pdf/attestation.php')) ?>"><span class="ic"><?= icon('download') ?></span>Mon attestation<small>PDF</small></a><?php endif; ?>
  <?php if (param('bulletins_publies', '1') === '1' && in_array(param('bulletin_semestres', 'tous'), ['tous', 'S1'], true)): ?>
  <a class="tile" href="<?= e(url('pdf/bulletin.php?semestre=S1')) ?>"><span class="ic"><?= icon('file') ?></span>Bulletin S1<small>PDF</small></a>
  <?php endif; ?>
  <a class="tile" href="<?= e(url('etudiant/presences.php')) ?>"><span class="ic"><?= icon('check-sq') ?></span>Mes présences</a>
  <a class="tile" href="<?= e(url('site/accueil.php')) ?>"><span class="ic"><?= icon('globe') ?></span>Site de l'université</a>
  <a class="tile" href="<?= e(param('whatsapp_url', '#')) ?>" target="_blank" rel="noopener"><span class="ic" style="background:linear-gradient(135deg,#25d366,#128c7e)"><?= icon('chat') ?></span>Communauté WhatsApp</a>
  <a class="tile" href="<?= e(url('profil.php')) ?>"><span class="ic"><?= icon('user') ?></span>Mon profil</a>
</div>

<h2 style="display:flex;justify-content:space-between;align-items:center">Derniers communiqués <a class="btn btn-sm btn-ghost" href="<?= e(url('communiques.php')) ?>">Tout voir</a></h2>
<?php afficher_communiques($derniers); ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
