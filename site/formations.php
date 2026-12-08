<?php
require_once __DIR__ . '/../includes/auth.php';
$pdo = db();
$filieres = $pdo->query(
    'SELECT f.*, (SELECT COUNT(*) FROM cours c WHERE c.filiere_id = f.id) AS nb_cours, (SELECT GROUP_CONCAT(CONCAT(u.prenom, " ", u.nom) SEPARATOR ", ") FROM (SELECT r.filiere_id, t.user_id FROM responsables_filiere r JOIN enseignants t ON t.id = r.enseignant_id UNION SELECT r.filiere_id, e.user_id FROM responsables_etudiants r JOIN etudiants e ON e.id = r.etudiant_id) x JOIN users u ON u.id = x.user_id WHERE x.filiere_id = f.id) AS responsable FROM filieres f ORDER BY f.code'
)->fetchAll();
$u = user();

$espace = 'site';
$titre_page = 'Formations';
$description_page = "Toutes les formations de l'Institut Universitaire West Africa Union (Calavi, Bénin) : filières, niveaux et cours proposés. Inscris-toi en ligne.";
require __DIR__ . '/../includes/header.php';
?>
<section class="hero hero-small">
  <span class="blob b1"></span><span class="blob b2"></span>
  <div class="wrap"><span class="kicker" style="color:#ffd27a">Formations</span><h1>Nos filières</h1><p class="lead">Niveaux proposés : <?= e(implode(', ', NIVEAUX)) ?></p></div>
</section>
<section class="sec">
  <div class="wrap">
    <?php if (!$filieres): ?><p class="vide">Les formations seront bientôt publiées.</p><?php endif; ?>
    <div class="cards-3">
      <?php foreach ($filieres as $f): ?>
        <article class="feat"><span class="ic"><?= icon('layers') ?></span>
          <h3><?= e($f['nom']) ?></h3><span class="badge"><?= e($f['code']) ?></span>
          <p style="margin-top:10px"><?= e($f['description']) ?></p>
          <p><?= (int)$f['nb_cours'] ?> cours au programme<?= $f['responsable'] ? ' · Responsable(s) : ' . e($f['responsable']) : '' ?></p>
          <span class="prix">Frais annuels : <?= e(fcfa($f['frais_scolarite'])) ?></span>
        </article>
      <?php endforeach; ?>
    </div>
    <?php if (param_bool('prospectus_actif')): ?><p class="center mt"><a class="btn btn-lg btn-light" href="<?= e(url('site/prospectus.php')) ?>"><?= icon('download') ?> Télécharger le prospectus (PDF)</a></p><?php endif; ?>
    <p class="center mt"><a class="btn btn-lg" href="<?= e(url($u ? 'dashboard.php' : 'inscription.php')) ?>"><?= icon('user-plus') ?> <?= $u ? 'Mon espace' : 'Je m\'inscris' ?></a></p>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
