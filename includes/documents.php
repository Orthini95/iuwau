<?php
/**
 * documents.php — Génération des documents PDF (attestation, bulletin,
 * fiche de présence, reçu) avec la bibliothèque FPDF (includes/lib/fpdf.php).
 * Les accents sont convertis en Windows-1252 par la méthode t().
 */
require_once __DIR__ . '/lib/fpdf.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/uploads.php';

class UniPDF extends FPDF
{
    public bool $avec_entete = true;

    public function __construct($orientation = 'P', $unit = 'mm', $size = 'A4')
    {
        parent::__construct($orientation, $unit, $size);
        // Police Poppins (même police que le site) : Regular, Bold, Italic
        $this->AddFont('Poppins', '', 'Poppins-Regular.php');
        $this->AddFont('Poppins', 'B', 'Poppins-Bold.php');
        $this->AddFont('Poppins', 'I', 'Poppins-Italic.php');
    }

    /** Helvetica et Times sont remplacées par Poppins (légèrement réduite car plus large). Courier reste pour les codes. */
    public function SetFont($family, $style = '', $size = 0): void
    {
        if (strtolower($family) === 'helvetica') {
            $family = 'Poppins';
            $style = str_replace('U', '', strtoupper($style));
            $size = $size * 0.9;
        }
        parent::SetFont($family, $style, $size);
    }

    /** Prépare une image (logo, signature, cachet) pour FPDF : aplatie sur fond blanc en JPEG (FPDF ne gère pas la transparence). */
    public function image_prete(?string $rel): ?string
    {
        $octets = upload_url($rel) !== '' ? fichier_lire((string)$rel) : null;
        if (!$octets || !extension_loaded('gd')) return null;
        $im = @imagecreatefromstring($octets);
        if (!$im) return null;
        $w = imagesx($im); $h = imagesy($im);
        $fond = imagecreatetruecolor($w, $h);
        imagefill($fond, 0, 0, imagecolorallocate($fond, 255, 255, 255));
        imagecopy($fond, $im, 0, 0, 0, 0, $w, $h);
        $tmp = tempnam(sys_get_temp_dir(), 'ug') . '.jpg';
        imagejpeg($fond, $tmp, 92);
        $this->tmp_images[] = $tmp;
        return $tmp;
    }
    public array $tmp_images = [];
    public function __destruct()
    {
        foreach ($this->tmp_images as $f) @unlink($f);
    }

    /**
     * Bloc de signature : fonction, signature (image si elle existe), cachet, nom. Aligné à droite.
     * Sans image et si « signature_manuelle » est activé : espace vide « Signature et cachet » à faire apposer au secrétariat.
     */
    public function bloc_signature(string $fonction, string $nom, string $cle_signature, bool $avec_cachet = true): void
    {
        $x = $this->GetPageWidth() - 12 - 66;
        if ($this->AutoPageBreak && $this->GetY() > $this->GetPageHeight() - 52) $this->AddPage();
        $y = $this->GetY();
        $this->SetXY($x, $y);
        $this->SetFont('Helvetica', 'B', 10);
        $this->C(66, 6, $fonction, 0, 1, 'C');
        $sig = $this->image_prete(param($cle_signature));
        $cac = $avec_cachet ? $this->image_prete(param('cachet')) : null;
        if ($sig) $this->Image($sig, $x + 8, $y + 7, 0, 15);
        if ($cac) $this->Image($cac, $x + 40, $y + 6, 0, 17);
        if (!$sig && !$cac && param_bool('signature_manuelle')) {
            $this->SetDrawColor(150, 160, 180);
            $this->SetLineWidth(0.2);
            $this->Rect($x + 3, $y + 7, 60, 15);
            $this->SetFont('Helvetica', 'I', 7.5);
            $this->SetTextColor(120, 130, 150);
            $this->SetXY($x + 3, $y + 12);
            $this->C(60, 5, 'Signature et cachet', 0, 0, 'C');
            $this->SetTextColor(15, 23, 42);
        }
        $this->SetXY($x, $y + 24);
        $this->SetFont('Helvetica', '', 10);
        $this->C(66, 6, $nom, 0, 1, 'C');
    }

    /** Convertit un texte UTF-8 en Windows-1252 (accents corrects dans le PDF). */
    public function t($texte): string
    {
        $texte = (string)$texte;
        if (langue() === 'en') $texte = i18n_texte($texte, i18n_dico());   // PDF dans la langue choisie
        return mb_convert_encoding($texte, 'Windows-1252', 'UTF-8');
    }

    /** Écrit une cellule avec conversion des accents. */
    public function C($w, $h, $texte, $bord = 0, $ln = 0, $align = '', $fond = false): void
    {
        $this->Cell($w, $h, $this->t($texte), $bord, $ln, $align, $fond);
    }

    public function Header(): void
    {
        if (!$this->avec_entete) return;
        $w = $this->GetPageWidth();
        $this->SetFillColor(29, 63, 156);
        $this->Rect(0, 0, $w, 26, 'F');
        $this->SetFillColor(245, 166, 35);
        $this->Rect(0, 26, $w, 1.6, 'F');
        $this->SetTextColor(255, 255, 255);
        $x0 = 12;
        if ($logo = $this->image_prete(param('logo'))) { $this->Rect(10, 4, 18, 18, 'F'); $this->Image($logo, 10.5, 4.5, 17, 17); $x0 = 32; }
        $this->SetFont('Helvetica', 'B', 15);
        $this->SetXY($x0, 7);
        $this->C($w - $x0 - 12, 7, param('nom_universite'), 0, 1);
        $this->SetFont('Helvetica', '', 8.5);
        $this->SetX($x0);
        $this->C($w - $x0 - 12, 5, param('adresse') . '  |  Tél : ' . param('telephone') . '  |  ' . param('email_contact'), 0, 1);
        $this->SetY(34);
        $this->SetTextColor(15, 23, 42);
    }

    public function Footer(): void
    {
        $this->SetY(-12);
        $this->SetFont('Helvetica', '', 7.5);
        $this->SetTextColor(120, 130, 150);
        if (param('pied_document') !== '') { $this->C(0, 4, param('pied_document'), 0, 1, 'C'); }
        $this->C(0, 5, 'Document généré par ' . APP_NAME . ' le ' . date('d/m/Y à H:i') . '  -  Page ' . $this->PageNo() . '/{nb}', 0, 0, 'C');
    }

    /** Titre centré avec trait doré dessous. */
    public function titre(string $texte, int $taille = 17): void
    {
        $this->SetFont('Helvetica', 'B', $taille);
        $this->SetTextColor(29, 63, 156);
        $this->C(0, 10, $texte, 0, 1, 'C');
        $x = ($this->GetPageWidth() - 40) / 2;
        $this->SetDrawColor(245, 166, 35);
        $this->SetLineWidth(0.9);
        $this->Line($x, $this->GetY() + 1, $x + 40, $this->GetY() + 1);
        $this->SetLineWidth(0.2);
        $this->SetDrawColor(200, 208, 225);
        $this->SetTextColor(15, 23, 42);
        $this->Ln(6);
    }

    /** Ligne "Libellé : valeur". */
    public function champ(string $libelle, string $valeur, float $wl = 42, float $h = 6.5): void
    {
        $this->SetFont('Helvetica', '', 10);
        $this->SetTextColor(100, 110, 130);
        $this->C($wl, $h, $libelle, 0, 0);
        $this->SetFont('Helvetica', 'B', 10);
        $this->SetTextColor(15, 23, 42);
        $this->C(0, $h, $valeur, 0, 1);
    }
}

function pdf_nouveau(string $orientation = 'P', string $format = 'A4'): UniPDF
{
    $pdf = new UniPDF($orientation, 'mm', $format);
    $pdf->AliasNbPages();
    $pdf->SetAutoPageBreak(true, 16);
    $pdf->SetMargins(12, 12, 12);
    $pdf->SetCreator(APP_NAME);
    return $pdf;
}

/** Envoie le PDF au navigateur (téléchargement) et arrête le script. */
function pdf_envoyer(UniPDF $pdf, string $nom_fichier): never
{
    while (ob_get_level() > 0) ob_end_clean();   // aucun octet ne doit précéder le PDF
    $pdf->Output('D', $nom_fichier);
    exit;
}

/** Nettoie un texte pour l'utiliser dans un nom de fichier. */
function nom_fichier(string $texte): string
{
    $texte = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $texte) ?: $texte;
    return trim(preg_replace('/[^A-Za-z0-9]+/', '_', $texte), '_');
}

function url_absolue(string $chemin): string
{
    $hote = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $schema = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    return $schema . '://' . $hote . url($chemin);
}

// ============================================================
//  1. Attestation d'inscription
// ============================================================
function pdf_attestation(array $etu): UniPDF
{
    $f = $etu['sexe'] === 'F';
    $pdf = pdf_nouveau();
    $pdf->AddPage();
    $pdf->SetDrawColor(29, 63, 156);
    $pdf->SetLineWidth(0.6);
    $pdf->Rect(8, 32, 194, 252);
    $pdf->SetLineWidth(0.2);

    $pdf->SetY(44);
    $pdf->titre('ATTESTATION D\'INSCRIPTION', 21);
    $pdf->SetFont('Helvetica', '', 10);
    $pdf->SetTextColor(100, 110, 130);
    $pdf->C(0, 6, 'N° ' . $etu['matricule'] . ' / ' . $etu['annee_academique'], 0, 1, 'C');
    $pdf->Ln(10);

    $pdf->SetX(22);
    $pdf->SetFont('Helvetica', '', 12);
    $pdf->SetTextColor(15, 23, 42);
    $pdf->MultiCell(166, 8, $pdf->t('Je soussigné(e), ' . param('directeur', 'Le Directeur') . ', atteste par la présente que :'), 0, 'L');
    $pdf->Ln(4);

    $pdf->SetFont('Helvetica', 'B', 17);
    $pdf->SetTextColor(29, 63, 156);
    $pdf->C(0, 12, ($f ? 'Mme ' : 'M. ') . mb_strtoupper($etu['nom']) . ' ' . $etu['prenom'], 0, 1, 'C');
    $pdf->Ln(4);

    $naissance = $etu['date_naissance'] ? ($f ? 'Née' : 'Né') . ' le ' . date_fr($etu['date_naissance']) . ($etu['lieu_naissance'] ? ' à ' . $etu['lieu_naissance'] : '') . ', ' : '';
    $texte = $naissance . ($f ? 'est régulièrement inscrite' : 'est régulièrement inscrit') . ' à ' . param('nom_universite') . ' (' . param('sigle') . ') '
           . 'en ' . $etu['niveau'] . ', filière « ' . $etu['filiere_nom'] . ' », au titre de l\'année académique ' . $etu['annee_academique']
           . ', sous le numéro matricule ' . $etu['matricule'] . '.';
    $pdf->SetX(22);
    $pdf->SetFont('Helvetica', '', 12);
    $pdf->SetTextColor(15, 23, 42);
    $pdf->MultiCell(166, 8, $pdf->t($texte), 0, 'J');
    $pdf->Ln(3);
    $pdf->SetX(22);
    $pdf->MultiCell(166, 8, $pdf->t('La présente attestation est délivrée à l\'intéressé' . ($f ? 'e' : '') . ' pour servir et valoir ce que de droit.'), 0, 'J');

    $pdf->Ln(12);
    $pdf->SetFont('Helvetica', '', 11);
    $pdf->SetX(22);
    $pdf->C(166, 7, 'Fait à ' . param('ville', 'Calavi') . ', le ' . date('d/m/Y'), 0, 1, 'R');
    $pdf->Ln(2);
    $pdf->bloc_signature(param('directeur_fonction', 'Le Directeur'), param('directeur', ''), 'signature_directeur');
    // Photo de l'étudiant (en haut à droite du cadre)
    if ($ph = $pdf->image_prete($etu['photo'] ?? null)) $pdf->Image($ph, 160, 40, 30, 30);

    // Cadre de vérification
    $y = 238;
    $pdf->SetFillColor(243, 246, 252);
    $pdf->SetDrawColor(200, 208, 225);
    $pdf->Rect(18, $y, 174, 36, 'DF');
    $pdf->SetXY(24, $y + 4);
    $pdf->SetFont('Helvetica', 'B', 9.5);
    $pdf->SetTextColor(29, 63, 156);
    $pdf->C(0, 5, 'Vérification d\'authenticité', 0, 1);
    $pdf->SetX(24);
    $pdf->SetFont('Helvetica', '', 9);
    $pdf->SetTextColor(60, 70, 90);
    $pdf->C(0, 5, 'Code de vérification :', 0, 0);
    $pdf->SetFont('Courier', 'B', 12);
    $pdf->SetTextColor(15, 23, 42);
    $pdf->SetX(64);
    $pdf->C(0, 5, $etu['code_verification'], 0, 1);
    $pdf->SetX(24);
    $pdf->SetFont('Helvetica', '', 8.5);
    $pdf->SetTextColor(60, 70, 90);
    $pdf->MultiCell(160, 4.6, $pdf->t('Pour vérifier ce document, rendez-vous sur : ' . url_absolue('site/verifier.php') . ' et saisissez le code ci-dessus.'), 0, 'L');
    return $pdf;
}

// ============================================================
//  2. Bulletin de notes (une page ; appelé plusieurs fois pour une classe)
// ============================================================
function pdf_bulletin_page(UniPDF $pdf, array $d): void
{
    $e = $d['etu'];
    $pdf->AddPage();
    $pdf->titre('BULLETIN DE NOTES — SEMESTRE ' . substr($d['semestre'], 1), 16);
    $pdf->SetFont('Helvetica', '', 9.5);
    $pdf->SetTextColor(100, 110, 130);
    $pdf->C(0, 5, 'Année académique ' . $e['annee_academique'], 0, 1, 'C');
    $pdf->Ln(4);

    // Bloc identité
    $pdf->SetFillColor(243, 246, 252);
    $pdf->Rect(12, $pdf->GetY(), 186, 30, 'F');
    $pdf->SetY($pdf->GetY() + 3);
    $pdf->SetX(16);
    $pdf->champ('Étudiant(e)', mb_strtoupper($e['nom']) . ' ' . $e['prenom']);
    $pdf->SetX(16);
    $pdf->champ('Matricule', $e['matricule']);
    $pdf->SetX(16);
    $pdf->champ('Filière', $e['filiere_code'] . ' — ' . $e['filiere_nom']);
    $pdf->SetX(16);
    $pdf->champ('Niveau', $e['niveau']);
    $pdf->Ln(8);

    // Tableau des notes
    $cols = [['Code', 22, 'L'], ['Intitulé du cours', 70, 'L'], ['Crédits', 18, 'C'], ['CC', 16, 'C'], ['Examen', 18, 'C'], ['Moyenne', 20, 'C'], ['Résultat', 22, 'C']];
    $pdf->SetFillColor(29, 63, 156);
    $pdf->SetTextColor(255, 255, 255);
    $pdf->SetFont('Helvetica', 'B', 9);
    foreach ($cols as [$lib, $w]) $pdf->C($w, 8, $lib, 1, 0, 'C', true);
    $pdf->Ln();
    $pdf->SetFont('Helvetica', '', 9);
    $pdf->SetTextColor(15, 23, 42);
    $zebra = false;
    foreach ($d['lignes'] as $l) {
        $pdf->SetFillColor($zebra ? 246 : 255, $zebra ? 248 : 255, $zebra ? 253 : 255);
        $zebra = !$zebra;
        $m = $l['moyenne'];
        $res = $m === null ? '—' : ($m >= NOTE_PASSAGE ? 'Validé' : 'Non validé');
        $vals = [$l['code'], $l['intitule'], $l['credits'], $l['note_cc'] !== null ? nombre_fr($l['note_cc']) : '—',
                 $l['note_examen'] !== null ? nombre_fr($l['note_examen']) : '—', $m !== null ? nombre_fr($m) : '—', $res];
        foreach ($cols as $i => [$lib, $w, $al]) {
            $pdf->SetFont('Helvetica', $i === 5 ? 'B' : '', 9);
            $pdf->C($w, 7.5, mb_strimwidth((string)$vals[$i], 0, $i === 1 ? 42 : 20, '…'), 1, 0, $al, true);
        }
        $pdf->Ln();
    }
    if (!$d['lignes']) {
        $pdf->SetFont('Helvetica', 'I', 9);
        $pdf->C(186, 9, 'Aucun cours défini pour ce semestre.', 1, 1, 'C');
    }

    // Synthèse
    $pdf->Ln(6);
    $pdf->SetFillColor(243, 246, 252);
    $pdf->Rect(12, $pdf->GetY(), 186, 36, 'F');
    $pdf->SetY($pdf->GetY() + 3);
    $pdf->SetX(16);
    $pdf->champ('Moyenne du semestre', $d['moyenne'] !== null ? nombre_fr($d['moyenne']) . ' / 20' : 'non calculée', 52);
    $pdf->SetX(16);
    $pdf->champ('Crédits validés', $d['credits_valides'] . ' / ' . $d['credits_total'], 52);
    $pdf->SetX(16);
    $pdf->champ('Mention', $d['mention'], 52);
    $pdf->SetX(16);
    $pdf->champ('Rang', $d['rang'] !== null ? $d['rang'] . ' / ' . $d['effectif'] : '—', 52);
    $pdf->SetX(16);
    $pdf->champ('Décision', $d['decision'], 52);

    $pdf->Ln(12);
    $pdf->SetFont('Helvetica', '', 10);
    $pdf->C(0, 6, 'Fait à ' . param('ville', 'Calavi') . ', le ' . date('d/m/Y'), 0, 1, 'R');
    $pdf->bloc_signature(param('de_fonction', 'Directeur des Études'), param('de_nom', ''), 'signature_de');
    $pdf->SetFont('Helvetica', 'I', 8);
    $pdf->SetTextColor(120, 130, 150);
    $pdf->Ln(8);
    $pdf->MultiCell(0, 4, $pdf->t('Moyenne du cours = contrôle continu × ' . (int)(POIDS_CC * 100) . ' % + examen × ' . (int)(POIDS_EXAMEN * 100) . ' %. Moyenne du semestre pondérée par les crédits ; un cours est validé à partir de ' . NOTE_PASSAGE . '/20.'));
}

// ============================================================
//  3. Fiche de présence
// ============================================================
function pdf_fiche_presence(array $cours, string $date, array $lignes): UniPDF
{
    $pdf = pdf_nouveau();
    $pdf->AddPage();
    $pdf->titre('FICHE DE PRÉSENCE', 17);
    $pdf->champ('Cours', $cours['code'] . ' — ' . $cours['intitule']);
    $pdf->champ('Classe', $cours['filiere_code'] . ' ' . $cours['niveau'] . ' (' . $cours['semestre'] . ')');
    $pdf->champ('Enseignant', $cours['ens_nom'] ? $cours['ens_prenom'] . ' ' . mb_strtoupper($cours['ens_nom']) : 'Non attribué');
    $pdf->champ('Date de la séance', date_fr($date));
    $pdf->Ln(5);

    $cols = [['N°', 10, 'C'], ['Matricule', 30, 'L'], ['Nom et prénoms', 72, 'L'], ['Statut', 24, 'C'], ['Signature', 50, 'C']];
    $pdf->SetFillColor(29, 63, 156);
    $pdf->SetTextColor(255, 255, 255);
    $pdf->SetFont('Helvetica', 'B', 9);
    foreach ($cols as [$lib, $w]) $pdf->C($w, 8, $lib, 1, 0, 'C', true);
    $pdf->Ln();
    $pdf->SetTextColor(15, 23, 42);
    $n = 0;
    foreach ($lignes as $l) {
        $n++;
        $pdf->SetFont('Helvetica', '', 9);
        $pdf->C(10, 9, (string)$n, 1, 0, 'C');
        $pdf->C(30, 9, $l['matricule'], 1, 0);
        $pdf->C(72, 9, mb_strimwidth(mb_strtoupper($l['nom']) . ' ' . $l['prenom'], 0, 40, '…'), 1, 0);
        $pdf->C(24, 9, $l['statut'] ? STATUTS_PRESENCE[$l['statut']] : '', 1, 0, 'C');
        $pdf->C(50, 9, '', 1, 1);
    }
    if (!$lignes) {
        $pdf->C(186, 9, 'Aucun étudiant dans cette classe.', 1, 1, 'C');
    }
    $pdf->Ln(10);
    $pdf->SetFont('Helvetica', 'B', 10);
    $pdf->C(93, 6, 'Signature de l\'enseignant', 0, 0, 'L');
    $pdf->C(93, 6, 'Visa de ' . param('de_fonction', 'l\'administration'), 0, 1, 'R');
    return $pdf;
}

// ============================================================
//  4. Reçu de paiement (format A5 paysage)
// ============================================================
function pdf_recu(array $p, array $situation): UniPDF
{
    $pdf = pdf_nouveau('L', 'A5');
    $pdf->AddPage();
    $pdf->titre('REÇU DE PAIEMENT N° ' . $p['reference'], 15);
    $pdf->champ('Reçu de', mb_strtoupper($p['nom']) . ' ' . $p['prenom'], 38);
    $pdf->champ('Matricule', $p['matricule'], 38);
    $pdf->champ('Classe', $p['filiere_code'] . ' ' . $p['niveau'], 38);
    $pdf->champ('Motif', $p['motif'], 38);
    $pdf->champ('Mode de paiement', $p['mode'], 38);
    $pdf->champ('Date', date_fr($p['date_paiement']), 38);
    $pdf->Ln(2);
    $pdf->SetFillColor(243, 246, 252);
    $pdf->SetFont('Helvetica', 'B', 15);
    $pdf->SetTextColor(29, 63, 156);
    $pdf->C(0, 13, 'Montant reçu : ' . fcfa($p['montant']), 0, 1, 'C', true);
    $pdf->Ln(3);
    $pdf->SetFont('Helvetica', '', 9);
    $pdf->SetTextColor(80, 90, 110);
    $pdf->C(0, 5, 'Frais de scolarité : ' . fcfa($situation['du']) . '   |   Total payé : ' . fcfa($situation['paye']) . '   |   Reste à payer : ' . fcfa($situation['reste']), 0, 1, 'C');
    $pdf->Ln(2);
    if (!empty($p['annule_le'])) {
        $pdf->SetFont('Helvetica', 'B', 12); $pdf->SetTextColor(200, 30, 30);
        $pdf->C(0, 7, 'REÇU ANNULÉ le ' . date_fr(substr($p['annule_le'], 0, 10)) . ' - sans valeur', 0, 1, 'C');
    }
    if (!empty($p['code_verification'])) {
        $pdf->SetFont('Helvetica', '', 8); $pdf->SetTextColor(80, 90, 110);
        $pdf->C(0, 4, 'Code de vérification : ' . $p['code_verification'] . '  -  à contrôler sur ' . rtrim(adresse_publique_site(), '/') . '/site/verifier.php', 0, 1, 'C');
    }
    $pdf->SetTextColor(15, 23, 42);
    $pdf->SetAutoPageBreak(false);
    $pdf->SetY($pdf->GetY() - 1);
    if (param('signataire_recu') === 'directeur') $pdf->bloc_signature(param('directeur_fonction', 'Le Directeur'), param('directeur', ''), 'signature_directeur');
    else $pdf->bloc_signature(param('secretariat_fonction', 'Le Secrétariat'), param('secretariat_nom', ''), 'signature_secretariat');
    return $pdf;
}

/** Adresse publique du site (paramètre « url_publique », sinon déduite de la requête). */
function adresse_publique_site(): string
{
    $u = trim((string)param('url_publique'));
    if ($u !== '') return $u;
    $h = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    if (!preg_match('/^[a-z0-9.\-]+(:\d{1,5})?$/i', $h)) $h = 'localhost';
    $base = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/\\');
    return (est_https() ? 'https' : 'http') . '://' . $h . $base;
}

/** Raccourcit un texte pour qu'il tienne dans une largeur donnée (mm). */
function pdf_tronquer(UniPDF $pdf, string $texte, float $largeur): string
{
    if ($pdf->GetStringWidth($pdf->t($texte)) <= $largeur) return $texte;
    while ($texte !== '' && $pdf->GetStringWidth($pdf->t($texte . '…')) > $largeur) $texte = mb_substr($texte, 0, -1);
    return rtrim($texte) . '…';
}

/**
 * Emploi du temps en PDF (paysage) : une colonne par jour, une ligne par créneau horaire.
 * $seances : lignes avec jour, heure_debut, heure_fin, salle, code, intitule (+ ens_nom/ens_prenom ou filiere_code/niveau).
 */
function pdf_emploi(string $titre, string $sous_titre, array $seances): UniPDF
{
    $pdf = pdf_nouveau('L', 'A4');
    $pdf->AddPage();
    $pdf->titre($titre, 16);
    $pdf->SetFont('Helvetica', '', 10);
    $pdf->SetTextColor(90, 100, 120);
    $pdf->SetY($pdf->GetY() - 3);
    $pdf->C(0, 6, $sous_titre, 0, 1, 'C');
    $pdf->Ln(2);
    if (!$seances) {
        $pdf->SetFont('Helvetica', '', 12);
        $pdf->C(0, 10, 'Aucune séance programmée pour le moment.', 0, 1, 'C');
        return $pdf;
    }
    $creneaux = [];
    foreach ($seances as $s) $creneaux[substr($s['heure_debut'], 0, 5) . '|' . substr($s['heure_fin'], 0, 5)] = true;
    $creneaux = array_keys($creneaux);
    sort($creneaux);
    $jours = array_values(array_filter(JOURS, function ($j) use ($seances) { foreach ($seances as $s) if ($s['jour'] === $j) return true; return false; }));
    $wl = 26;                                             // colonne des horaires
    $wc = ($pdf->GetPageWidth() - 24 - $wl) / count($jours);
    $h = 24;
    $entete = function () use ($pdf, $jours, $wl, $wc) {
        $pdf->SetFillColor(29, 63, 156); $pdf->SetTextColor(255, 255, 255); $pdf->SetDrawColor(200, 208, 225);
        $pdf->SetFont('Helvetica', 'B', 10);
        $pdf->C($wl, 8, 'Horaire', 1, 0, 'C', true);
        foreach ($jours as $j) $pdf->C($wc, 8, $j, 1, 0, 'C', true);
        $pdf->Ln();
    };
    $entete();
    foreach ($creneaux as $cr) {
        if ($pdf->GetY() + $h > $pdf->GetPageHeight() - 18) { $pdf->AddPage(); $entete(); }
        [$d, $f] = explode('|', $cr);
        $y = $pdf->GetY();
        $pdf->SetFillColor(243, 246, 252); $pdf->SetTextColor(29, 63, 156); $pdf->SetFont('Helvetica', 'B', 9.5);
        $pdf->SetXY(12, $y); $pdf->C($wl, $h, '', 1, 0, 'C', true);
        $pdf->SetXY(12, $y + $h / 2 - 5); $pdf->C($wl, 5, $d, 0, 0, 'C');
        $pdf->SetXY(12, $y + $h / 2); $pdf->C($wl, 5, $f, 0, 0, 'C');
        $x = 12 + $wl;
        foreach ($jours as $j) {
            $pdf->SetXY($x, $y); $pdf->C($wc, $h, '', 1, 0, '', false);
            foreach ($seances as $s) {
                if ($s['jour'] !== $j || substr($s['heure_debut'], 0, 5) . '|' . substr($s['heure_fin'], 0, 5) !== $cr) continue;
                $pdf->SetFillColor(255, 247, 230); $pdf->Rect($x + 0.4, $y + 0.4, $wc - 0.8, $h - 0.8, 'F');
                $pdf->SetTextColor(29, 63, 156); $pdf->SetFont('Helvetica', 'B', 9);
                $pdf->SetXY($x + 1, $y + 1.5); $pdf->C($wc - 2, 4.5, pdf_tronquer($pdf, $s['code'] . (isset($s['filiere_code']) ? ' · ' . $s['filiere_code'] . ' ' . $s['niveau'] : ''), $wc - 2), 0, 0, 'L');
                $pdf->SetTextColor(15, 23, 42); $pdf->SetFont('Helvetica', '', 8);
                $pdf->SetXY($x + 1, $y + 6.5); $pdf->C($wc - 2, 4, pdf_tronquer($pdf, $s['intitule'], $wc - 2), 0, 0, 'L');
                $pdf->SetTextColor(90, 100, 120);
                $pdf->SetXY($x + 1, $y + 11); $pdf->C($wc - 2, 4, pdf_tronquer($pdf, 'Salle : ' . ($s['salle'] ?: '—'), $wc - 2), 0, 0, 'L');
                if (!empty($s['ens_nom'])) { $pdf->SetXY($x + 1, $y + 15.5); $pdf->C($wc - 2, 4, pdf_tronquer($pdf, $s['ens_prenom'] . ' ' . mb_strtoupper($s['ens_nom']), $wc - 2), 0, 0, 'L'); }
                break;
            }
            $x += $wc;
        }
        $pdf->SetXY(12, $y + $h);
    }
    // Validation : signature et cachet du Directeur des Études
    $pdf->Ln(4);
    if ($pdf->GetY() > $pdf->GetPageHeight() - 46) $pdf->AddPage();
    $pdf->SetFont('Helvetica', '', 9); $pdf->SetTextColor(90, 100, 120);
    $pdf->C(0, 5, 'Emploi du temps validé le ' . date_fr(date('Y-m-d')), 0, 1, 'R');
    $pdf->SetTextColor(15, 23, 42);
    $pdf->bloc_signature(param('de_fonction', 'Directeur des Études'), param('de_nom', ''), 'signature_de');
    return $pdf;
}

/** Prospectus de l'université (généré depuis la base : filières, frais, tranches, conditions, moyens de paiement). */
function pdf_prospectus(PDO $pdo): UniPDF
{
    $pdf = pdf_nouveau('P', 'A4');
    $pdf->AddPage();
    $pdf->titre('PROSPECTUS ' . param('annee_academique'), 20);
    $pdf->SetFont('Helvetica', '', 11);
    $pdf->SetTextColor(70, 80, 100);
    $pdf->C(0, 6, param('slogan'), 0, 1, 'C');
    $pdf->Ln(4);
    $intro = trim(param('prospectus_intro')) !== '' ? param('prospectus_intro') : param('a_propos');
    if (trim($intro) !== '') {
        $pdf->SetFont('Helvetica', 'B', 13); $pdf->SetTextColor(29, 63, 156); $pdf->C(0, 8, 'Présentation', 0, 1);
        $pdf->SetFont('Helvetica', '', 10.5); $pdf->SetTextColor(15, 23, 42);
        $pdf->MultiCell(0, 5.6, $pdf->t($intro)); $pdf->Ln(3);
    }
    $pdf->SetFont('Helvetica', 'B', 13); $pdf->SetTextColor(29, 63, 156); $pdf->C(0, 9, 'Nos filières et frais de scolarité', 0, 1);
    $fils = $pdo->query('SELECT id, code, nom, description, frais_scolarite FROM filieres ORDER BY code')->fetchAll();
    foreach ($fils as $f) {
        if ($pdf->GetY() > 235) $pdf->AddPage();
        $pdf->SetFillColor(243, 246, 252); $pdf->SetFont('Helvetica', 'B', 11); $pdf->SetTextColor(15, 23, 42);
        $pdf->C(0, 8, $f['nom'] . ' (' . $f['code'] . ')', 0, 1, 'L', true);
        if ($f['description']) { $pdf->SetFont('Helvetica', '', 9.5); $pdf->SetTextColor(70, 80, 100); $pdf->MultiCell(0, 5, $pdf->t($f['description'])); }
        $pdf->SetFont('Helvetica', 'B', 10); $pdf->SetTextColor(29, 63, 156);
        $pdf->C(0, 6.5, 'Frais annuels : ' . fcfa($f['frais_scolarite']), 0, 1);
        $tr = tranches_filiere($pdo, (int)$f['id']);
        if ($tr) {
            $pdf->SetFont('Helvetica', '', 9.5); $pdf->SetTextColor(15, 23, 42);
            foreach ($tr as $t) $pdf->C(0, 5, '   - ' . $t['libelle'] . ' : ' . fcfa($t['montant']) . ($t['date_limite'] ? ' (avant le ' . date_fr($t['date_limite']) . ')' : ''), 0, 1);
        }
        $pdf->Ln(3);
    }
    if (trim(param('prospectus_conditions')) !== '') {
        if ($pdf->GetY() > 230) $pdf->AddPage();
        $pdf->SetFont('Helvetica', 'B', 13); $pdf->SetTextColor(29, 63, 156); $pdf->C(0, 9, 'Conditions d\'admission et pièces à fournir', 0, 1);
        $pdf->SetFont('Helvetica', '', 10.5); $pdf->SetTextColor(15, 23, 42);
        $pdf->MultiCell(0, 5.6, $pdf->t(param('prospectus_conditions'))); $pdf->Ln(3);
    }
    $moyens = moyens_paiement_actifs($pdo);
    if ($moyens) {
        if ($pdf->GetY() > 225) $pdf->AddPage();
        $pdf->SetFont('Helvetica', 'B', 13); $pdf->SetTextColor(29, 63, 156); $pdf->C(0, 9, 'Où payer ?', 0, 1);
        $pdf->SetFont('Helvetica', '', 10); $pdf->SetTextColor(15, 23, 42);
        foreach ($moyens as $m) {
            $pdf->C(0, 5.5, '- ' . ($m['libelle']) . ($m['titulaire'] ? ' (' . $m['titulaire'] . ')' : '') . ' : ' . $m['numero'], 0, 1);
        }
        $pdf->SetFont('Helvetica', '', 9); $pdf->SetTextColor(90, 100, 120);
        $pdf->MultiCell(0, 4.8, $pdf->t('Après un paiement, déclare-le dans ton espace étudiant avec la capture du SMS ou du bordereau : le secrétariat le vérifie et te délivre un reçu.'));
        $pdf->Ln(2);
    }
    $pdf->SetFont('Helvetica', 'B', 11); $pdf->SetTextColor(29, 63, 156); $pdf->C(0, 8, 'Contact', 0, 1);
    $pdf->SetFont('Helvetica', '', 10); $pdf->SetTextColor(15, 23, 42);
    $pdf->C(0, 5.5, param('adresse') . '  |  Tél : ' . param('telephone') . '  |  ' . param('email_contact'), 0, 1);
    return $pdf;
}
