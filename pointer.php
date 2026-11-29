<?php
/**
 * pointer.php — Page ouverte quand on scanne le QR code collé sur la porte d'une salle (?r=<jeton>).
 * Non connecté : on garde le lien, on connecte la personne, puis elle revient ici.
 * Il faut ensuite taper le code à 4 chiffres donné par le professeur (POST + CSRF) : un simple scan ne marque rien.
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/pointage.php';

$r = strtolower((string)($_GET['r'] ?? $_POST['r'] ?? ''));
if (!preg_match('/^[a-z0-9]{24}$/', $r)) $r = '';

if (!user()) {
    $_SESSION['apres_connexion'] = 'pointer.php?r=' . $r;
    flash('ok', 'Connecte-toi pour pointer ta présence.');
    redirect('index.php');
}
$u = require_login();
$pdo = db();
$salle = $r !== '' ? salle_par_jeton($pdo, $r) : null;
$erreur = '';
$res = null;
$seance = null;

if (!$salle) {
    $erreur = 'QR code inconnu ou désactivé. Scanne le QR code collé sur la porte de ta salle.';
} elseif (!in_array($u['role'], ['etudiant', 'enseignant'], true)) {
    $erreur = 'Le pointage concerne les étudiants et les professeurs.';
} else {
    $ouvertes = seances_pointables($pdo, $u, (int)$salle['id']);
    $seance = $ouvertes[0] ?? null;
    if (!$seance) {
        $erreur = 'Aucun pointage ouvert dans « ' . $salle['nom'] . ' » pour toi en ce moment. Le professeur doit d\'abord ouvrir le pointage de son cours.';
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            $res = pointer($pdo, $u, $seance, post('code'));
        } catch (RuntimeException $ex) {
            $erreur = $ex->getMessage();
        } catch (PDOException $ex) {
            $erreur = message_erreur_bdd($ex);
        }
    }
}
$espace = in_array($u['role'], ['etudiant', 'enseignant', 'admin', 'secretaire'], true) ? $u['role'] : 'site';
$titre_page = 'Pointage de présence';
require __DIR__ . '/includes/header.php';
?>
<div class="card" style="max-width:520px;margin:20px auto;text-align:center">
  <div class="ic role-ic" style="margin:0 auto 10px"><?= icon('qr') ?></div>
  <?php if ($res): ?>
    <h1>Présence enregistrée ✔</h1>
    <p><b><?= e($res['libelle']) ?></b></p>
    <p>Arrivée à <b><?= e($res['heure']) ?></b> — <?= badge_statut_pointage($res['statut']) ?></p>
    <a class="btn" href="<?= e(url(accueil_du_role($u['role']))) ?>">Retour à mon espace</a>
  <?php else: ?>
    <?php if ($erreur): ?><div class="alert alert-err"><?= e($erreur) ?></div><?php endif; ?>
    <?php if ($seance): ?>
      <h1>Pointer ma présence</h1>
      <p><b><?= e($seance['libelle']) ?></b><br><span class="aide"><?= e($salle['nom']) ?> · <?= e(mb_strtoupper($u['nom']) . ' ' . $u['prenom']) ?> · <?= e(date('d/m/Y H:i')) ?></span></p>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="r" value="<?= e($r) ?>">
        <label for="code">Code à 4 chiffres donné par le professeur</label>
        <input id="code" class="pin-input" type="text" name="code" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" required autocomplete="off" autofocus>
        <p><button class="btn btn-block" type="submit"><?= icon('check-sq') ?> Je suis présent(e)</button></p>
      </form>
    <?php else: ?>
      <h1>Pointage impossible</h1>
      <a class="btn btn-light" href="<?= e(url(accueil_du_role($u['role']))) ?>">Retour à mon espace</a>
    <?php endif; ?>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php';
