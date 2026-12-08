<?php
require_once __DIR__ . '/../includes/auth.php';
$espace = 'site';
$titre_page = 'Confidentialité et mentions légales';
$description_page = "Confidentialité, protection des données et mentions légales du site de l'Institut Universitaire West Africa Union.";
require __DIR__ . '/../includes/header.php';
?>
<section class="hero hero-small">
  <span class="blob b1"></span><span class="blob b2"></span>
  <div class="wrap"><span class="kicker" style="color:#ffd27a">Légal</span><h1>Confidentialité et mentions légales</h1></div>
</section>
<section class="sec"><div class="wrap">
<div class="card"><h2>Données collectées</h2>
<p class="muted">Pour gérer la scolarité, <?= e(param('nom_universite')) ?> enregistre : identité, coordonnées, filière et niveau, notes, présences, paiements (et preuves jointes) et, si tu les fournis, photo de profil et pièces de ton dossier.</p>
<h2>Usage</h2>
<p class="muted">Ces données servent uniquement à la gestion pédagogique et administrative (bulletins, attestations, reçus, emploi du temps, suivi des paiements). Elles ne sont ni vendues ni cédées à des tiers.</p>
<h2>Accès et sécurité</h2>
<p class="muted">Chaque rôle (étudiant, enseignant, secrétariat, administration) n'accède qu'aux informations nécessaires. Les mots de passe sont chiffrés, les connexions sont protégées contre les tentatives répétées et les actions sensibles sont enregistrées dans un journal d'audit. Les pièces jointes sont stockées hors d'accès public.</p>
<h2>Tes droits</h2>
<p class="muted">Tu peux demander l'accès, la correction ou la suppression de tes données en écrivant à <?= e(param('email_contact')) ?> ou en te présentant au secrétariat, conformément à la réglementation applicable en matière de protection des données personnelles.</p>
<h2>Éditeur du site</h2>
<p class="muted"><?= e(param('nom_universite')) ?> — <?= e(param('adresse')) ?> — <?= e(param('telephone')) ?></p></div>
</div></section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
