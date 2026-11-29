<?php
/**
 * pointage.php — Pointage de présence par QR code de salle + code PIN (sans JavaScript).
 *
 * Principe (simple) :
 *  - Chaque SALLE a un QR code FIXE, imprimé et collé sur sa porte (il ne change jamais, rien à refaire chaque jour).
 *  - Le professeur ouvre une séance dans sa salle : le site lui affiche un code à 4 chiffres, qu'il annonce en classe.
 *  - L'étudiant scanne le QR de la porte, se connecte, tape le code du jour : son heure d'arrivée est enregistrée.
 *
 * Anti-fraude (une photo du QR ne suffit pas) :
 *  1. le code PIN change à chaque séance et n'est visible que sur l'écran du professeur ;
 *  2. le professeur peut le CHANGER en cours de séance (les copains absents qui l'ont reçu sont bloqués) ;
 *  3. facultatif : réseau du campus obligatoire (Paramètres → « réseaux autorisés ») ;
 *  4. essais limités (5 mauvais codes = blocage 10 minutes) ;
 *  5. le professeur voit la liste en direct, peut annuler un pointage suspect ou marquer à la main (mode « manuel »).
 */
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/lib/qr/phpqrcode.php';

/** Adresse publique du site (utilisable depuis un téléphone). */
function adresse_publique(): string
{
    $p = trim((string)param('url_publique'));
    if ($p !== '') return rtrim($p, '/');
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $hote = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    if (!preg_match('/^[a-z0-9.\-]+(:\d{1,5})?$/i', $hote)) $hote = 'localhost';   // en-tête Host falsifié : on l'ignore
    return ($https ? 'https' : 'http') . '://' . $hote . BASE_URL;
}

function adresse_est_locale(string $a): bool
{
    return (bool)preg_match('#^https?://(localhost|127\.|\[?::1)#i', $a);
}

/** Dessine un texte en QR code (SVG, aucune image à héberger). */
function qr_svg(string $texte): string
{
    ob_start();
    $lignes = QRencode::factory(QR_ECLEVEL_M, 1, 0)->encode($texte);
    ob_end_clean();
    $n = count($lignes);
    $m = 2; $t = $n + 2 * $m;
    $d = '';
    foreach ($lignes as $y => $l) {
        for ($x = 0, $len = strlen($l); $x < $len; $x++) {
            if ($l[$x] === '1') {
                $run = $x;
                while ($x + 1 < $len && $l[$x + 1] === '1') $x++;
                $d .= 'M' . ($run + $m) . ' ' . ($y + $m) . 'h' . ($x - $run + 1) . 'v1h-' . ($x - $run + 1) . 'z';
            }
        }
    }
    return '<svg class="qr-svg" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $t . ' ' . $t . '" role="img" aria-label="QR code de la salle" shape-rendering="crispEdges"><rect width="' . $t . '" height="' . $t . '" fill="#fff"/><path d="' . $d . '" fill="#000"/></svg>';
}

// ---------- Salles ----------
function nouveau_jeton(): string { return bin2hex(random_bytes(12)); }

function lien_salle(array $salle): string
{
    return adresse_publique() . '/pointer.php?r=' . $salle['jeton'];
}

function salle_par_jeton(PDO $pdo, string $jeton): ?array
{
    if (!preg_match('/^[a-z0-9]{24}$/', $jeton)) return null;
    $st = $pdo->prepare('SELECT * FROM salles WHERE jeton = ? AND actif = 1');
    $st->execute([$jeton]);
    return $st->fetch() ?: null;
}

function salles_actives(PDO $pdo): array
{
    return $pdo->query('SELECT * FROM salles WHERE actif = 1 ORDER BY nom')->fetchAll();
}

// ---------- Sécurité ----------
/** Le téléphone est-il sur un réseau autorisé ? (vide = pas de restriction) */
function reseau_autorise(): bool
{
    $liste = array_filter(array_map('trim', explode(',', (string)param('reseaux_autorises'))));
    if (!$liste) return true;
    $ip = ip_client();
    foreach ($liste as $prefixe) if ($prefixe !== '' && str_starts_with($ip, $prefixe)) return true;
    return false;
}

function nouveau_pin(): string
{
    return str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT);
}

/** Trop de mauvais codes récents ? */
function pin_bloque(PDO $pdo, int $user_id): bool
{
    $st = $pdo->prepare("SELECT COUNT(*) FROM journal WHERE user_id = ? AND action = 'pin_faux' AND cree_le > (NOW() - INTERVAL 10 MINUTE)");
    $st->execute([$user_id]);
    return (int)$st->fetchColumn() >= 5;
}

// ---------- Séances ----------
/** Séance encore utilisable ? */
function seance_ouverte(array $s): bool
{
    $now = date('Y-m-d H:i:s');
    return (int)$s['ouverte'] === 1 && $now >= $s['ouvre_le'] && $now <= $s['ferme_le'];
}

function seance_par_id(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare('SELECT s.*, c.code AS cours_code, c.intitule AS cours_intitule, c.filiere_id, c.niveau, f.code AS filiere_code, sa.nom AS salle_nom
                         FROM seances_qr s LEFT JOIN cours c ON c.id = s.cours_id LEFT JOIN filieres f ON f.id = c.filiere_id
                         LEFT JOIN salles sa ON sa.id = s.salle_id WHERE s.id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/**
 * Séances ouvertes que l'utilisateur peut pointer (sa classe pour un étudiant, enseignants pour un professeur).
 * $salle_id : restreint à la salle dont il a scanné le QR.
 */
function seances_pointables(PDO $pdo, array $u, ?int $salle_id = null): array
{
    $now = date('Y-m-d H:i:s');
    $filtre = $salle_id ? ' AND s.salle_id = ' . (int)$salle_id : '';
    if ($u['role'] === 'etudiant') {
        $st = $pdo->prepare("SELECT s.*, c.code AS cours_code, f.code AS filiere_code, c.niveau, c.filiere_id, sa.nom AS salle_nom
            FROM seances_qr s JOIN cours c ON c.id = s.cours_id JOIN filieres f ON f.id = c.filiere_id LEFT JOIN salles sa ON sa.id = s.salle_id
            JOIN etudiants e ON e.filiere_id = c.filiere_id AND e.niveau = c.niveau
            WHERE e.user_id = ? AND s.cible = 'etudiants' AND s.ouverte = 1 AND ? BETWEEN s.ouvre_le AND s.ferme_le $filtre ORDER BY s.ouvre_le DESC");
        $st->execute([$u['id'], $now]);
    } elseif ($u['role'] === 'enseignant') {
        $st = $pdo->prepare("SELECT s.*, NULL AS cours_code, NULL AS filiere_code, NULL AS niveau, NULL AS filiere_id, sa.nom AS salle_nom FROM seances_qr s LEFT JOIN salles sa ON sa.id = s.salle_id
            WHERE s.cible = 'enseignants' AND s.ouverte = 1 AND ? BETWEEN s.ouvre_le AND s.ferme_le $filtre ORDER BY s.ouvre_le DESC");
        $st->execute([$now]);
    } else return [];
    return $st->fetchAll();
}

/** Écrit le pointage (et la fiche de présence du cours). Cœur commun au scan et au marquage manuel. */
function enregistrer_pointage(PDO $pdo, array $s, int $user_id, string $statut, string $mode, int $timestamp): void
{
    $heure = date('Y-m-d H:i:s', $timestamp);
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO pointages (seance_id, user_id, heure_arrivee, statut, mode, ip) VALUES (?,?,?,?,?,?)')
            ->execute([$s['id'], $user_id, $heure, $statut, $mode, $mode === 'qr' ? ip_client() : null]);
        if ($s['cible'] === 'etudiants' && $s['cours_id']) {
            $st = $pdo->prepare('SELECT id FROM etudiants WHERE user_id = ?');
            $st->execute([$user_id]);
            $eid = (int)$st->fetchColumn();
            $st = $pdo->prepare('SELECT id FROM fiches_presence WHERE cours_id = ? AND date_seance = ?');
            $st->execute([$s['cours_id'], $s['date_seance']]);
            $fiche = (int)$st->fetchColumn();
            if (!$fiche) {
                $pdo->prepare('INSERT INTO fiches_presence (cours_id, date_seance, cree_par) VALUES (?,?,?)')->execute([$s['cours_id'], $s['date_seance'], $s['cree_par']]);
                $fiche = (int)$pdo->lastInsertId();
            }
            $st = $pdo->prepare('SELECT id, statut FROM presences WHERE fiche_id = ? AND etudiant_id = ?');
            $st->execute([$fiche, $eid]);
            if ($p = $st->fetch()) {
                $nouveau = $p['statut'] === 'excuse' ? 'excuse' : $statut;
                $pdo->prepare('UPDATE presences SET statut = ?, heure_arrivee = ? WHERE id = ?')->execute([$nouveau, $heure, $p['id']]);
            } else {
                $pdo->prepare('INSERT INTO presences (fiche_id, etudiant_id, statut, heure_arrivee) VALUES (?,?,?,?)')->execute([$fiche, $eid, $statut, $heure]);
            }
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $ex;
    }
}

function statut_selon_retard(array $s, int $timestamp): string
{
    return $timestamp > strtotime($s['ouvre_le']) + 60 * (int)$s['tolerance_min'] ? 'retard' : 'present';
}

/**
 * Pointage par scan + PIN. Lève RuntimeException avec un message clair si impossible.
 * Retourne ['statut' => 'present'|'retard', 'heure' => 'H:i', 'libelle' => ...].
 */
function pointer(PDO $pdo, array $u, array $s, string $pin): array
{
    if (!seance_ouverte($s)) throw new RuntimeException('Cette séance de pointage est fermée ou n\'a pas encore commencé.');
    if ($s['cible'] === 'etudiants' && $u['role'] !== 'etudiant') throw new RuntimeException('Ce pointage est réservé aux étudiants de la classe.');
    if ($s['cible'] === 'enseignants' && $u['role'] !== 'enseignant') throw new RuntimeException('Ce pointage est réservé aux enseignants.');
    if (($u['statut'] ?? 'actif') !== 'actif') throw new RuntimeException('Ton compte n\'est pas encore activé.');
    if (!reseau_autorise()) throw new RuntimeException('Connecte-toi au réseau Wi-Fi de l\'université pour pointer (ou demande à ton professeur de te marquer).');
    if (pin_bloque($pdo, (int)$u['id'])) throw new RuntimeException('Trop d\'essais incorrects. Réessaie dans 10 minutes ou demande à ton professeur de te marquer.');

    $pin = preg_replace('/\D/', '', $pin);
    if (!hash_equals((string)$s['code_pin'], $pin)) {
        journaliser('pin_faux', 'séance #' . $s['id'], (int)$u['id']);
        throw new RuntimeException('Code incorrect. Demande le code du jour à ton professeur.');
    }
    if ($s['cible'] === 'etudiants') {
        $st = $pdo->prepare('SELECT filiere_id, niveau FROM etudiants WHERE user_id = ?');
        $st->execute([$u['id']]);
        $e = $st->fetch();
        if (!$e || (int)$e['filiere_id'] !== (int)$s['filiere_id'] || $e['niveau'] !== $s['niveau']) {
            throw new RuntimeException('Ce cours n\'est pas celui de ta classe (' . ($s['filiere_code'] ?? '') . ' ' . ($s['niveau'] ?? '') . ').');
        }
    }
    $deja = $pdo->prepare('SELECT heure_arrivee FROM pointages WHERE seance_id = ? AND user_id = ?');
    $deja->execute([$s['id'], $u['id']]);
    if ($h = $deja->fetchColumn()) throw new RuntimeException('Tu as déjà pointé à ' . date('H:i', strtotime($h)) . '.');

    $now = time();
    $statut = statut_selon_retard($s, $now);
    enregistrer_pointage($pdo, $s, (int)$u['id'], $statut, 'qr', $now);
    journaliser('pointage_qr', '#' . $s['id'] . ' ' . $statut, (int)$u['id']);
    return ['statut' => $statut, 'heure' => date('H:i', $now), 'libelle' => $s['libelle']];
}

/** Marquage manuel par le professeur / responsable (étudiant sans connexion, téléphone en panne…). */
function pointer_manuel(PDO $pdo, array $s, int $user_id, string $statut, array $par): void
{
    if (!in_array($statut, ['present', 'retard'], true)) $statut = 'present';
    if ($s['cible'] === 'etudiants') {
        $st = $pdo->prepare("SELECT 1 FROM etudiants e JOIN users u ON u.id = e.user_id WHERE e.user_id = ? AND e.filiere_id = ? AND e.niveau = ? AND u.statut = 'actif'");
        $st->execute([$user_id, $s['filiere_id'], $s['niveau']]);
    } else {
        $st = $pdo->prepare("SELECT 1 FROM enseignants t JOIN users u ON u.id = t.user_id WHERE t.user_id = ? AND u.statut = 'actif'");
        $st->execute([$user_id]);
    }
    if (!$st->fetchColumn()) throw new RuntimeException('Personne introuvable pour cette séance.');
    $deja = $pdo->prepare('SELECT 1 FROM pointages WHERE seance_id = ? AND user_id = ?');
    $deja->execute([$s['id'], $user_id]);
    if ($deja->fetchColumn()) throw new RuntimeException('Cette personne est déjà pointée.');
    enregistrer_pointage($pdo, $s, $user_id, $statut, 'manuel', time());
    journaliser('pointage_manuel', '#' . $s['id'] . ' user ' . $user_id . ' par ' . (int)$par['id'], (int)$par['id']);
}

/** Annule un pointage (fraude, erreur) : la personne repasse « absente » sur la fiche. */
function annuler_pointage(PDO $pdo, array $s, int $user_id, array $par): void
{
    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM pointages WHERE seance_id = ? AND user_id = ?')->execute([$s['id'], $user_id]);
        if ($s['cible'] === 'etudiants' && $s['cours_id']) {
            $pdo->prepare("UPDATE presences p JOIN fiches_presence fp ON fp.id = p.fiche_id JOIN etudiants e ON e.id = p.etudiant_id
                           SET p.statut = 'absent', p.heure_arrivee = NULL
                           WHERE fp.cours_id = ? AND fp.date_seance = ? AND e.user_id = ? AND p.statut IN ('present','retard')")
                ->execute([$s['cours_id'], $s['date_seance'], $user_id]);
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $ex;
    }
    journaliser('pointage_annule', '#' . $s['id'] . ' user ' . $user_id . ' par ' . (int)$par['id'], (int)$par['id']);
}

/** Ouvre une nouvelle séance (code PIN aléatoire) et retourne son id. */
function ouvrir_seance(PDO $pdo, int $user_id, ?array $cours, ?int $salle_id, string $cible, string $libelle): int
{
    $duree = max(10, (int)param('qr_duree_min'));
    $tol = max(0, (int)param('qr_tolerance_min'));
    $pdo->prepare('INSERT INTO seances_qr (cours_id, salle_id, cible, libelle, date_seance, ouvre_le, ferme_le, tolerance_min, code_pin, cree_par) VALUES (?,?,?,?,?,?,?,?,?,?)')
        ->execute([$cours['id'] ?? null, $salle_id, $cible, $libelle, date('Y-m-d'), date('Y-m-d H:i:s'), date('Y-m-d H:i:s', time() + 60 * $duree), $tol, nouveau_pin(), $user_id]);
    $id = (int)$pdo->lastInsertId();
    journaliser('seance_ouverte', '#' . $id . ' ' . $libelle);
    return $id;
}

require_once __DIR__ . '/pointage_pages.php';
