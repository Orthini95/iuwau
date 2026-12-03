<?php
/** publication.php — Une publication avec ses commentaires et réponses. */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/uploads.php';
require_once __DIR__ . '/includes/fil.php';
$u = require_role(...fil_roles());
if ($_SERVER['REQUEST_METHOD'] === 'POST') fil_traiter_post($u);
$moi = (int)$u['id'];
$id = (int)get_str('id');
$p = fil_sur(function () use ($id, $moi) {
    $st = db()->prepare(fil_select_posts() . 'WHERE p.id = :id AND p.supprime = 0');
    $st->execute([':moi' => $moi, ':id' => $id]);
    return $st->fetch();
});
if (!$p) { flash('err', 'Publication introuvable ou supprimée.'); redirect('fil.php'); }
$cs = db()->prepare('SELECT c.*, u.prenom, u.nom, u.photo FROM fil_commentaires c JOIN users u ON u.id = c.auteur_id WHERE c.post_id = ? AND c.supprime = 0 ORDER BY c.id ASC LIMIT 300');
$cs->execute([$id]);
$racines = []; $reps = [];
foreach ($cs->fetchAll() as $c) { if ($c['parent_id']) $reps[(int)$c['parent_id']][] = $c; else $racines[] = $c; }

function fil_commentaire_html(array $c, int $moi, int $pid, bool $reponse = false): string
{
    $id = (int)$c['id'];
    $h = '<div class="fil-com' . ($reponse ? ' fil-rep' : '') . '" id="com-' . $id . '"><div class="fil-tete">' . fil_auteur_html($c) . '</div><p class="fil-texte">' . nl2br(e($c['texte'])) . '</p><div class="fil-pied">';
    if (!$reponse) $h .= '<button type="button" class="bulle-signaler" data-repondre="' . $id . '">Répondre</button>';
    $f = '<form method="post" action="' . e(url('publication.php?id=' . $pid)) . '" class="fil-signal">' . csrf_field() . '<input type="hidden" name="post_id" value="' . $pid . '"><input type="hidden" name="retour" value="publication.php"><input type="hidden" name="id" value="' . $id . '">';
    if ((int)$c['auteur_id'] === $moi) $h .= $f . '<input type="hidden" name="action" value="supprimer_com"><button class="bulle-signaler" data-confirm="Supprimer ce commentaire ?">Supprimer</button></form>';
    else $h .= $f . '<input type="hidden" name="action" value="signaler"><input type="hidden" name="cible" value="commentaire"><button class="bulle-signaler" data-confirm="Signaler ce commentaire ?">Signaler</button></form>';
    return $h . '</div></div>';
}

$titre_page = 'Publication';
require __DIR__ . '/includes/header.php';
?>
<div class="fil-col">
<p><a class="btn btn-sm btn-light" href="<?= e(url('fil.php')) ?>"><?= icon('chevron-l') ?> Fil d'actualité</a></p>
<?= fil_carte($p, $moi, fil_compteurs([$id]), false, true) ?>
<div class="card" id="commentaires"><h2><?= icon('chat') ?> Commentaires</h2>
  <?php if (!$racines): ?><p class="vide">Aucun commentaire. Écris le premier !</p><?php endif; ?>
  <?php foreach ($racines as $c): echo fil_commentaire_html($c, $moi, $id); foreach ($reps[(int)$c['id']] ?? [] as $r) echo fil_commentaire_html($r, $moi, $id, true); endforeach; ?>
  <form method="post" class="fil-comm-form" id="form-com"><?= csrf_field() ?><input type="hidden" name="action" value="commenter"><input type="hidden" name="post_id" value="<?= $id ?>"><input type="hidden" name="retour" value="publication.php"><input type="hidden" name="parent_id" value="0" id="parent-id">
    <p class="aide" id="repond-a" hidden>Réponse à un commentaire — <button type="button" class="bulle-signaler" id="annuler-rep">annuler</button></p>
    <div class="chat-saisie fil-saisie"><textarea name="texte" rows="1" maxlength="1000" placeholder="Écrire un commentaire…" aria-label="Commentaire" required></textarea><button class="btn" type="submit" aria-label="Envoyer"><?= icon('arrow') ?></button></div>
    <label class="msg-case"><input type="checkbox" name="anonyme" value="1"> <?= icon('eye-slash') ?> Commenter anonymement</label>
  </form>
</div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
