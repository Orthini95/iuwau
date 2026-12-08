<?php
/** site_qr.php — QR code du site (ouvre directement l'accueil) : à afficher, imprimer ou télécharger. */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/pointage.php';
$u = require_role('admin');

$adresse = adresse_publique() . '/';
// L'admin peut aussi saisir n'importe quelle adresse (ex. https://iuwau.vercel.app) pour en faire un QR code
$perso = trim((string)($_GET['adresse'] ?? ''));
if ($perso !== '' && preg_match('#^https?://[^\s<>"\']{3,200}$#i', $perso)) $adresse = $perso;
$svg = qr_svg($adresse);

if (isset($_GET['telecharger'])) {
    $svg = qr_svg($adresse);
    header('Content-Type: image/svg+xml; charset=utf-8');
    header('Content-Disposition: attachment; filename="IUWAU-QR-site.svg"');
    echo str_replace('<svg ', '<svg width="1000" height="1000" ', $svg);
    exit;
}

$titre_page = 'QR code du site';
require __DIR__ . '/../includes/header.php';
?>
<div class="card" style="text-align:center">
  <p class="muted">Scanner ce code ouvre directement le site de l'université.</p>
  <div class="affiche"><?= $svg ?></div>
  <p><b><?= e($adresse) ?></b></p>
  <form method="get" class="no-print" style="margin:10px 0">
    <label for="adr" class="muted">Autre adresse (facultatif)</label>
    <input id="adr" type="url" name="adresse" value="<?= e($perso) ?>" placeholder="https://iuwau.vercel.app" style="max-width:420px;margin:6px auto">
    <button class="btn btn-sm" type="submit">Générer</button>
  </form>
  <p>
    <a class="btn" href="?telecharger=1&amp;adresse=<?= e(rawurlencode($perso)) ?>">Télécharger (SVG)</a>
    <button type="button" class="btn btn-sec" onclick="window.print()">Imprimer</button>
  </p>
  <?php if (adresse_est_locale($adresse)): ?>
    <p class="alert alert-err">Cette adresse est locale : un téléphone ne pourra pas l'ouvrir. Renseigne l'adresse publique dans Paramètres (« Adresse du site pour les QR codes »).</p>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
