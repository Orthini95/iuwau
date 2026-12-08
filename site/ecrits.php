<?php
/** site/ecrits.php — Articles, témoignages, poèmes… (validés par l'administration). ?id=N : lecture d'un écrit. */
require_once __DIR__ . '/../includes/auth.php';
$pdo = db();
$publique = param_bool('ecrits_publics');
$id = (int)get_str('id');
$espace = 'site';

if ($id && $publique) {
    $st = $pdo->prepare("SELECT * FROM ecrits WHERE id = ? AND statut = 'publie'");
    $st->execute([$id]);
    $x = $st->fetch();
    if (!$x) { http_response_code(404); }
    $titre_page = $x['titre'] ?? 'Écrit introuvable';
    if ($x) $description_page = trim((string)($x['resume'] ?? '')) ?: mb_substr(trim(strip_tags((string)($x['contenu'] ?? ''))), 0, 155);
    else $espace_noindex = true;
    require __DIR__ . '/../includes/header.php';
    ?>
<section class="sec"><div class="wrap">
  <p><a class="back-link" href="<?= e(url('site/ecrits.php')) ?>"><?= icon('chevron-l') ?> Tous les écrits</a></p>
  <?php if (!$x): ?><p class="vide">Cet écrit n'existe pas ou n'est plus publié.</p><?php else: ?>
  <article class="article">
    <?php if ($x['image'] && upload_url($x['image'])): ?><img class="cover" src="<?= e(upload_url($x['image'])) ?>" alt=""><?php endif; ?>
    <span class="badge"><?= e($x['categorie']) ?></span>
    <h1 style="margin:8px 0 2px"><?= e($x['titre']) ?></h1>
    <p class="muted">Par <b><?= e($x['auteur_nom']) ?></b> · <?= e(date_fr(substr($x['cree_le'], 0, 10))) ?></p>
    <div class="<?= $x['categorie'] === 'Poème' ? 'poeme' : 'texte' ?>"><?= e($x['contenu']) ?></div>
  </article><?php endif; ?>
</div></section>
<?php
    require __DIR__ . '/../includes/footer.php';
    exit;
}

$c = get_str('c');
$liste = [];
if ($publique) {
    $st = $pdo->prepare("SELECT id, titre, categorie, resume, image, auteur_nom, cree_le FROM ecrits WHERE statut = 'publie'" . (in_array($c, CATEGORIES_ECRITS, true) ? ' AND categorie = ?' : '') . ' ORDER BY cree_le DESC LIMIT 60');
    $st->execute(in_array($c, CATEGORIES_ECRITS, true) ? [$c] : []);
    $liste = $st->fetchAll();
}
$titre_page = 'Écrits';
$description_page = "Articles, témoignages, poèmes et discours écrits par les étudiants et les professeurs de l'Institut Universitaire West Africa Union.";
require __DIR__ . '/../includes/header.php';
?>
<section class="hero hero-small">
  <span class="blob b1"></span><span class="blob b2"></span>
  <div class="wrap"><span class="kicker" style="color:#ffd27a">Écrits</span><h1>La plume de notre communauté</h1><p class="lead">Articles, témoignages, poèmes et discours écrits par nos étudiants et nos professeurs.</p></div>
</section>
<section class="sec"><div class="wrap">
  <?php if (!$publique): ?><p class="vide">Cette rubrique n'est pas disponible pour le moment.</p><?php else: ?>
  <div class="gal-filters"><a href="<?= e(url('site/ecrits.php')) ?>" class="<?= $c === '' ? 'on' : '' ?>">Tout</a>
    <?php foreach (CATEGORIES_ECRITS as $cat): ?><a href="<?= e(url('site/ecrits.php?c=' . urlencode($cat))) ?>" class="<?= $c === $cat ? 'on' : '' ?>"><?= e($cat) ?></a><?php endforeach; ?></div>
  <?php if (!$liste): ?><p class="vide">Aucun écrit pour le moment.</p><?php endif; ?>
  <div class="grid" style="grid-template-columns:repeat(auto-fill,minmax(270px,1fr))">
    <?php foreach ($liste as $x): ?>
      <a class="ecrit-card" href="<?= e(url('site/ecrits.php?id=' . (int)$x['id'])) ?>">
        <?php if ($x['image'] && upload_url($x['image'])): ?><img src="<?= e(upload_url($x['image'])) ?>" alt="" loading="lazy"><?php endif; ?>
        <div class="corps"><span class="badge"><?= e($x['categorie']) ?></span><h3><?= e($x['titre']) ?></h3><p><?= e($x['resume'] ?: '') ?></p>
          <small>Par <?= e($x['auteur_nom']) ?> · <?= e(date_fr(substr($x['cree_le'], 0, 10))) ?></small></div>
      </a>
    <?php endforeach; ?>
  </div>
  <?php if (param_bool('contributions_ouvertes')): ?><p style="text-align:center;margin-top:24px"><a class="btn btn-light" href="<?= e(url('contribuer.php')) ?>"><?= icon('pen') ?> Proposer un écrit</a></p><?php endif; ?>
  <?php endif; ?>
</div></section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
