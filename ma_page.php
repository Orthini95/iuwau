<?php
/** ma_page.php — Modifier ma page publique (à propos, ville, centres d'intérêt) et choisir qui voit quoi. */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/fil.php';
$u = require_role(...fil_roles());
$moi = (int)$u['id'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $v = fn(string $k) => array_key_exists(post($k), FIL_VISIBILITES) ? post($k) : 'tous';
    fil_sur(function () use ($moi, $v) {
        db()->prepare('REPLACE INTO profils (user_id, a_propos, ville, interets, vis_filiere, vis_apropos, vis_ville, vis_interets) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$moi, mb_substr(trim(post('a_propos')), 0, 500), mb_substr(trim(post('ville')), 0, 80), mb_substr(trim(post('interets')), 0, 200), $v('vis_filiere'), $v('vis_apropos'), $v('vis_ville'), $v('vis_interets')]);
    });
    flash('ok', 'Ta page a été mise à jour.');
    redirect('membre.php?id=' . $moi);
}
$m = fil_sur(fn() => fil_profil($moi, $moi));
$p = $m['prefs'];
$sel = fn(string $nom, string $val) => '<select name="' . $nom . '" aria-label="Visibilité">' . implode('', array_map(fn($k, $l) => '<option value="' . $k . '"' . ($val === $k ? ' selected' : '') . '>' . e($l) . '</option>', array_keys(FIL_VISIBILITES), FIL_VISIBILITES)) . '</select>';
$titre_page = 'Ma page';
require __DIR__ . '/includes/header.php';
?>
<div class="fil-col"><div class="card"><h2><?= icon('user') ?> Ma page publique</h2>
  <p class="aide">Choisis ce que les autres peuvent voir : <b>tout le monde</b>, <b>mes amis</b> (ceux qui ont accepté ta demande) ou <b>moi seul(e)</b>. Ton nom et ta photo restent toujours visibles.</p>
  <form method="post"><?= csrf_field() ?>
    <?php if ($u['role'] === 'etudiant'): ?><div class="ma-ligne"><div><label>Filière et niveau</label><p class="aide">Pris dans ton dossier d'inscription.</p></div><?= $sel('vis_filiere', $p['vis_filiere']) ?></div><?php endif; ?>
    <div class="ma-ligne"><div><label for="a_propos">À propos de moi</label><textarea id="a_propos" name="a_propos" rows="3" maxlength="500" placeholder="Parle un peu de toi…"><?= e((string)$p['a_propos']) ?></textarea></div><?= $sel('vis_apropos', $p['vis_apropos']) ?></div>
    <div class="ma-ligne"><div><label for="ville">Ville / quartier</label><input id="ville" name="ville" maxlength="80" value="<?= e((string)$p['ville']) ?>" placeholder="Calavi, Cotonou…"></div><?= $sel('vis_ville', $p['vis_ville']) ?></div>
    <div class="ma-ligne"><div><label for="interets">Centres d'intérêt</label><input id="interets" name="interets" maxlength="200" value="<?= e((string)$p['interets']) ?>" placeholder="Football, programmation, musique…"></div><?= $sel('vis_interets', $p['vis_interets']) ?></div>
    <button class="btn mt" type="submit"><?= icon('check') ?> Enregistrer</button>
    <a class="btn btn-light mt" href="<?= e(url('membre.php?id=' . $moi)) ?>">Voir ma page</a>
  </form></div></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
