<?php
/** membre.php — Page publique d'un membre : infos selon sa confidentialité + ses publications (hors anonymes). */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/uploads.php';
require_once __DIR__ . '/includes/fil.php';
$u = require_role(...fil_roles());
if ($_SERVER['REQUEST_METHOD'] === 'POST') fil_traiter_post($u);
$moi = (int)$u['id'];
$uid = (int)get_str('id');
$m = fil_sur(fn() => fil_profil($uid, $moi));
if (!$m) { flash('err', 'Profil introuvable.'); redirect('fil.php'); }
$soi = $uid === $moi;
$rel = (!$soi && $u['role'] === 'etudiant' && $m['role'] === 'etudiant') ? msg_relation($moi, $uid) : null;
$onglet = in_array(get_str('t'), ['publications', 'apropos', 'photos'], true) ? get_str('t') : 'publications';
$pdo = db();
$nb_pub = (int)$pdo->query('SELECT COUNT(*) FROM fil_posts WHERE supprime = 0 AND anonyme = 0 AND auteur_id = ' . $uid)->fetchColumn();
$nb_amis = $m['role'] === 'etudiant' ? (int)$pdo->query("SELECT COUNT(*) FROM amities WHERE statut = 'accepte' AND (demandeur_id = $uid OR destinataire_id = $uid)")->fetchColumn() : null;
$posts = []; $photos = [];
if ($onglet === 'publications') {
    $st = $pdo->prepare(fil_select_posts() . 'WHERE p.supprime = 0 AND p.anonyme = 0 AND p.auteur_id = :a ORDER BY p.id DESC LIMIT 30');
    $st->execute([':moi' => $moi, ':a' => $uid]);
    $posts = $st->fetchAll();
} elseif ($onglet === 'photos') {
    $photos = $pdo->query('SELECT id FROM fil_posts WHERE supprime = 0 AND anonyme = 0 AND image IS NOT NULL AND auteur_id = ' . $uid . ' ORDER BY id DESC LIMIT 60')->fetchAll(PDO::FETCH_COLUMN);
}
$comp = fil_compteurs(array_column($posts, 'id'));
$titre_page = $m['prenom'] . ' ' . $m['nom'];
$lien = fn(string $t) => e(url('membre.php?id=' . $uid . '&t=' . $t));
require __DIR__ . '/includes/header.php';
?>
<style>.page-head{display:none}</style>
<div class="fil-col membre">
<div class="card membre-carte">
  <div class="membre-couverture"></div>
  <div class="membre-corps">
    <?php $ph = upload_url($m['photo'] ?? null); ?><?php if ($ph !== ''): ?><a href="<?= e($ph) ?>" data-zoom="<?= e($ph) ?>" class="avatar-zoom" aria-label="Voir la photo"><?= avatar($m, 'avatar-profil') ?></a><?php else: ?><?= avatar($m, 'avatar-profil') ?><?php endif; ?>
    <div class="membre-nom"><h2><?= e($m['prenom'] . ' ' . $m['nom']) ?></h2>
      <p><?= $m['role'] === 'enseignant' ? 'Enseignant' : 'Étudiant(e)' ?> à l'IUWAU<?= isset($m['champs']['Filière']) ? ' · ' . e($m['champs']['Filière']) : '' ?></p></div>
    <div class="membre-chiffres"><div><b><?= $nb_pub ?></b><span>publication<?= $nb_pub > 1 ? 's' : '' ?></span></div><?php if ($nb_amis !== null): ?><div><b><?= $nb_amis ?></b><span>ami<?= $nb_amis > 1 ? 's' : '' ?></span></div><?php endif; ?></div>
    <div class="membre-actions">
    <?php if ($soi): ?><a class="btn" href="<?= e(url('ma_page.php')) ?>"><?= icon('edit') ?> Modifier ma page</a>
    <?php elseif ($rel !== null): ?>
      <form method="post" action="<?= e(url('etudiant/messages.php')) ?>" class="msg-btns"><?= csrf_field() ?><input type="hidden" name="cible" value="<?= $uid ?>">
        <?php if ($rel === ''): ?><button class="btn" name="action" value="demander"><?= icon('user-plus') ?> Ajouter</button>
        <?php elseif ($rel === 'amis'): ?><button class="btn" name="action" value="ouvrir"><?= icon('chat') ?> Écrire</button>
        <?php elseif ($rel === 'envoyee'): ?><span class="badge badge-warn">Demande envoyée</span>
        <?php elseif ($rel === 'recue'): ?><button class="btn" name="action" value="accepter">Accepter la demande</button><?php endif; ?></form>
    <?php endif; ?>
    </div>
  </div>
  <nav class="msgr-onglets membre-onglets">
    <a class="<?= $onglet === 'publications' ? 'on' : '' ?>" href="<?= $lien('publications') ?>">Publications</a>
    <a class="<?= $onglet === 'apropos' ? 'on' : '' ?>" href="<?= $lien('apropos') ?>">À propos</a>
    <a class="<?= $onglet === 'photos' ? 'on' : '' ?>" href="<?= $lien('photos') ?>">Photos</a>
  </nav>
</div>

<?php if ($onglet === 'apropos'): ?>
  <div class="card"><?php if ($m['champs']): ?><dl class="membre-infos"><?php foreach ($m['champs'] as $k => $v): ?><dt><?= e($k) ?></dt><dd><?= nl2br(e($v)) ?></dd><?php endforeach; ?></dl>
  <?php else: ?><p class="vide"><?= $soi ? 'Tu n\'as encore rien ajouté. Clique sur « Modifier ma page ».' : 'Cette personne n\'a rien rendu visible.' ?></p><?php endif; ?></div>
<?php elseif ($onglet === 'photos'): ?>
  <?php if (!$photos): ?><div class="card"><p class="vide">Aucune photo publiée.</p></div><?php else: ?>
  <div class="membre-grille"><?php foreach ($photos as $pid): ?><a href="<?= e(url('publication.php?id=' . (int)$pid)) ?>"><img loading="lazy" src="<?= e(url('fichier_fil.php?id=' . (int)$pid)) ?>" alt="Photo publiée"></a><?php endforeach; ?></div><?php endif; ?>
<?php else: ?>
  <?php if ($m['champs'] && ($m['champs']['À propos'] ?? '') !== ''): ?><div class="card membre-bio"><?= nl2br(e($m['champs']['À propos'])) ?></div><?php endif; ?>
  <?php if (!$posts): ?><div class="card"><p class="vide"><?= $soi ? 'Tu n\'as rien publié pour le moment. Va dans « Actualités » pour partager quelque chose.' : 'Aucune publication pour le moment.' ?></p></div><?php endif; ?>
  <?php foreach ($posts as $p) echo fil_carte($p, $moi, $comp); ?>
<?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
