<?php
require_once __DIR__ . '/../includes/auth.php';
$espace = 'site';
$titre_page = 'Questions fréquentes';
$description_page = "Questions fréquentes sur l'IUWAU : inscription, frais de scolarité, documents, emploi du temps, notes et espace étudiant.";
require __DIR__ . '/../includes/header.php';
?>
<section class="hero hero-small">
  <span class="blob b1"></span><span class="blob b2"></span>
  <div class="wrap"><span class="kicker" style="color:#ffd27a">Aide</span><h1>Questions fréquentes</h1></div>
</section>
<section class="sec"><div class="wrap">
<?php
$q = [
  ['Comment me connecter ?', 'Utilise l\'adresse email et le mot de passe donnés lors de ton inscription, depuis la page « Espace de connexion ». Ton compte doit avoir été validé par l\'administration.'],
  ['J\'ai oublié mon mot de passe.', 'Le mot de passe est réinitialisé par l\'administration. Écris-nous via la page Contact (ou passe au secrétariat) avec ton nom et ton matricule : un mot de passe provisoire te sera remis et tu devras le changer à la connexion.'],
  ['Comment payer ma scolarité ?', 'Paie par l\'un des moyens indiqués dans « Scolarité » (Mobile Money, banque ou espèces au secrétariat), puis déclare le paiement avec la preuve (capture du SMS ou bordereau). Le secrétariat le vérifie et te délivre un reçu PDF.'],
  ['Comment pointer ma présence ?', 'Scanne le QR code affiché à la porte de la salle avec l\'appareil photo de ton téléphone, puis saisis le code à 4 chiffres donné par l\'enseignant pour la séance.'],
  ['Où trouver mon attestation, mon bulletin, mon emploi du temps ?', 'Dans ton espace étudiant : chaque document est téléchargeable en PDF. L\'authenticité d\'une attestation peut être vérifiée par un tiers sur la page « Vérifier une attestation ».'],
  ['Mes données sont-elles protégées ?', 'Oui. Consulte notre page <a href="' . e(url('site/confidentialite.php')) . '">Confidentialité</a>.'],
];
foreach ($q as [$qq, $r]): ?>
  <div class="card" style="margin-bottom:12px"><h3 style="margin:0 0 6px"><?= e($qq) ?></h3><p class="muted" style="margin:0"><?= strpos($r, '<a ') !== false ? $r : e($r) ?></p></div>
<?php endforeach; ?>
  <p><a class="btn btn-primary" href="<?= e(url('site/contact.php')) ?>">Une autre question ? Contacte-nous</a></p>
</div></section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
