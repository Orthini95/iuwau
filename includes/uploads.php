<?php
/**
 * uploads.php — Envoi de fichiers SÉCURISÉ (photos, signatures, galerie, pièces justificatives).
 *
 * Règles de sécurité (comme sur un site professionnel) :
 *  1. on ne fait JAMAIS confiance au nom ni au type envoyés par le navigateur ;
 *  2. le vrai type est lu dans le contenu du fichier (finfo) et doit être une image autorisée ;
 *  3. les images sont RE-DESSINÉES avec GD : cela supprime tout code caché et les métadonnées (GPS...) ;
 *  4. le nom est remplacé par un nom aléatoire ; l'extension est imposée par nous ;
 *  5. les pièces justificatives vont dans storage/ (inaccessible depuis le navigateur) ;
 *  6. dans uploads/, un .htaccess interdit l'exécution de tout script PHP.
 */

const RACINE_APP = __DIR__ . '/..';
// Formats d'image acceptés : n'importe quelle image lisible (JPG, PNG, WebP, GIF, BMP, AVIF…).
// Avec GD (recommandé) l'image est RE-DESSINÉE en JPG/PNG. Sans GD, seuls ces formats sont gardés tels quels :
const IMAGES_AUTORISEES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];

/**
 * Où range-t-on les fichiers ?
 *  - sur un hébergement classique (XAMPP, cPanel…) : dans les dossiers uploads/ et storage/ ;
 *  - sur Vercel (disque en lecture seule) : DANS LA BASE DE DONNÉES (table « fichiers »).
 * Automatique, ou forcé avec IUWAU_FICHIERS_DB=1 (base) / 0 (disque).
 */
function fichiers_en_base(): bool
{
    static $v = null;
    if ($v !== null) return $v;
    $env = getenv('IUWAU_FICHIERS_DB');
    if ($env !== false && $env !== '') return $v = in_array(strtolower($env), ['1', 'true', 'on', 'oui'], true);
    foreach (['uploads', 'storage'] as $d) {
        $abs = RACINE_APP . '/' . $d;
        if ((!is_dir($abs) && !@mkdir($abs, 0755, true)) || !is_writable($abs)) return $v = true;
    }
    return $v = false;
}

/** Garde-fou : un chemin virtuel doit avoir exactement la forme générée par nous. */
function fichier_chemin_valide(string $rel): bool
{
    return (bool)preg_match('#^(uploads/[a-z]+|storage/(pieces|preuves|messages|fil|documents))/[a-f0-9]{32}(_t)?\.(jpg|png|webp|gif|pdf|docx)$#', $rel);
}

/** Enregistre des octets (disque ou base). $rel = chemin virtuel, ex. uploads/photos/ab12….jpg */
function fichier_ecrire(string $rel, string $octets, string $mime): void
{
    if (!fichier_chemin_valide($rel)) throw new RuntimeException('Nom de fichier invalide.');
    if (fichiers_en_base()) {
        try {
            db()->prepare('REPLACE INTO fichiers (chemin, mime, donnees, cree) VALUES (?, ?, UNHEX(?), ?)')
                ->execute([$rel, $mime, bin2hex($octets), time()]);
        } catch (PDOException $e) {
            throw new RuntimeException('Impossible d\'enregistrer le fichier (la table « fichiers » existe-t-elle ? voir base_de_donnees/03_fichiers.sql).');
        }
        return;
    }
    $abs = upload_dossier(dirname($rel)) . '/' . basename($rel);
    if (file_put_contents($abs, $octets) === false) throw new RuntimeException('Impossible d\'enregistrer le fichier.');
    @chmod($abs, 0644);
}

/** Relit les octets d'un fichier (ou null s'il n'existe pas). */
function fichier_lire(string $rel): ?string
{
    if (!fichier_chemin_valide($rel)) return null;
    if (fichiers_en_base()) {
        $st = db()->prepare('SELECT donnees FROM fichiers WHERE chemin = ?');
        $st->execute([$rel]);
        $d = $st->fetchColumn();
        return is_string($d) ? $d : null;
    }
    $abs = RACINE_APP . '/' . $rel;
    return is_file($abs) ? (string)file_get_contents($abs) : null;
}

/** Type MIME d'après l'extension d'un fichier d'envoi. */
function fichier_mime_ext(string $nom): string
{
    return match (strtolower(pathinfo($nom, PATHINFO_EXTENSION))) {
        'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif', 'pdf' => 'application/pdf', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', default => 'image/jpeg',
    };
}

/** Compatibilité : l'envoi de fichiers marche toujours (disque ou base). */
function uploads_disponibles(): bool { return true; }

/** Un fichier a-t-il été choisi dans ce champ ?  */
function upload_present(string $champ): bool
{
    return isset($_FILES[$champ]) && is_array($_FILES[$champ]) && ($_FILES[$champ]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
}

/** Vérifie l'envoi (erreurs PHP, taille, fichier réellement envoyé en HTTP). */
function upload_verifier(string $champ, int $max_octets): array
{
    $f = $_FILES[$champ] ?? null;
    if (!$f || !is_array($f) || is_array($f['error'] ?? null)) throw new RuntimeException('Fichier invalide.');
    $messages = [
        UPLOAD_ERR_INI_SIZE => 'Le fichier est trop gros.', UPLOAD_ERR_FORM_SIZE => 'Le fichier est trop gros.',
        UPLOAD_ERR_PARTIAL => 'Envoi interrompu : réessaie.', UPLOAD_ERR_NO_TMP_DIR => 'Dossier temporaire manquant sur le serveur.',
        UPLOAD_ERR_CANT_WRITE => 'Impossible d\'enregistrer le fichier sur le serveur.',
    ];
    if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException($messages[$f['error']] ?? 'Erreur pendant l\'envoi du fichier.');
    if ($f['size'] > $max_octets) throw new RuntimeException('Le fichier dépasse ' . round($max_octets / 1048576, 1) . ' Mo.');
    if (!is_uploaded_file($f['tmp_name'])) throw new RuntimeException('Fichier invalide.');
    return $f;
}

function upload_mime(string $tmp): string
{
    $fi = new finfo(FILEINFO_MIME_TYPE);
    return (string)$fi->file($tmp);
}

function upload_nom(): string
{
    return bin2hex(random_bytes(16));
}

/** Type MIME réel d'un fichier image et ses dimensions (lève une erreur si ce n'est pas une image). */
function upload_info_image(string $tmp): array
{
    $dim = @getimagesize($tmp);
    if (!$dim || $dim[0] < 1 || $dim[1] < 1) {
        throw new RuntimeException('Ce fichier n\'est pas une image lisible. Envoie une photo (JPG, PNG, WebP, GIF…) ou, pour une pièce, un PDF. Les photos HEIC d\'iPhone doivent d\'abord être converties en JPG.');
    }
    if ($dim[0] * $dim[1] > 40_000_000) throw new RuntimeException('Image trop grande (dimensions).');
    return [(string)$dim['mime'], $dim[0], $dim[1]];
}

/** Ouvre une image avec GD, quel que soit son format (JPG, PNG, WebP, GIF, BMP, AVIF… selon GD). */
function upload_ouvrir_image(string $tmp, string $mime = ''): GdImage
{
    [$mime] = upload_info_image($tmp);
    $img = @imagecreatefromstring((string)file_get_contents($tmp));
    if (!$img) throw new RuntimeException('Format d\'image non pris en charge par le serveur. Réessaie avec un JPG ou un PNG.');
    // Redresse les photos de téléphone (orientation EXIF)
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $ex = @exif_read_data($tmp);
        $o = (int)($ex['Orientation'] ?? 1);
        $angle = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
        if ($angle) $img = imagerotate($img, $angle, 0) ?: $img;
    }
    return $img;
}

/** Sans GD : garde l'image telle quelle (si JPG, PNG, WebP ou GIF) et retourne [octets, extension, mime]. */
function upload_image_brute(string $tmp): array
{
    [$mime] = upload_info_image($tmp);
    if (!isset(IMAGES_AUTORISEES[$mime])) {
        throw new RuntimeException('Ce format d\'image n\'est pas accepté ici : envoie un JPG, un PNG, un WebP ou un GIF.');
    }
    return [(string)file_get_contents($tmp), IMAGES_AUTORISEES[$mime], $mime];
}

/** Réduit une image pour qu'elle tienne dans $max pixels de large/haut. */
function upload_reduire(GdImage $img, int $max): GdImage
{
    $w = imagesx($img); $h = imagesy($img);
    if ($w <= $max && $h <= $max) return $img;
    $r = min($max / $w, $max / $h);
    return imagescale($img, max(1, (int)round($w * $r)), max(1, (int)round($h * $r)), IMG_BICUBIC) ?: $img;
}

/** Encode une image GD en octets (JPEG, ou PNG pour garder la transparence). */
function upload_octets(GdImage $img, bool $png): string
{
    ob_start();
    if ($png) { imagesavealpha($img, true); $ok = imagepng($img, null, 6); }
    else      { $ok = imagejpeg($img, null, 84); }
    $o = (string)ob_get_clean();
    if (!$ok || $o === '') throw new RuntimeException('Impossible d\'enregistrer l\'image.');
    return $o;
}

function upload_dossier(string $relatif): string
{
    $abs = RACINE_APP . '/' . $relatif;
    if (!is_dir($abs) && !@mkdir($abs, 0755, true)) throw new RuntimeException('Dossier d\'envoi introuvable : ' . $relatif);
    return $abs;
}

/**
 * Photo d'identité / de profil : recadrée en carré, 480 px, JPEG (n'importe quel format d'image est accepté).
 * Retourne le chemin virtuel (ex. uploads/photos/ab12….jpg).
 */
function enregistrer_photo(string $champ, string $sous_dossier = 'photos', int $cote = 480): string
{
    $f = upload_verifier($champ, 4 * 1048576);
    $nom = upload_nom();
    if (!extension_loaded('gd')) {   // sans GD : on garde l'image déjà contrôlée telle quelle
        [$octets, $ext, $mime] = upload_image_brute($f['tmp_name']);
        $rel = "uploads/$sous_dossier/$nom.$ext";
        fichier_ecrire($rel, $octets, $mime);
        return $rel;
    }
    $rel = "uploads/$sous_dossier/$nom.jpg";
    $img = upload_ouvrir_image($f['tmp_name']);
    $w = imagesx($img); $h = imagesy($img); $c = min($w, $h);
    $carre = imagecrop($img, ['x' => (int)(($w - $c) / 2), 'y' => (int)(($h - $c) / 2), 'width' => $c, 'height' => $c]) ?: $img;
    $carre = upload_reduire($carre, $cote);
    fichier_ecrire($rel, upload_octets($carre, false), 'image/jpeg');
    return $rel;
}

/**
 * Image libre (galerie, couverture d'écrit, logo, signature, cachet).
 * $png = true : on garde la transparence (signatures, cachet, logo).
 * Retourne [chemin, miniature] (miniature = '' si non demandée).
 */
function enregistrer_image(string $champ, string $sous_dossier, int $max_px = 1600, bool $png = false, bool $miniature = false): array
{
    $f = upload_verifier($champ, 6 * 1048576);
    $nom = upload_nom();
    if (!extension_loaded('gd')) {
        if ($png || $miniature) throw new RuntimeException('Active l\'extension GD de PHP (php.ini : extension=gd) pour envoyer ce type d\'image.');
        [$octets, $ext, $mime] = upload_image_brute($f['tmp_name']);   // sans GD : image gardée telle quelle, sans miniature
        $rel = "uploads/$sous_dossier/$nom.$ext";
        fichier_ecrire($rel, $octets, $mime);
        return [$rel, ''];
    }
    $img = upload_reduire(upload_ouvrir_image($f['tmp_name']), $max_px);
    $ext = $png ? 'png' : 'jpg';
    $type = $png ? 'image/png' : 'image/jpeg';
    $rel = "uploads/$sous_dossier/$nom.$ext";
    fichier_ecrire($rel, upload_octets($img, $png), $type);
    $mini = '';
    if ($miniature) {
        $m = imagescale($img, 520, -1, IMG_BICUBIC) ?: $img;
        $mini = "uploads/$sous_dossier/{$nom}_t.$ext";
        fichier_ecrire($mini, upload_octets($m, $png), $type);
    }
    return [$rel, $mini];
}

/**
 * Stocke une pièce (justificative ou preuve de paiement) : PDF ou n'importe quelle image
 * (ré-encodée en JPG avec GD). Retourne l'extension utilisée ; le fichier est rangé sous $dossier_virtuel/$nom.<ext>.
 */
function enregistrer_document(string $champ, string $dossier_virtuel, string $nom, string $msg_format): string
{
    $f = upload_verifier($champ, 4 * 1048576);
    $debut = (string)file_get_contents($f['tmp_name'], false, null, 0, 5);
    if ($debut === '%PDF-') {
        fichier_ecrire("$dossier_virtuel/$nom.pdf", (string)file_get_contents($f['tmp_name']), 'application/pdf');
        return 'pdf';
    }
    if (!extension_loaded('gd')) {
        [$octets, $ext, $mime] = upload_image_brute($f['tmp_name']);
        fichier_ecrire("$dossier_virtuel/$nom.$ext", $octets, $mime);
        return $ext;
    }
    $img = upload_reduire(upload_ouvrir_image($f['tmp_name']), 1800);
    fichier_ecrire("$dossier_virtuel/$nom.jpg", upload_octets($img, false), 'image/jpeg');
    return 'jpg';
}

/**
 * Pièce justificative (CNI, acte de naissance, relevé du bac, diplôme) : JPG, PNG ou PDF.
 * JAMAIS accessible directement : on la lit via fichier.php (admin ou propriétaire).
 */
function enregistrer_piece(string $champ): string
{
    $nom = upload_nom();
    $ext = enregistrer_document($champ, 'storage/pieces', $nom, 'Pièce justificative : envoie un PDF, un JPG ou un PNG.');
    return "storage/pieces/$nom.$ext";
}

/** Supprime un fichier d'envoi (disque ou base), uniquement avec un nom généré par nous. */
function supprimer_fichier(?string $chemin): void
{
    if (!$chemin || !fichier_chemin_valide($chemin)) return;
    if (fichiers_en_base()) {
        try { db()->prepare('DELETE FROM fichiers WHERE chemin = ?')->execute([$chemin]); } catch (PDOException $e) {}
        return;
    }
    @unlink(RACINE_APP . '/' . $chemin);
}
