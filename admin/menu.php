<?php
/** menu.php — Toutes les sections de l'administration (utile surtout sur téléphone). */
require_once __DIR__ . '/../includes/auth.php';
$u = require_role('admin');

$sections = [
    ['admin/validations.php', 'shield-check', 'Validations', 'Inscriptions, paiements, contributions'],
    ['admin/surveillance.php', 'eye', 'Surveillance', 'Suivi disciplinaire'],
    ['admin/galerie.php', 'camera', 'Galerie', 'Photos et souvenirs'],
    ['admin/ecrits.php', 'pen', 'Écrits', 'Articles et témoignages'],
    ['admin/journal.php', 'search', 'Journal d\'audit', 'Qui a fait quoi'],
    ['admin/etat.php', 'shield-check', 'État et sauvegarde', 'Santé du site, sauvegarde en un clic'],
    ['relances.php', 'wallet', 'Relances paiement', 'WhatsApp pré-rempli, journal des relances'],
    ['admin/etudiants.php', 'users', 'Étudiants', 'Liste, inscription, export'],
    ['liste_etudiants.php', 'download', 'Listes à télécharger', 'A→Z, toutes filières ou par filière'],
    ['admin/enseignants.php', 'briefcase', 'Professeurs', 'Comptes et spécialités'],
    ['admin/secretaires.php', 'users', 'Secrétaires', 'Comptes du secrétariat'],
    ['admin/nominations.php', 'shield-check', 'Nominations', 'Responsables et délégués'],
    ['admin/rapports.php', 'chat', 'Rapports délégués', 'Signalements des délégués'],
    ['admin/filieres.php', 'layers', 'Filières', 'Programmes et frais'],
    ['admin/cours.php', 'book', 'Cours', 'Semestres, crédits, affectation'],
    ['admin/emploi.php', 'calendar', 'Emploi du temps', 'Séances et salles'],
    ['admin/notes.php', 'check', 'Notes', 'Consulter et corriger'],
    ['admin/presences.php', 'check-sq', 'Présences', 'Fiches par séance'],
    ['admin/site_qr.php', 'qr', 'QR code du site', 'Ouvre le site en un scan'],
    ['admin/qr.php', 'qr', 'Pointage QR', 'Séance du jour et code à 4 chiffres'],
    ['admin/salles.php', 'qr', 'Salles et QR', 'Affiches QR à imprimer'],
    ['admin/emplois_pdf.php', 'calendar', 'Emplois (PDF)', 'Emplois du temps à imprimer'],
    ['admin/bulletins.php', 'file', 'Bulletins', 'Générer en PDF'],
    ['admin/paiements.php', 'wallet', 'Paiements', 'Reçus et impayés'],
    ['admin/tranches.php', 'layers', 'Échéancier', 'Tranches de paiement'],
    ['admin/moyens.php', 'building', 'Où payer', 'Banques et Mobile Money'],
    ['admin/communiques.php', 'bell', 'Communiqués', 'Annonces aux étudiants'],
    ['admin/messages.php', 'inbox', 'Messages', 'Formulaire de contact'],
    ['admin/reinitialisations.php', 'key', 'Codes mot de passe', 'Mot de passe oublié : générer un code'],
    ['admin/push_test.php', 'bell', 'Notifications téléphone', 'Tester et suivre les appareils abonnés'],
    ['admin/signalements.php', 'shield-check', 'Messages signalés', 'Messagerie privée : signalements'],
    ['admin/fil.php', 'globe', 'Modération du fil', 'Publications et auteurs anonymes'],
    ['admin/exploits.php', 'award', 'Exploits', 'Réussites du site'],
    ['admin/parametres.php', 'sliders', 'Paramètres', 'Plus de 50 réglages'],
    ['admin/diagnostic.php', 'sliders', 'Diagnostic', 'Vitesse du site et de la base'],
    ['site/accueil.php', 'globe', 'Site public', 'Voir le site'],
    ['notifications.php', 'inbox', 'Notifications', 'Tes alertes'],
    ['profil.php', 'user', 'Mon profil', 'Mot de passe'],
    ['logout.php', 'log-out', 'Déconnexion', 'Quitter'],
];

$titre_page = 'Menu';
require __DIR__ . '/../includes/header.php';
?>
<div class="tiles">
  <?php foreach ($sections as [$href, $ic, $titre, $sous]): ?>
    <a class="tile" href="<?= e(url($href)) ?>"><span class="ic"><?= icon($ic) ?></span><?= e($titre) ?><small><?= e($sous) ?></small></a>
  <?php endforeach; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
