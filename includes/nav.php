<?php
/**
 * nav.php — Définition des menus de chaque espace.
 * Sur téléphone : barre du bas (éléments "mobile") avec une bulle qui glisse.
 * Sur ordinateur : menu latéral (portail) ou barre du haut (site).
 */
require_once __DIR__ . '/icons.php';

/** Crée un élément de menu avec des valeurs par défaut. */
function ni(string $href, string $label, string $icon, array $o = []): array
{
    return array_merge([
        'href' => $href, 'label' => $label, 'icon' => $icon,
        'mobile' => true,      // visible dans la barre du bas (téléphone)
        'desktop' => true,     // visible dans le menu latéral / la barre du haut
        'badge' => 0,          // pastille de notification
        'fallback' => false,   // actif quand aucun autre élément mobile ne l'est
        'cta' => false,        // bouton d'action mis en avant
        'groupe' => '',        // titre de section dans le menu latéral (ordinateur)
    ], $o);
}

function nav_items(string $espace): array
{
    $u = user();
    $non_lus = $u ? nb_non_lus((int)$u['id'], $u['role']) : 0;
    $notifs = $u ? nb_notifications((int)$u['id']) : 0;
    $contrib = param_bool('contributions_ouvertes');
    $galerie_on = param_bool('galerie_publique');

    switch ($espace) {
        case 'site':
            return array_values(array_filter([
                ni('site/accueil.php', 'Accueil', 'home'),
                ni('site/a_propos.php', 'À propos', 'info'),
                ni('site/formations.php', 'Formations', 'layers', ['mobile' => false]),
                $galerie_on ? ni('site/galerie.php', 'Galerie', 'camera') : null,
                param_bool('ecrits_publics') ? ni('site/ecrits.php', 'Écrits', 'pen', ['mobile' => false]) : null,
                ni('site/exploits.php', 'Exploits', 'award', ['mobile' => false]),
                ni('site/contact.php', 'Contact', 'mail'),
                $u ? ni('dashboard.php', 'Mon espace', 'user', ['cta' => true])
                   : ni('inscription.php', 'S\'inscrire', 'user-plus', ['cta' => true]),
            ]));
        case 'etudiant':
            $g1 = 'Mon parcours'; $g2 = 'Vie universitaire'; $g3 = 'Mon compte';
            $deleg = $u ? delegation_de((int)$u['id']) : null;
            $respE = $u ? filieres_du_responsable((int)$u['id']) : [];
            require_once __DIR__ . '/messagerie.php';
            $nb_msg = $u ? msg_non_lus((int)$u['id']) + msg_demandes_recues((int)$u['id']) : 0;
            return array_values(array_filter([
                $respE ? ni('enseignant/filiere.php', 'Ma filière', 'layers', ['mobile' => false, 'groupe' => 'Responsable · ' . implode(', ', array_column($respE, 'code'))]) : null,
                $respE ? ni('enseignant/annonces.php', 'Annoncer', 'bell', ['mobile' => false, 'groupe' => 'Responsable · ' . implode(', ', array_column($respE, 'code'))]) : null,
                $respE ? ni('enseignant/surveillance.php', 'Surveillance', 'eye', ['mobile' => false, 'groupe' => 'Responsable · ' . implode(', ', array_column($respE, 'code'))]) : null,
                $respE ? ni('enseignant/rapports.php', 'Rapports délégués', 'chat', ['mobile' => false, 'badge' => nb_rapports_nouveaux($u), 'groupe' => 'Responsable · ' . implode(', ', array_column($respE, 'code'))]) : null,
                $respE ? ni('liste_etudiants.php', 'Liste des étudiants', 'download', ['mobile' => false, 'groupe' => 'Responsable · ' . implode(', ', array_column($respE, 'code'))]) : null,
                $deleg ? ni('etudiant/delegation.php', 'Délégué', 'users', ['mobile' => false, 'groupe' => 'Délégué de classe · ' . $deleg['code'] . ' ' . $deleg['niveau']]) : null,
                ni('etudiant/accueil.php', 'Accueil', 'home', ['groupe' => $g1]),
                ni('etudiant/notes.php', 'Notes', 'book', ['groupe' => $g1]),
                dl_autorise('documents_actif') ? ni('documents.php', 'Documents', 'file', ['mobile' => false, 'groupe' => $g1]) : null,
                ni('etudiant/emploi.php', 'Emploi', 'calendar', ['groupe' => $g1]),
                ni('etudiant/scanner.php', 'Pointer', 'qr', ['groupe' => $g1]),
                ni('etudiant/presences.php', 'Présences', 'check-sq', ['mobile' => false, 'groupe' => $g1]),
                ni('fil.php', 'Actualités', 'globe', ['groupe' => $g2]),
                ni('etudiant/messages.php', 'Messages', 'chat', ['badge' => $nb_msg, 'groupe' => $g2]),
                ni('etudiant/scolarite.php', 'Scolarité', 'wallet', ['mobile' => false, 'groupe' => $g2]),
                ni('communiques.php', 'Annonces', 'bell', ['badge' => $non_lus, 'mobile' => false, 'groupe' => $g2]),
                $contrib ? ni('contribuer.php', 'Proposer un contenu', 'camera', ['mobile' => false, 'groupe' => $g2]) : null,
                ni('notifications.php', 'Notifications', 'inbox', ['mobile' => false, 'badge' => $notifs, 'groupe' => $g3]),
                ni('ma_page.php', 'Ma page publique', 'user', ['mobile' => false, 'groupe' => $g3]),
                ni('profil.php', 'Mon profil', 'user', ['mobile' => false, 'groupe' => $g3]),
                ni('parametres.php', 'Paramètres', 'sliders', ['mobile' => false, 'groupe' => $g3]),
                ni('site/accueil.php', 'Site de l\'université', 'globe', ['mobile' => false, 'groupe' => $g3]),
            ]));
        case 'enseignant':
            require_once __DIR__ . '/messagerie.php';
            $resp = $u ? filieres_du_responsable((int)$u['id']) : [];
            $g1 = 'Mon enseignement'; $g2 = $resp ? 'Ma filière · ' . implode(', ', array_column($resp, 'code')) : ''; $g3 = 'Mon compte';
            return array_values(array_filter([
                ni('enseignant/accueil.php', 'Accueil', 'home', ['groupe' => $g1]),
                ni('enseignant/emploi.php', 'Emploi', 'calendar', ['groupe' => $g1]),
                dl_autorise('documents_actif') ? ni('documents.php', 'Documents', 'file', ['mobile' => false, 'groupe' => $g1]) : null,
                ni('enseignant/notes.php', 'Notes', 'book', ['groupe' => $g1]),
                ni('enseignant/presences.php', 'Présences', 'check-sq', ['groupe' => $g1]),
                ni('enseignant/qr.php', 'Pointage QR', 'qr', ['mobile' => false, 'groupe' => $g1]),
                ni('enseignant/scanner.php', 'Mon arrivée', 'camera', ['mobile' => false, 'groupe' => $g1]),
                ni('fil.php', 'Actualités', 'globe', ['mobile' => !$resp, 'groupe' => $g1]),
                ni('etudiant/messages.php', 'Messages', 'chat', ['badge' => $u ? msg_non_lus((int)$u['id']) : 0, 'groupe' => $g1]),
                ni('communiques.php', 'Annonces', 'bell', ['badge' => $non_lus, 'mobile' => false, 'groupe' => $g1]),
                $resp ? ni('enseignant/filiere.php', 'Ma filière', 'layers', ['groupe' => $g2]) : null,
                ni('liste_etudiants.php', 'Liste des étudiants', 'download', ['mobile' => false, 'groupe' => $resp ? $g2 : $g1]),
                $resp ? ni('enseignant/annonces.php', 'Annoncer', 'bell', ['mobile' => false, 'groupe' => $g2]) : null,
                $resp ? ni('enseignant/surveillance.php', 'Surveillance', 'eye', ['mobile' => false, 'groupe' => $g2]) : null,
                $resp ? ni('enseignant/rapports.php', 'Rapports délégués', 'chat', ['mobile' => false, 'badge' => nb_rapports_nouveaux($u), 'groupe' => $g2]) : null,
                $contrib ? ni('contribuer.php', 'Proposer un contenu', 'camera', ['mobile' => false, 'groupe' => $g3]) : null,
                ni('notifications.php', 'Notifications', 'inbox', ['mobile' => false, 'badge' => $notifs, 'groupe' => $g3]),
                ni('ma_page.php', 'Ma page publique', 'user', ['mobile' => false, 'groupe' => $g3]),
                ni('profil.php', 'Mon profil', 'user', ['mobile' => false, 'groupe' => $g3]),
                ni('parametres.php', 'Paramètres', 'sliders', ['mobile' => false, 'groupe' => $g3]),
                ni('site/accueil.php', 'Site de l\'université', 'globe', ['mobile' => false, 'groupe' => $g3]),
            ]));
        case 'secretaire':
            $g1 = 'Secrétariat'; $g2 = 'Mon compte';
            return array_values(array_filter([
                ni('secretaire/accueil.php', 'Accueil', 'home', ['groupe' => $g1]),
                ni('secretaire/paiements.php', 'Paiements', 'wallet', ['badge' => nb_declarations_attente(), 'groupe' => $g1]),
                ni('secretaire/etudiants.php', 'Étudiants', 'user', ['groupe' => $g1]),
                ni('secretaire/moyens.php', 'Où payer', 'building', ['groupe' => $g1]),
                ni('documents.php', 'Documents', 'file', ['mobile' => false, 'groupe' => $g1]),
                ni('relances.php', 'Relances paiement', 'wallet', ['mobile' => false, 'groupe' => $g1]),
                ni('secretaire/reinitialisations.php', 'Codes mot de passe', 'key', ['mobile' => false, 'groupe' => $g1]),
                ni('secretaire/nominations.php', 'Nominations', 'shield-check', ['mobile' => false, 'groupe' => $g1]),
                ni('secretaire/emplois.php', 'Emplois du temps', 'calendar', ['mobile' => false, 'groupe' => $g1]),
                ni('communiques.php', 'Annonces', 'bell', ['badge' => $non_lus, 'groupe' => $g1]),
                ni('notifications.php', 'Notifications', 'inbox', ['badge' => $notifs, 'groupe' => $g2]),
                ni('profil.php', 'Mon profil', 'user', ['mobile' => false, 'groupe' => $g2]),
                ni('parametres.php', 'Paramètres', 'sliders', ['mobile' => false, 'groupe' => $g2]),
                ni('site/accueil.php', 'Site de l\'université', 'globe', ['mobile' => false, 'groupe' => $g2]),
            ]));
        case 'admin':
            $nv = nb_validations();
            $g1 = 'Pilotage'; $g2 = 'Personnes'; $g3 = 'Pédagogie'; $g4 = 'Finances'; $g5 = 'Communication'; $g6 = 'Système';
            return [
                ni('admin/accueil.php', 'Accueil', 'home', ['groupe' => $g1]),
                ni('admin/validations.php', 'Validations', 'shield-check', ['badge' => $nv['total'], 'groupe' => $g1]),
                ni('admin/etudiants.php', 'Étudiants', 'users', ['groupe' => $g2]),
                ni('liste_etudiants.php', 'Listes à télécharger', 'download', ['mobile' => false, 'groupe' => $g2]),
                ni('admin/enseignants.php', 'Professeurs', 'briefcase', ['mobile' => false, 'groupe' => $g2]),
                ni('admin/filieres.php', 'Filières', 'layers', ['mobile' => false, 'groupe' => $g2]),
                ni('admin/nominations.php', 'Nominations', 'shield-check', ['mobile' => false, 'groupe' => $g2]),
                ni('admin/rapports.php', 'Rapports délégués', 'chat', ['mobile' => false, 'badge' => nb_rapports_nouveaux($u ?? ['role' => 'admin']), 'groupe' => $g2]),
                ni('admin/reinitialisations.php', 'Codes mot de passe', 'key', ['mobile' => false, 'groupe' => $g2]),
                ni('admin/signalements.php', 'Messages signalés', 'alert', ['mobile' => false, 'groupe' => $g2]),
                ni('admin/fil.php', 'Modération du fil', 'alert', ['mobile' => false, 'groupe' => $g2]),
                ni('admin/cours.php', 'Cours', 'book', ['mobile' => false, 'groupe' => $g3]),
                ni('admin/emploi.php', 'Emploi du temps', 'calendar', ['mobile' => false, 'groupe' => $g3]),
                ni('admin/notes.php', 'Notes', 'check', ['mobile' => false, 'groupe' => $g3]),
                ni('admin/presences.php', 'Présences', 'check-sq', ['mobile' => false, 'groupe' => $g3]),
                ni('admin/qr.php', 'Pointage QR', 'qr', ['mobile' => false, 'groupe' => $g3]),
                ni('admin/surveillance.php', 'Surveillance', 'eye', ['mobile' => false, 'groupe' => $g3]),
                ni('admin/bulletins.php', 'Bulletins', 'file', ['mobile' => false, 'groupe' => $g3]),
                ni('admin/paiements.php', 'Paiements', 'wallet', ['mobile' => false, 'badge' => $nv['paiements'], 'groupe' => $g4]),
                ni('admin/tranches.php', 'Échéancier', 'layers', ['mobile' => false, 'groupe' => $g4]),
                ni('admin/moyens.php', 'Où payer', 'building', ['mobile' => false, 'groupe' => $g4]),
                ni('admin/secretaires.php', 'Secrétaires', 'users', ['mobile' => false, 'groupe' => $g2]),
                ni('admin/salles.php', 'Salles et QR', 'qr', ['mobile' => false, 'groupe' => $g3]),
                ni('admin/site_qr.php', 'QR code du site', 'qr', ['mobile' => false, 'groupe' => $g3]),
                ni('admin/emplois_pdf.php', 'Emplois (PDF)', 'calendar', ['mobile' => false, 'groupe' => $g3]),
                ni('admin/communiques.php', 'Annonces', 'bell', ['groupe' => $g5]),
                ni('documents.php', 'Documents', 'file', ['mobile' => false, 'groupe' => $g5]),
                ni('admin/messages.php', 'Messages', 'inbox', ['mobile' => false, 'badge' => nb_messages_non_lus(), 'groupe' => $g5]),
                ni('admin/galerie.php', 'Galerie', 'camera', ['mobile' => false, 'groupe' => $g5]),
                ni('admin/ecrits.php', 'Écrits', 'pen', ['mobile' => false, 'groupe' => $g5]),
                ni('admin/exploits.php', 'Exploits', 'award', ['mobile' => false, 'groupe' => $g5]),
                ni('admin/menu.php', 'Menu', 'grid', ['desktop' => false, 'fallback' => true]),
                ni('admin/parametres.php', 'Paramètres', 'sliders', ['mobile' => false, 'groupe' => $g6]),
                ni('admin/journal.php', 'Journal', 'file', ['mobile' => false, 'groupe' => $g6]),
                ni('relances.php', 'Relances paiement', 'wallet', ['mobile' => false, 'groupe' => $g6]),
                ni('admin/etat.php', 'État et sauvegarde', 'shield-check', ['mobile' => false, 'groupe' => $g6]),
                ni('admin/diagnostic.php', 'Diagnostic', 'sliders', ['mobile' => false, 'groupe' => $g6]),
                ni('notifications.php', 'Notifications', 'inbox', ['mobile' => false, 'badge' => $notifs, 'groupe' => $g6]),
                ni('profil.php', 'Mon compte', 'lock', ['mobile' => false, 'groupe' => $g6]),
                ni('site/accueil.php', 'Site de l\'université', 'globe', ['mobile' => false, 'groupe' => $g6]),
            ];
    }
    return [];
}

/** Cet élément correspond-il à la page affichée ? */
function nav_actif(array $item): bool
{
    $script = $_SERVER['SCRIPT_NAME'] ?? '';
    $h = $item['href'];
    return $script === '/' . $h || (substr($script, -strlen($h) - 1) === '/' . $h);
}

/**
 * Barre du bas (téléphone). La bulle ("span vide") glisse de l'ancienne
 * icône vers la nouvelle : l'ancienne position est gardée en session PHP,
 * et l'animation est faite en CSS pur (voir @keyframes bnSlide).
 */
function render_bottom_nav(array $items, string $espace): string
{
    $mobile = array_values(array_filter($items, fn($i) => $i['mobile']));
    if (!$mobile) return '';

    $to = -1;
    foreach ($mobile as $idx => $it) {
        if (nav_actif($it)) $to = $idx;
    }
    if ($to === -1) {   // page secondaire : on allume l'élément "Menu" s'il existe
        foreach ($mobile as $idx => $it) {
            if ($it['fallback']) $to = $idx;
        }
    }
    $cle = 'nav_prec_' . $espace;
    $from = $_SESSION[$cle] ?? $to;
    $_SESSION[$cle] = $to;
    $classe = 'bn-indicator' . ($to < 0 ? ' bn-off' : ($from < 0 ? ' bn-enter' : ''));
    if ($from < 0) $from = max($to, 0);

    $html = '<nav class="bottom-nav" aria-label="Navigation principale"><div class="bn-track" style="--n:' . count($mobile)
          . ';--from:' . $from . ';--to:' . max($to, 0) . '">';
    $html .= '<span class="' . $classe . '" aria-hidden="true"></span>';
    foreach ($mobile as $idx => $it) {
        $actif = $idx === $to;
        $html .= '<a class="bn-item' . ($actif ? ' active' : '') . '" href="' . e(url($it['href'])) . '"'
               . ($actif ? ' aria-current="page"' : '') . '>' . icon($it['icon'])
               . '<span class="bn-label">' . e($it['label']) . '</span>'
               . ($it['badge'] > 0 ? '<span class="bn-badge">' . (int)$it['badge'] . '</span>' : '')
               . '</a>';
    }
    return $html . '</div></nav>';
}
