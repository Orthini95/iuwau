<?php
require_once __DIR__ . '/../includes/auth.php';
$pdo = db();
$compte = fn(string $sql) => (int)$pdo->query($sql)->fetchColumn();
$nb_fil = $compte('SELECT COUNT(*) FROM filieres');
$nb_etu = $compte("SELECT COUNT(*) FROM etudiants e JOIN users u ON u.id = e.user_id WHERE u.statut = 'actif'");
$nb_ens = $compte("SELECT COUNT(*) FROM enseignants t JOIN users u ON u.id = t.user_id WHERE u.statut = 'actif'");
$nb_cours = $compte('SELECT COUNT(*) FROM cours');
$filieres = $pdo->query('SELECT * FROM filieres ORDER BY code LIMIT 6')->fetchAll();
$exploits = $pdo->query('SELECT * FROM exploits ORDER BY annee DESC, id DESC LIMIT 3')->fetchAll();
$u = user();
$photos = param_bool('galerie_publique') ? $pdo->query("SELECT id, titre, miniature FROM galerie WHERE statut = 'publie' ORDER BY id DESC LIMIT 4")->fetchAll() : [];
$ecrits = param_bool('ecrits_publics') ? $pdo->query("SELECT id, titre, categorie, resume, auteur_nom FROM ecrits WHERE statut = 'publie' ORDER BY cree_le DESC LIMIT 3")->fetchAll() : [];

$espace = 'site';
$titre_page = 'Accueil';
require __DIR__ . '/../includes/header.php';
?>
<section class="hero">
  <span class="blob b1"></span><span class="blob b2"></span><span class="blob b3"></span>
  <div class="wrap">
    <span class="kicker" style="color:#ffd27a">Année académique <?= e(param('annee_academique')) ?></span>
    <h1><?= e(param('nom_universite')) ?></h1>
    <p class="lead"><?= e(param('slogan')) ?></p>
    <div class="btn-row">
      <?php if ($u): ?>
        <a class="btn btn-lg btn-light" href="<?= e(url('dashboard.php')) ?>"><?= icon('user') ?> Mon espace</a>
      <?php else: ?>
        <a class="btn btn-lg btn-light" href="<?= e(url('inscription.php')) ?>"><?= icon('user-plus') ?> S'inscrire</a>
        <a class="btn btn-lg btn-ghost" style="color:#fff;box-shadow:inset 0 0 0 2px #fff" href="<?= e(url('index.php')) ?>">Se connecter</a>
      <?php endif; ?>
      <?php if (param_bool('prospectus_actif')): ?><a class="btn btn-lg btn-ghost" style="color:#fff;box-shadow:inset 0 0 0 2px #fff" href="<?= e(url('site/prospectus.php')) ?>"><?= icon('download') ?> Prospectus (PDF)</a><?php endif; ?>
    </div>
  </div>
</section>

<?php if (param_bool('afficher_stats')): ?><div class="wrap stats-band">
  <div class="grid stagger">
    <div class="stat"><span class="ic"><?= icon('layers') ?></span><div><div class="n"><?= $nb_fil ?></div><div class="l">Filières</div></div></div>
    <div class="stat"><span class="ic"><?= icon('cap') ?></span><div><div class="n"><?= $nb_etu ?></div><div class="l">Étudiants inscrits</div></div></div>
    <div class="stat"><span class="ic"><?= icon('briefcase') ?></span><div><div class="n"><?= $nb_ens ?></div><div class="l">Enseignants</div></div></div>
    <div class="stat"><span class="ic"><?= icon('book') ?></span><div><div class="n"><?= $nb_cours ?></div><div class="l">Cours dispensés</div></div></div>
  </div>
</div><?php endif; ?>

<section class="sec">
  <div class="wrap split">
    <div>
      <span class="kicker">Bienvenue</span>
      <h2>Une université tournée vers l'avenir</h2>
      <p class="muted"><?= e(param('a_propos')) ?></p>
      <a class="btn" href="<?= e(url('site/a_propos.php')) ?>">En savoir plus <?= icon('arrow') ?></a>
    </div>
    <div class="cards-3" style="grid-template-columns:1fr">
      <div class="feat"><span class="ic"><?= icon('star') ?></span><h3>Notre mission</h3><p><?= e(param('mission')) ?></p></div>
    </div>
  </div>
</section>

<section class="sec sec-alt">
  <div class="wrap">
    <div class="sec-title"><span class="kicker">Nos formations</span><h2>Choisis ta filière</h2><p>Des parcours conçus pour t'amener vers l'emploi et la réussite.</p></div>
    <div class="cards-3">
      <?php foreach ($filieres as $f): ?>
        <article class="feat"><span class="ic"><?= icon('layers') ?></span>
          <h3><?= e($f['code']) ?> — <?= e($f['nom']) ?></h3>
          <p><?= e($f['description']) ?></p>
          <span class="prix"><?= e(fcfa($f['frais_scolarite'])) ?> / an</span></article>
      <?php endforeach; ?>
    </div>
    <p class="center mt"><a class="btn btn-ghost" href="<?= e(url('site/formations.php')) ?>">Toutes les formations</a></p>
  </div>
</section>

<?php if ($exploits): ?>
<section class="sec">
  <div class="wrap">
    <div class="sec-title"><span class="kicker">Exploits</span><h2>Nos réussites</h2></div>
    <div class="cards-3">
      <?php foreach ($exploits as $x): ?>
        <article class="feat"><span class="ic"><?= icon('award') ?></span><span class="badge"><?= e($x['categorie'] . ' · ' . $x['annee']) ?></span>
          <h3 style="margin-top:8px"><?= e($x['titre']) ?></h3><p><?= e($x['description']) ?></p></article>
      <?php endforeach; ?>
    </div>
    <p class="center mt"><a class="btn btn-ghost" href="<?= e(url('site/exploits.php')) ?>">Voir tous les exploits</a></p>
  </div>
</section>
<?php endif; ?>

<section class="sec">
  <div class="wrap">
    <div class="cta-band">
      <h2>Rejoins la communauté WhatsApp</h2>
      <p>Annonces, entraide entre étudiants et informations pratiques : tout se passe ici.</p>
      <a class="btn btn-lg" href="<?= e(param('whatsapp_url', '#')) ?>" target="_blank" rel="noopener"><?= icon('chat') ?> Rejoindre la communauté</a>
    </div>
  </div>
</section>
<?php if ($photos): ?>
<section class="sec sec-alt"><div class="wrap">
  <div class="sec-title"><span class="kicker">Galerie</span><h2>Souvenirs récents</h2></div>
  <div class="gallery"><?php foreach ($photos as $p): ?><a class="gal-item" href="<?= e(url('site/galerie.php#photo' . (int)$p['id'])) ?>"><img src="<?= e(upload_url($p['miniature'])) ?>" alt="<?= e($p['titre']) ?>" loading="lazy"><span><?= e($p['titre']) ?></span></a><?php endforeach; ?></div>
  <p style="text-align:center;margin-top:18px"><a class="btn btn-light" href="<?= e(url('site/galerie.php')) ?>">Voir toute la galerie</a></p>
</div></section>
<?php endif; ?>
<?php if ($ecrits): ?>
<section class="sec"><div class="wrap">
  <div class="sec-title"><span class="kicker">Écrits</span><h2>La plume de notre communauté</h2></div>
  <div class="cards-3"><?php foreach ($ecrits as $x): ?><a class="feat" href="<?= e(url('site/ecrits.php?id=' . (int)$x['id'])) ?>"><span class="badge"><?= e($x['categorie']) ?></span><h3><?= e($x['titre']) ?></h3><p><?= e($x['resume'] ?: '') ?></p><small>Par <?= e($x['auteur_nom']) ?></small></a><?php endforeach; ?></div>
</div></section>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
