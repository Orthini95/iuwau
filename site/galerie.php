<?php
/** site/galerie.php — Galerie de souvenirs (photos validées par l'administration). Lightbox 100 % CSS (:target). */
require_once __DIR__ . '/../includes/auth.php';
$pdo = db();
$publique = param_bool('galerie_publique');
$cats = $pdo->query("SELECT categorie, COUNT(*) n FROM galerie WHERE statut = 'publie' GROUP BY categorie ORDER BY categorie")->fetchAll(PDO::FETCH_KEY_PAIR);
$c = get_str('c');
$photos = [];
if ($publique) {
    $st = $pdo->prepare("SELECT * FROM galerie WHERE statut = 'publie'" . ($c !== '' && isset($cats[$c]) ? ' AND categorie = ?' : '') . ' ORDER BY COALESCE(date_souvenir, DATE(cree_le)) DESC, id DESC LIMIT 120');
    $st->execute($c !== '' && isset($cats[$c]) ? [$c] : []);
    $photos = $st->fetchAll();
}
$espace = 'site';
$titre_page = 'Galerie';
$description_page = "Galerie photos de la vie à l'Institut Universitaire West Africa Union (IUWAU) : campus, cérémonies et activités étudiantes.";
require __DIR__ . '/../includes/header.php';
?>
<section class="hero hero-small">
  <span class="blob b1"></span><span class="blob b2"></span>
  <div class="wrap"><span class="kicker" style="color:#ffd27a">Galerie</span><h1>Nos souvenirs</h1><p class="lead">Cérémonies, sorties, cours, fêtes : la vie de l'université en images.</p></div>
</section>
<section class="sec"><div class="wrap">
  <?php if (!$publique): ?><p class="vide">La galerie n'est pas disponible pour le moment.</p>
  <?php else: ?>
  <?php if ($cats): ?><div class="gal-filters"><a href="<?= e(url('site/galerie.php')) ?>" class="<?= $c === '' ? 'on' : '' ?>">Tout</a>
    <?php foreach ($cats as $nom => $n): ?><a href="<?= e(url('site/galerie.php?c=' . urlencode($nom))) ?>" class="<?= $c === $nom ? 'on' : '' ?>"><?= e($nom) ?> (<?= (int)$n ?>)</a><?php endforeach; ?></div><?php endif; ?>
  <?php if (!$photos): ?><p class="vide">Aucune photo pour le moment.</p><?php endif; ?>
  <div class="gallery">
    <?php foreach ($photos as $p): ?>
      <a class="gal-item" href="#photo<?= (int)$p['id'] ?>"><img src="<?= e(upload_url($p['miniature'])) ?>" alt="<?= e($p['titre']) ?>" loading="lazy"><span><?= e($p['titre']) ?></span></a>
    <?php endforeach; ?>
  </div>
  <?php foreach ($photos as $i => $p):
      $prev = $photos[($i - 1 + count($photos)) % count($photos)]['id']; $next = $photos[($i + 1) % count($photos)]['id']; ?>
    <figure class="lightbox" id="photo<?= (int)$p['id'] ?>">
      <a class="lb-bg" href="#fermer" aria-label="Fermer"></a>
      <a class="lb-close" href="#fermer" aria-label="Fermer"><?= icon('x') ?></a>
      <?php if (count($photos) > 1): ?><a class="lb-prev" href="#photo<?= (int)$prev ?>" aria-label="Précédente"><?= icon('chevron-l') ?></a><a class="lb-next" href="#photo<?= (int)$next ?>" aria-label="Suivante"><?= icon('chevron-r') ?></a><?php endif; ?>
      <img src="<?= e(upload_url($p['image'])) ?>" alt="<?= e($p['titre']) ?>" loading="lazy">
      <figcaption><b><?= e($p['titre']) ?></b><?= $p['legende'] ? '<br>' . e($p['legende']) : '' ?><small><?= e($p['categorie']) ?><?= $p['date_souvenir'] ? ' · ' . e(date_fr($p['date_souvenir'])) : '' ?></small></figcaption>
    </figure>
  <?php endforeach; ?>
  <?php if (param_bool('contributions_ouvertes')): ?><p style="text-align:center;margin-top:24px"><a class="btn btn-light" href="<?= e(url('contribuer.php')) ?>"><?= icon('camera') ?> Proposer un souvenir</a></p><?php endif; ?>
  <?php endif; ?>
</div></section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
