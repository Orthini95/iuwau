<?php
/** fil.php — Fil d'actualité : tout le monde (étudiants et enseignants) peut publier, réagir et commenter. */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/uploads.php';
require_once __DIR__ . '/includes/fil.php';
require_once __DIR__ . '/includes/vues.php';
$u = require_role(...fil_roles());
if ($_SERVER['REQUEST_METHOD'] === 'POST') fil_traiter_post($u);
$moi = (int)$u['id'];
$pdo = db();
$avant = (int)get_str('avant');
$par = 12;
// Onglets (étudiants) : tout le fil · ma classe · mes amis. Les publications anonymes sont exclues des vues filtrées
// (sinon on devinerait qui se cache derrière).
$vue = ($u['role'] === 'etudiant' && in_array(get_str('vue'), ['classe', 'amis'], true)) ? get_str('vue') : 'tous';
$filtre_vue = '';
if ($vue === 'classe') {
    $filtre_vue = 'AND p.anonyme = 0 AND p.auteur_id IN (SELECT e2.user_id FROM etudiants e2 JOIN etudiants me ON me.user_id = :moi AND me.filiere_id = e2.filiere_id AND me.niveau = e2.niveau) ';
} elseif ($vue === 'amis') {
    $filtre_vue = "AND p.anonyme = 0 AND (p.auteur_id = :moi OR p.auteur_id IN (SELECT destinataire_id FROM amities WHERE demandeur_id = :moi AND statut = 'accepte' UNION SELECT demandeur_id FROM amities WHERE destinataire_id = :moi AND statut = 'accepte')) ";
}
$posts = fil_sur(function () use ($pdo, $moi, $avant, $par, $filtre_vue) {
    $st = $pdo->prepare(fil_select_posts() . 'WHERE p.supprime = 0 ' . $filtre_vue . ($avant ? 'AND p.id < :avant ' : '') . 'ORDER BY p.id DESC LIMIT ' . ($par + 1));
    $st->bindValue(':moi', $moi, PDO::PARAM_INT);
    if ($avant) $st->bindValue(':avant', $avant, PDO::PARAM_INT);
    $st->execute();
    return $st->fetchAll();
});
$suite = count($posts) > $par; $posts = array_slice($posts, 0, $par);
$comp = fil_compteurs(array_column($posts, 'id'));
$suggestions = []; $annonces = [];
if (!$avant) {
    if ($u['role'] === 'etudiant') {
        $suggestions = msg_suggestions($moi, 6);
    } elseif ($u['role'] === 'enseignant') {
        $suggestions = msg_suggestions_prof(6);   // l'enseignant ne voit que les responsables et délégués (les autres étudiants : par recherche)
    }
    $cb = cibles_role($u['role']);
    [$fsql, $fpar] = comm_filtre_classe($moi, $u['role']);
    $an = $pdo->prepare('SELECT c.id, c.titre, c.urgent, c.cree_le FROM communiques c WHERE c.cible IN (' . implode(',', array_fill(0, count($cb), '?')) . ')' . $fsql . ' ORDER BY c.cree_le DESC, c.id DESC LIMIT 3');
    $an->execute([...$cb, ...$fpar]); $annonces = $an->fetchAll();
}
$amis_ligne = [];
if (!$avant && $u['role'] === 'etudiant') {
    try {
        $am = msg_amis($moi); $pr = presence_de(array_keys($am));
        foreach ($am as $a) { $s = $pr[(int)$a['id']] ?? null; if (msg_en_ligne($s)) $amis_ligne[] = $a; }
    } catch (Throwable $e) {}
}
$bloc_suggestions = function (bool $bande) use ($suggestions, $u): string { return msg_bloc_suggestions($suggestions, 'etudiant/messages.php', $u['role'] === 'enseignant'); };
$bloc_annonces = function () use ($annonces): string {
    if (!$annonces) return '';
    $h = '<section class="card fil-annonces"><h2>' . icon('bell') . ' Annonces de l\'université</h2>';
    foreach ($annonces as $a) $h .= '<a href="' . e(url('communiques.php')) . '" class="fil-annonce"><b>' . ($a['urgent'] ? '<span class="badge badge-ko">Urgent</span> ' : '') . e($a['titre']) . '</b><small>' . e(fil_ago($a['cree_le'])) . '</small></a>';
    return $h . '</section>';
};
$titre_page = 'Fil d\'actualité';
require __DIR__ . '/includes/header.php';
?>
<div class="fil-layout">
<div class="fil-col">
<?php if ($u['role'] === 'etudiant'): ?>
<nav class="fil-onglets" aria-label="Filtrer le fil">
  <a href="<?= e(url('fil.php')) ?>" class="<?= $vue === 'tous' ? 'on' : '' ?>"><?= icon('globe') ?> Tout</a>
  <a href="<?= e(url('fil.php?vue=classe')) ?>" class="<?= $vue === 'classe' ? 'on' : '' ?>"><?= icon('users') ?> Ma classe</a>
  <a href="<?= e(url('fil.php?vue=amis')) ?>" class="<?= $vue === 'amis' ? 'on' : '' ?>"><?= icon('user') ?> Mes amis</a>
</nav>
<?php endif; ?>
<?php if (!$avant): ?>
<div class="card fil-compose">
  <form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="action" value="publier">
    <div class="fil-tete"><?= avatar($u) ?><textarea name="texte" rows="2" maxlength="3000" placeholder="Quoi de neuf, <?= e($u['prenom']) ?> ?" aria-label="Publication"></textarea></div>
    <div class="fil-outils">
      <label class="fil-outil" title="Ajouter une photo"><?= icon('camera') ?> <span>Photo</span><input type="file" name="image" accept="image/*"></label>
      <details class="fil-outil-d"><summary class="fil-outil">Aa <span>Fond</span></summary>
        <div class="fond-choix" aria-label="Fond de la publication"><label title="Sans fond (automatique)"><input type="radio" name="fond" value="0" checked><span class="fond-0">A</span></label><?php for ($i = 1; $i <= 10; $i++): ?><label><input type="radio" name="fond" value="<?= $i ?>"><span class="bgf-<?= $i - 1 ?>"></span></label><?php endfor; ?></div></details>
      <details class="fil-outil-d fil-public"><summary class="fil-outil"><?= icon('lock') ?> <span>Qui peut voir ?</span></summary>
        <label class="msg-case"><input type="checkbox" name="anonyme" value="1"> <?= icon('eye-slash') ?> Publier en anonyme</label><br>
        <label class="msg-case"><input type="checkbox" name="cache_profs" value="1"> Cacher aux professeurs</label><br>
        <label class="msg-case"><input type="checkbox" name="cache_admin" value="1"> Cacher à l'administration</label>
        <p class="aide">Les camarades la voient toujours. En anonyme, ton nom est caché aux étudiants mais l'administration peut le retrouver en cas d'abus ; si quelqu'un signale une publication cachée, l'administration pourra la consulter. Pas d'insultes ni de contenu illégal.</p>
      </details>
      <button class="btn btn-sm fil-publier" type="submit">Publier</button>
    </div>
    <p class="aide fil-note" hidden></p>
  </form>
</div>
<div class="fil-sugg-mobile"><?= $bloc_suggestions(true) ?></div>
<?php endif; ?>

<?php if (!$posts): ?><div class="card"><p class="vide"><?= $vue === 'classe' ? 'Personne de ta classe n\'a encore publié.' : ($vue === 'amis' ? 'Tes amis n\'ont encore rien publié.' : 'Aucune publication pour le moment. Sois le premier à publier !') ?></p></div><?php endif; ?>
<?php foreach ($posts as $p) echo fil_carte($p, $moi, $comp); ?>
<?php if ($suite): ?><p class="fil-suite"><a class="btn btn-light" href="<?= e(url('fil.php?' . http_build_query(array_filter(['vue' => $vue !== 'tous' ? $vue : null, 'avant' => (int)end($posts)['id']])))) ?>">Voir plus de publications</a></p><?php endif; ?>
</div>
<aside class="fil-aside">
  <a class="card fil-moi" href="<?= e(url('membre.php?id=' . $moi)) ?>"><?= avatar($u, 'avatar-grand') ?><span><b><?= e($u['prenom'] . ' ' . $u['nom']) ?></b><small>Voir ma page</small></span></a>
  <?= $bloc_annonces() ?>
  <?php if ($amis_ligne): ?><section class="card fil-enligne"><h2><?= icon('users') ?> Amis en ligne <small class="muted">(<?= count($amis_ligne) ?>)</small></h2>
    <?php foreach (array_slice($amis_ligne, 0, 6) as $a): ?><form method="post" action="<?= e(url('etudiant/messages.php')) ?>" class="fil-ligne-ami"><?= csrf_field() ?><input type="hidden" name="cible" value="<?= (int)$a['id'] ?>"><input type="hidden" name="action" value="ouvrir"><button type="submit"><?= msg_avatar($a, true, 'avatar-sm') ?><span><?= e($a['prenom'] . ' ' . $a['nom']) ?></span><?= icon('chat') ?></button></form><?php endforeach; ?></section><?php endif; ?>
  <?= $bloc_suggestions(false) ?>
  <?php if ($u['role'] === 'etudiant'): ?><a class="card fil-raccourci" href="<?= e(url('etudiant/messages.php')) ?>"><?= icon('chat') ?> Mes messages</a><?php endif; ?>
</aside>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
