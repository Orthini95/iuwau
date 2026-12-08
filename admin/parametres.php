<?php
/** admin/parametres.php — Tous les réglages de l'application, regroupés par thème. */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/uploads.php';
$u = require_role('admin');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $groupe = post('groupe');
        if (!isset(GROUPES_PARAMS[$groupe])) throw new RuntimeException('Section inconnue.');
        $valeurs = []; $anciens = []; $supprimer = [];
        foreach (PARAMS_DEF as $cle => [$g, $lib, $type, $defaut]) {
            if ($g !== $groupe) continue;
            if ($type === 'bool') { $valeurs[$cle] = isset($_POST[$cle]) ? '1' : '0'; continue; }
            if ($type === 'file') {
                if (upload_present($cle)) {
                    $anciens[] = param($cle);
                    [$chemin] = enregistrer_image($cle, 'docs', $cle === 'logo' ? 600 : 800, true);
                    $valeurs[$cle] = $chemin;
                } elseif (isset($_POST['retirer_' . $cle])) {
                    $anciens[] = param($cle);
                    $valeurs[$cle] = '';
                }
                continue;
            }
            $v = trim(post($cle));
            if ($type === 'url' && $v !== '' && $v !== '#' && !preg_match('#^https://[^\s]+$#i', $v)) throw new RuntimeException("« $lib » doit commencer par https://");
            if ($type === 'email' && $v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) throw new RuntimeException("« $lib » : email invalide.");
            if ($type === 'color' && !preg_match('/^#[0-9a-fA-F]{6}$/', $v)) throw new RuntimeException('Couleur invalide.');
            if ($type === 'number') {
                if (!is_numeric($v) || (float)$v < 0) throw new RuntimeException("« $lib » : nombre invalide.");
                $v = (string)(int)$v;
            }
            if (str_starts_with($type, 'select:') && !in_array($v, explode('|', substr($type, 7)), true)) throw new RuntimeException("« $lib » : valeur invalide.");
            $valeurs[$cle] = $v;
        }
        // Contrôles de cohérence
        if (isset($valeurs['poids_cc']) && (int)$valeurs['poids_cc'] > 100) throw new RuntimeException('Le poids du contrôle continu ne peut pas dépasser 100 %.');
        if (isset($valeurs['note_passage']) && (int)$valeurs['note_passage'] > 20) throw new RuntimeException('La note de passage est sur 20.');
        if (isset($valeurs['tentatives_max'])) $valeurs['tentatives_max'] = (string)max(3, min(20, (int)$valeurs['tentatives_max']));
        if (isset($valeurs['blocage_minutes'])) $valeurs['blocage_minutes'] = (string)max(1, min(1440, (int)$valeurs['blocage_minutes']));
        if (isset($valeurs['mdp_longueur_min'])) $valeurs['mdp_longueur_min'] = (string)max(6, min(40, (int)$valeurs['mdp_longueur_min']));
        foreach (['nom_universite', 'sigle', 'annee_academique'] as $obl) {
            if (array_key_exists($obl, $valeurs) && $valeurs[$obl] === '') throw new RuntimeException('Le nom, le sigle et l\'année académique sont obligatoires.');
        }
        $st = $pdo->prepare('INSERT INTO parametres (cle, valeur) VALUES (?, ?) ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)');
        foreach ($valeurs as $cle => $v) $st->execute([$cle, $v]);
        unset($_SESSION['_params']);   // le cache des réglages est renouvelé tout de suite
        foreach ($anciens as $a) supprimer_fichier($a);
        journaliser('parametres_modifies', GROUPES_PARAMS[$groupe][0] . ' : ' . implode(', ', array_keys($valeurs)));
        flash('ok', 'Paramètres « ' . GROUPES_PARAMS[$groupe][0] . ' » enregistrés.');
    } catch (RuntimeException $ex) {
        flash('err', $ex->getMessage());
    }
    redirect('admin/parametres.php#' . (isset($groupe) && isset(GROUPES_PARAMS[$groupe]) ? $groupe : ''));
}

$titre_page = 'Paramètres';
require __DIR__ . '/../includes/header.php';
?>
<a class="card param-raccourci" href="<?= e(url('admin/reinitialisations.php')) ?>"><?= icon('key') ?> <span><b>Mots de passe oubliés</b><small>Générer et envoyer un code à 5 chiffres</small></span></a>
<a class="card param-raccourci" href="<?= e(url('admin/push_test.php')) ?>"><?= icon('bell') ?> <span><b>Notifications téléphone</b><small>Tester que le serveur sait les envoyer</small></span></a>
<nav class="param-nav" aria-label="Sections des paramètres">
  <?php foreach (GROUPES_PARAMS as $g => [$lib, $ic]): ?><a href="#<?= e($g) ?>"><?= icon($ic) ?> <?= e($lib) ?></a><?php endforeach; ?>
</nav>

<?php foreach (GROUPES_PARAMS as $g => [$lib, $ic]): ?>
<div class="card" id="<?= e($g) ?>">
  <h2><?= icon($ic) ?> <?= e($lib) ?></h2>
  <form method="post" enctype="multipart/form-data" autocomplete="off">
    <?= csrf_field() ?><input type="hidden" name="groupe" value="<?= e($g) ?>">
    <div class="form-grid">
    <?php foreach (PARAMS_DEF as $cle => [$gp, $lb, $type, $defaut, $aide]): if ($gp !== $g) continue; $val = param($cle); ?>
      <?php if ($type === 'bool'): ?>
        <div class="full"><label class="check"><input type="checkbox" name="<?= e($cle) ?>" value="1" <?= $val === '1' ? 'checked' : '' ?>> <?= e($lb) ?></label><?= $aide ? '<p class="aide">' . e($aide) . '</p>' : '' ?></div>
      <?php elseif ($type === 'area'): ?>
        <div class="full"><label for="p_<?= e($cle) ?>"><?= e($lb) ?></label><textarea id="p_<?= e($cle) ?>" name="<?= e($cle) ?>" style="min-height:90px"><?= e($val) ?></textarea><?= $aide ? '<p class="aide">' . e($aide) . '</p>' : '' ?></div>
      <?php elseif ($type === 'file'): $src = upload_url($val); ?>
        <div class="full"><label for="p_<?= e($cle) ?>"><?= e($lb) ?></label>
          <?php if ($src): ?><div style="margin:6px 0;background:repeating-conic-gradient(#eef2fb 0 25%,#fff 0 50%) 0 0/16px 16px;display:inline-block;border-radius:10px;padding:6px"><img src="<?= e($src) ?>" alt="" style="max-height:70px;display:block"></div>
            <label class="check"><input type="checkbox" name="retirer_<?= e($cle) ?>" value="1"> Retirer</label><?php endif; ?>
          <input type="file" id="p_<?= e($cle) ?>" name="<?= e($cle) ?>" accept="image/*"><?= $aide ? '<p class="aide">' . e($aide) . '</p>' : '' ?></div>
      <?php elseif ($type === 'color'): ?>
        <div><label for="p_<?= e($cle) ?>"><?= e($lb) ?></label><input type="color" id="p_<?= e($cle) ?>" name="<?= e($cle) ?>" value="<?= e($val ?: $defaut) ?>" style="height:46px;padding:4px"><?= $aide ? '<p class="aide">' . e($aide) . '</p>' : '' ?></div>
      <?php elseif (str_starts_with($type, 'select:')): ?>
        <div><label for="p_<?= e($cle) ?>"><?= e($lb) ?></label><select id="p_<?= e($cle) ?>" name="<?= e($cle) ?>"><?php foreach (explode('|', substr($type, 7)) as $o): ?><option <?= sel($val, $o) ?>><?= e($o) ?></option><?php endforeach; ?></select><?= $aide ? '<p class="aide">' . e($aide) . '</p>' : '' ?></div>
      <?php else: ?>
        <div><label for="p_<?= e($cle) ?>"><?= e($lb) ?></label><input id="p_<?= e($cle) ?>" type="<?= $type === 'number' ? 'number' : ($type === 'email' ? 'email' : 'text') ?>" name="<?= e($cle) ?>" value="<?= e($val) ?>"<?= $type === 'number' ? ' min="0" step="1" inputmode="numeric"' : '' ?>><?= $aide ? '<p class="aide">' . e($aide) . '</p>' : '' ?></div>
      <?php endif; ?>
    <?php endforeach; ?>
    </div>
    <button class="btn" type="submit"><?= icon('check') ?> Enregistrer cette section</button>
  </form>
</div>
<?php endforeach; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
