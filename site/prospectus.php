<?php
/** Prospectus PDF public, généré depuis la base. L'administrateur peut le désactiver (Paramètres → Scolarité). */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/documents.php';
if (!param_bool('prospectus_actif')) {
    http_response_code(404);
    $espace = 'site'; $titre_page = 'Prospectus';
    require __DIR__ . '/../includes/header.php';
    echo '<section class="sec"><div class="wrap"><div class="card"><p class="vide">Le prospectus n\'est pas disponible pour le moment. Contacte le secrétariat.</p></div></div></section>';
    require __DIR__ . '/../includes/footer.php';
    exit;
}
pdf_envoyer(pdf_prospectus(db()), 'Prospectus_' . preg_replace('/\W+/', '', param('annee_academique', '')) . '.pdf');
