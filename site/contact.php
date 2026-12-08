<?php
require_once __DIR__ . '/../includes/auth.php';
$pdo = db();
$erreur = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();
    try {
        if (post('website') !== '') {   // champ piège rempli = robot : on fait semblant d'accepter
            flash('ok', 'Merci ! Ton message a bien été envoyé.');
            redirect('site/contact.php');
        }
        captcha_verifier();
        if (($_SESSION['dernier_message'] ?? 0) > time() - 30) {
            throw new RuntimeException('Merci de patienter quelques secondes avant d\'envoyer un autre message.');
        }
        $nom = post('nom'); $email = strtolower(post('email')); $sujet = post('sujet'); $message = post('message');
        if ($nom === '' || $sujet === '' || $message === '') throw new RuntimeException('Tous les champs sont obligatoires.');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Adresse email invalide.');
        if (mb_strlen($message) > 3000 || mb_strlen($sujet) > 150 || mb_strlen($nom) > 100) throw new RuntimeException('Message trop long.');
        $pdo->prepare('INSERT INTO messages_contact (nom, email, sujet, message) VALUES (?,?,?,?)')->execute([$nom, $email, $sujet, $message]);
        $_SESSION['dernier_message'] = time();
        flash('ok', 'Merci ! Ton message a bien été envoyé. Nous te répondrons rapidement.');
        redirect('site/contact.php');
    } catch (RuntimeException $ex) {
        $erreur = $ex->getMessage();
    } catch (PDOException $ex) {
        $erreur = message_erreur_bdd($ex);
    }
}

$espace = 'site';
$titre_page = 'Contact';
$description_page = "Contacter l'Institut Universitaire West Africa Union à Abomey-Calavi (Bénin) : adresse, téléphone, email et horaires d'ouverture.";
require __DIR__ . '/../includes/header.php';
$u = user();
?>
<section class="hero hero-small">
  <span class="blob b1"></span><span class="blob b2"></span>
  <div class="wrap"><span class="kicker" style="color:#ffd27a">Contact</span><h1>Parlons-nous</h1><p class="lead">Une question sur les inscriptions, les formations ou la scolarité ? Écris-nous.</p></div>
</section>
<section class="sec">
  <div class="wrap split" style="align-items:start">
    <div class="info-list">
      <div class="info-item"><span class="ic"><?= icon('pin') ?></span><div><b>Adresse</b><?= e(param('adresse')) ?></div></div>
      <div class="info-item"><span class="ic"><?= icon('phone') ?></span><div><b>Téléphone</b><?= e(param('telephone')) ?></div></div>
      <div class="info-item"><span class="ic"><?= icon('mail') ?></span><div><b>Email</b><?= e(param('email_contact')) ?></div></div>
      <a class="btn btn-wa btn-lg" href="<?= e(param('whatsapp_url', '#')) ?>" target="_blank" rel="noopener"><?= icon('chat') ?> Communauté WhatsApp</a>
    </div>
    <form class="card" method="post" style="margin:0">
      <h2>Envoyer un message</h2>
      <?php if ($erreur): ?><div class="alert alert-err"><?= e($erreur) ?></div><?php endif; ?>
      <?= csrf_field() ?>
      <div class="hp" aria-hidden="true"><label>Ne pas remplir<input name="website" tabindex="-1" autocomplete="off"></label></div>
      <div class="form-grid">
        <div><label for="nom">Nom complet</label><input id="nom" name="nom" required maxlength="100" value="<?= e($_POST['nom'] ?? ($u ? $u['prenom'] . ' ' . $u['nom'] : '')) ?>"></div>
        <div><label for="email">Email</label><input id="email" type="email" name="email" required value="<?= e($_POST['email'] ?? ($u['email'] ?? '')) ?>"></div>
        <div class="full"><label for="sujet">Sujet</label><input id="sujet" name="sujet" required maxlength="150" value="<?= e($_POST['sujet'] ?? '') ?>"></div>
        <div class="full"><label for="message">Message</label><textarea id="message" name="message" required maxlength="3000"><?= e($_POST['message'] ?? '') ?></textarea></div>
        <?= captcha_champ() ?>
      </div>
      <button class="btn btn-block" type="submit"><?= icon('mail') ?> Envoyer</button>
    </form>
  </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
