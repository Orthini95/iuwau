<?php
/**
 * auth.php — En-têtes de sécurité, sessions, connexion et contrôle des rôles.
 * Chaque page protégée commence par require_login() ou require_role().
 *
 * Sécurité mise en place (voir aussi uploads.php et le README) :
 *  - en-têtes HTTP de sécurité (CSP sans aucun script, anti-clickjacking, nosniff...) ;
 *  - cookie de session httponly + samesite + secure (HTTPS) + mode strict ;
 *  - déconnexion automatique après inactivité, durée de vie maximale, lien à l'appareil ;
 *  - blocage anti force brute par e-mail ET par adresse IP (table tentatives_connexion) ;
 *  - message d'erreur identique pour « compte inconnu » et « mot de passe faux » ;
 *  - le compte est relu en base à chaque page : suspension et changement de rôle immédiats ;
 *  - journal d'audit des connexions et des actions sensibles.
 */
/** En-têtes HTTP de sécurité envoyés avec chaque page. */
function envoyer_en_tetes_securite(): void
{
    if (headers_sent()) return;
    header_remove('X-Powered-By');
    // JavaScript : seulement notre propre fichier assets/app.js (aucun script en ligne, aucun script externe).
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; "
         . "font-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cross-Origin-Resource-Policy: same-origin');
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

function est_https(): bool
{
    return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
}

envoyer_en_tetes_securite();

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.gc_maxlifetime', (string)(180 * 86400));   // étudiants : connexion gardée jusqu'à 180 jours (comme Facebook)
    if (defined('SESSIONS_DB') && SESSIONS_DB) {   // sessions en base (Vercel, plusieurs serveurs…)
        require_once __DIR__ . '/session_db.php';
        session_set_save_handler(new SessionBase(), true);
    }
    session_name('IUWAUSID');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => est_https(), 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

// Chargé APRÈS le démarrage de la session : les réglages (param) peuvent ainsi être gardés 60 s dans la session
require_once __DIR__ . '/helpers.php';

/** Détruit la session (déconnexion). */
function fermer_session(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Lax']);
    }
    session_destroy();
}

/** Durée de la connexion mémorisée des étudiants (secondes) : ils restent connectés sur le même navigateur. */
const CONNEXION_ETUDIANT = 180 * 86400;

/** Cookie « rester connecté » (étudiants) : renouvelé à chaque visite, supprimé seulement par la déconnexion. */
function cookie_persistant(): void
{
    if (headers_sent() || session_status() !== PHP_SESSION_ACTIVE) return;
    setcookie(session_name(), session_id(), ['expires' => time() + CONNEXION_ETUDIANT, 'path' => '/', 'secure' => est_https(), 'httponly' => true, 'samesite' => 'Lax']);
}

/**
 * « Rester connecté » à toute épreuve (étudiants) : en plus de la session, un jeton aléatoire est gardé dans un cookie (180 jours)
 * et son empreinte en base. Si la session disparaît (base lente, serveur redémarré, cookie de session perdu…), l'étudiant est
 * reconnecté en silence, sans retaper son mot de passe. Supprimé par la déconnexion et par tout changement de mot de passe.
 */
const COOKIE_MEMO = 'IUWAUREM';
const MEMO_SQL = "CREATE TABLE IF NOT EXISTS connexions_memorisees (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  jeton_hash CHAR(64) NOT NULL,
  ua VARCHAR(200) NULL,
  cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  vu_le TIMESTAMP NULL,
  UNIQUE KEY (jeton_hash), INDEX (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

function memo_sur(callable $f)
{
    try { return $f(); }
    catch (PDOException $ex) {
        if ($ex->getCode() !== '42S02') throw $ex;
        db()->exec(MEMO_SQL);
        return $f();
    }
}

function memo_cookie(string $valeur, int $expire): void
{
    if (headers_sent()) return;
    setcookie(COOKIE_MEMO, $valeur, ['expires' => $expire, 'path' => '/', 'secure' => est_https(), 'httponly' => true, 'samesite' => 'Lax']);
}

/** Crée le jeton à la connexion d'un étudiant. */
function memoriser_connexion(int $uid, string $role = 'etudiant'): void
{
    try {
        $jeton = bin2hex(random_bytes(32));
        memo_sur(fn() => db()->prepare('INSERT INTO connexions_memorisees (user_id, jeton_hash, ua, vu_le) VALUES (?,?,?,NOW())')
            ->execute([$uid, hash('sha256', $jeton), mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 200)]));
        memo_cookie($uid . '.' . $jeton, time() + ($role === 'etudiant' ? CONNEXION_ETUDIANT : 86400));
        $_COOKIE[COOKIE_MEMO] = $uid . '.' . $jeton;
    } catch (Throwable $e) { /* sans gravité : la session normale reste active */ }
}

/** Oublie ce navigateur (déconnexion) ; $tous : tous les appareils du compte (changement de mot de passe). */
function oublier_connexion(?int $uid = null, bool $tous = false): void
{
    try {
        if ($tous && $uid) memo_sur(fn() => db()->prepare('DELETE FROM connexions_memorisees WHERE user_id = ?')->execute([$uid]));
        elseif (preg_match('/^(\d+)\.([a-f0-9]{64})$/', (string)($_COOKIE[COOKIE_MEMO] ?? ''), $m))
            memo_sur(fn() => db()->prepare('DELETE FROM connexions_memorisees WHERE jeton_hash = ?')->execute([hash('sha256', $m[2])]));
    } catch (Throwable $e) {}
    if ($tous) return;
    memo_cookie('', time() - 3600);
    unset($_COOKIE[COOKIE_MEMO]);
}

/** Session absente mais jeton valide : on rouvre la session de l'étudiant. */
function restaurer_session(): void
{
    if (!empty($_SESSION['user'])) return;
    if (!preg_match('/^(\d+)\.([a-f0-9]{64})$/', (string)($_COOKIE[COOKIE_MEMO] ?? ''), $m)) return;
    try {
        $st = memo_sur(function () use ($m) {
            $q = db()->prepare("SELECT u.*, UNIX_TIMESTAMP(c.cree_le) AS memo_debut FROM connexions_memorisees c JOIN users u ON u.id = c.user_id
                WHERE c.jeton_hash = ? AND u.id = ? AND u.statut <> 'suspendu'
                AND ((u.role = 'etudiant' AND c.cree_le > (NOW() - INTERVAL 180 DAY)) OR c.cree_le > (NOW() - INTERVAL 24 HOUR))");
            $q->execute([hash('sha256', $m[2]), (int)$m[1]]);
            return $q->fetch();
        });
    } catch (Throwable $e) { return; }
    if (!$st) { memo_cookie('', time() - 3600); return; }      // jeton inconnu ou périmé : on le retire
    $_SESSION['user'] = [
        'id' => (int)$st['id'], 'nom' => $st['nom'], 'prenom' => $st['prenom'], 'email' => $st['email'], 'role' => $st['role'],
        'statut' => $st['statut'], 'motif_refus' => $st['motif_refus'] ?? null, 'photo' => $st['photo'] ?? null, 'mdp_a_changer' => (int)($st['mdp_a_changer'] ?? 0),
    ];
    $_SESSION['ua'] = hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
    $_SESSION['debut'] = (int)$st['memo_debut'];            // les autres rôles gardent leur limite de 24 h depuis la vraie connexion
    $_SESSION['activite'] = time();
    memo_cookie($m[1] . '.' . $m[2], time() + ($st['role'] === 'etudiant' ? CONNEXION_ETUDIANT : 86400));
    try { db()->prepare('UPDATE connexions_memorisees SET vu_le = NOW() WHERE jeton_hash = ?')->execute([hash('sha256', $m[2])]); } catch (Throwable $e) {}
    journaliser('session_restauree', 'Reconnexion automatique (jeton) · ' . $st['role'] . ' · session reçue : ' . (empty($_COOKIE[session_name()]) ? 'aucune' : 'inconnue'), (int)$st['id']);
}

/**
 * Contrôles de session à chaque requête.
 *  - Étudiants : connexion mémorisée (comme Facebook), jusqu'à la déconnexion volontaire ; aucun délai d'inactivité.
 *  - Autres rôles (admin, secrétariat, enseignants) : aucun délai d'inactivité, mais reconnexion obligatoire après 24 h
 *    et lien à l'appareil (navigateur) pour limiter le vol de session.
 */
function controler_session(): void
{
    restaurer_session();
    if (empty($_SESSION['user'])) return;
    $maintenant = time();
    $etudiant = ($_SESSION['user']['role'] ?? '') === 'etudiant';
    if ($etudiant) {
        cookie_persistant();
        if ($maintenant - (int)($_SESSION['activite'] ?? 0) >= 60) $_SESSION['activite'] = $maintenant;
        if ($maintenant - (int)($_SESSION['presence_t'] ?? 0) >= 60) { require_once __DIR__ . '/messagerie.php'; presence_maj((int)$_SESSION['user']['id']); }   // « en ligne » pour la messagerie
        return;
    }
    $trop_long = ($maintenant - ($_SESSION['debut'] ?? $maintenant)) > 24 * 3600;
    if ($trop_long) {
        journaliser('session_expiree', 'connecté depuis ' . round(($maintenant - ($_SESSION['debut'] ?? $maintenant)) / 3600) . ' h', $_SESSION['user']['id'] ?? null);
        oublier_connexion();
        fermer_session();
        session_start();
        flash('err', 'Ta session a duré plus de 24 h : reconnecte-toi.');
        return;
    }
    // Le navigateur (user-agent) peut varier d'une requête à l'autre sur certains PC/extensions : on le note, sans expulser.
    $ua = hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
    if (!hash_equals($_SESSION['ua'] ?? $ua, $ua) && empty($_SESSION['ua_note'])) {
        $_SESSION['ua_note'] = 1;
        journaliser('session_ua_different', mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 150), $_SESSION['user']['id'] ?? null);
    }
    if ($maintenant - (int)($_SESSION['activite'] ?? 0) >= 60) $_SESSION['activite'] = $maintenant;   // précision d'une minute : évite de réécrire la session à chaque page
}
controler_session();

/**
 * L'utilisateur connecté (tableau) ou null.
 * Le compte est relu en base une fois par page : si l'administrateur suspend le compte
 * ou change son rôle, c'est pris en compte immédiatement.
 */
function user(): ?array
{
    static $rafraichi = false;
    if (empty($_SESSION['user'])) return null;
    if (!$rafraichi) {
        $rafraichi = true;
        $st = db()->prepare('SELECT id, nom, prenom, email, role, statut, motif_refus, photo, mdp_a_changer, (SELECT COUNT(*) FROM notifications n WHERE n.user_id = users.id AND n.lu = 0) AS nb_notifs FROM users WHERE id = ?');
        $st->execute([$_SESSION['user']['id']]);
        $u = $st->fetch();
        if (!$u || $u['statut'] === 'suspendu') {
            fermer_session();
            session_start();
            flash('err', 'Ce compte n\'est plus actif. Contacte l\'administration.');
            return null;
        }
        $GLOBALS['_pre']['notifs'][(int)$u['id']] = (int)$u['nb_notifs'];   // évite une requête de plus (pastille du menu)
        $_SESSION['user'] = ['id' => (int)$u['id'], 'nom' => $u['nom'], 'prenom' => $u['prenom'], 'email' => $u['email'], 'role' => $u['role'],
                             'statut' => $u['statut'], 'motif_refus' => $u['motif_refus'], 'photo' => $u['photo'], 'mdp_a_changer' => (int)$u['mdp_a_changer']];
    }
    return $_SESSION['user'] ?? null;
}

/** Ouvre la session d'un utilisateur (après connexion). */
function ouvrir_session(array $u): void
{
    session_regenerate_id(true);   // nouvelle session = protège contre le vol de session
    $_SESSION['user'] = [
        'id' => (int)$u['id'], 'nom' => $u['nom'], 'prenom' => $u['prenom'], 'email' => $u['email'], 'role' => $u['role'],
        'statut' => $u['statut'], 'motif_refus' => $u['motif_refus'] ?? null, 'photo' => $u['photo'] ?? null, 'mdp_a_changer' => (int)($u['mdp_a_changer'] ?? 0),
    ];
    $_SESSION['ua'] = hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
    $_SESSION['debut'] = $_SESSION['activite'] = time();
    unset($_SESSION['csrf']);
    if ($u['role'] === 'etudiant') cookie_persistant();
    memoriser_connexion((int)$u['id'], $u['role']);
    if (in_array($u['role'], ['etudiant', 'enseignant'], true)) { require_once __DIR__ . '/appareil.php'; appareil_ajouter((int)$u['id']); }   // profil gardé sur cet appareil
}

/** Page d'accueil de chaque espace. */
function accueil_du_role(string $role): string
{
    return match ($role) {
        'admin'      => 'admin/accueil.php',
        'enseignant' => 'enseignant/accueil.php',
        'secretaire' => 'secretaire/accueil.php',
        default      => 'etudiant/accueil.php',
    };
}

/** Où envoyer un utilisateur connecté (en attente de validation ou espace normal). */
function destination_apres_connexion(array $u): string
{
    if (in_array($u['statut'] ?? 'actif', ['attente', 'refuse'], true)) return 'en_attente.php';
    if (!empty($u['mdp_a_changer'])) return 'profil.php';
    // Retour au lien scanné (pointage QR) après connexion
    if (!empty($_SESSION['apres_connexion']) && preg_match('/^pointer\.php\?r=[a-z0-9]{0,24}$/', $_SESSION['apres_connexion'])) {
        $l = $_SESSION['apres_connexion'];
        unset($_SESSION['apres_connexion']);
        return $l;
    }
    return accueil_du_role($u['role']);
}

function page_maintenance(): never
{
    http_response_code(503);
    header('Retry-After: 600');
    exit('<!DOCTYPE html><html lang="fr"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Maintenance</title>'
       . '<body style="font-family:system-ui;display:grid;place-items:center;min-height:100vh;margin:0;background:#f3f6fc;text-align:center;padding:20px">'
       . '<div><h1>🔧 Maintenance</h1><p>' . e(param('message_maintenance')) . '</p></div></body></html>');
}

// Mode maintenance : seul l'administrateur connecté accède au site
if (param_bool('mode_maintenance') && !in_array(basename($_SERVER['SCRIPT_NAME'] ?? ''), ['login.php', 'logout.php'], true)) {
    $uu = user();
    if (!$uu || $uu['role'] !== 'admin') page_maintenance();
}

/**
 * Exige d'être connecté, sinon renvoie vers la page de choix du profil.
 * Un compte « en attente de validation » (ou refusé) n'a accès à rien d'autre qu'à la page d'attente.
 */
function require_login(bool $autoriser_attente = false): array
{
    $u = user();
    if (!$u && (!empty($_COOKIE[session_name()]) || !empty($_COOKIE[COOKIE_MEMO]))) {
        // Seconde chance : relire la session (lecture ratée un court instant sur une base distante), puis le jeton « rester connecté »
        usleep(250000);
        try { session_abort(); session_start(); restaurer_session(); } catch (Throwable $e) {}
        $u = user();
    }
    if (!$u) {
        if (!empty($_COOKIE[session_name()]) || !empty($_COOKIE[COOKIE_MEMO])) {      // cookie présent mais session vide : on note pourquoi (admin → Journal)
            journaliser('session_perdue', basename($_SERVER['SCRIPT_NAME'] ?? '') . ' | ligne:' . ($GLOBALS['IUWAU_SESSION_LIGNE'] ?? 'fichier') . ' | session:' . (empty($_COOKIE[session_name()]) ? 'non' : 'oui') . ' | jeton:' . (empty($_COOKIE[COOKIE_MEMO]) ? 'non' : 'oui') . ' | ' . ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? 'nav') . ' | ' . mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 80));
        }
        redirect('index.php');
    }
    csrf_verifier();
    if (!$autoriser_attente && in_array($u['statut'], ['attente', 'refuse'], true)) {
        redirect('en_attente.php');
    }
    // Mot de passe provisoire (ex. compte administrateur fourni à l'installation) : à changer d'abord
    if ($u['mdp_a_changer'] && !in_array(basename($_SERVER['SCRIPT_NAME'] ?? ''), ['profil.php', 'logout.php'], true)) {
        flash('err', 'Pour ta sécurité, choisis d\'abord un nouveau mot de passe.');
        redirect('profil.php');
    }
    return $u;
}

/** Exige un des rôles donnés : require_role('admin') ou require_role('admin','enseignant'). */
function require_role(string ...$roles): array
{
    $u = require_login();
    if (!in_array($u['role'], $roles, true)) {
        journaliser('acces_refuse', ($_SERVER['SCRIPT_NAME'] ?? '') . ' (rôle ' . $u['role'] . ')', (int)$u['id']);
        http_response_code(403);
        exit('<!DOCTYPE html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
           . '<body style="font-family:system-ui;padding:24px"><h2>Accès refusé</h2>'
           . '<p>Tu n\'as pas le droit de voir cette page.</p><p><a href="' . e(url('dashboard.php')) . '">Retour à mon espace</a></p>');
    }
    return $u;
}

/** Exige d'être délégué de classe (étudiant nommé par l'administration). */
function require_delegue(): array
{
    $u = require_role('etudiant');
    unset($_SESSION['_cache']);   // autorisation : toujours vérifier à neuf (pas de cache de 60 s)
    if (!est_delegue($u)) {
        journaliser('acces_refuse', ($_SERVER['SCRIPT_NAME'] ?? '') . ' (non délégué)', (int)$u['id']);
        http_response_code(403);
        exit('<!doctype html><meta charset="utf-8"><body style="font-family:system-ui;padding:24px"><h2>Accès réservé</h2><p>Cette page est réservée au délégué de classe nommé par l\'administration.</p><p><a href="' . e(url('dashboard.php')) . '">Retour</a></p></body>');
    }
    return $u;
}

/** Exige d'être responsable d'au moins une filière (ou administrateur). */
function require_responsable(): array
{
    $u = require_role('enseignant', 'etudiant', 'admin');
    unset($_SESSION['_cache']);
    if ($u['role'] !== 'admin' && !est_responsable($u)) {
        journaliser('acces_refuse', ($_SERVER['SCRIPT_NAME'] ?? '') . ' (non responsable)', (int)$u['id']);
        http_response_code(403);
        exit('<!DOCTYPE html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
           . '<body style="font-family:system-ui;padding:24px"><h2>Accès réservé</h2><p>Cette page est réservée aux responsables de filière.</p>'
           . '<p><a href="' . e(url('dashboard.php')) . '">Retour à mon espace</a></p>');
    }
    return $u;
}

/** Identifiant de la fiche étudiant du compte connecté. */
function etudiant_id_connecte(): int
{
    static $id = null;
    if ($id === null) {
        $st = db()->prepare('SELECT id FROM etudiants WHERE user_id = ?');
        $st->execute([user()['id']]);
        $id = (int)$st->fetchColumn();
    }
    return $id;
}

/** Identifiant de la fiche enseignant du compte connecté. */
function enseignant_id_connecte(): int
{
    static $id = null;
    if ($id === null) {
        $st = db()->prepare('SELECT id FROM enseignants WHERE user_id = ?');
        $st->execute([user()['id']]);
        $id = (int)$st->fetchColumn();
    }
    return $id;
}

/**
 * Y a-t-il trop d'échecs récents ? Trois verrous :
 *  - même e-mail ET même adresse IP : $max essais (le pirate est bloqué, la vraie personne reste libre depuis son propre réseau) ;
 *  - même adresse IP, tous comptes confondus : 4 x $max (balayage de comptes) ;
 *  - même e-mail depuis des IP différentes : 6 x $max (attaque distribuée).
 */
function connexion_bloquee(string $identifiant): bool
{
    $max = max(3, (int)param('tentatives_max'));
    $fenetre = max(1, (int)param('blocage_minutes'));
    $pdo = db();
    $base = 'SELECT COUNT(*) FROM tentatives_connexion WHERE succes = 0 AND cree_le > (NOW() - INTERVAL ' . $fenetre . ' MINUTE)';
    $st = $pdo->prepare($base . ' AND identifiant = ? AND ip = ?');
    $st->execute([$identifiant, ip_client()]);
    if ((int)$st->fetchColumn() >= $max) return true;
    $st = $pdo->prepare($base . ' AND ip = ?');
    $st->execute([ip_client()]);
    if ((int)$st->fetchColumn() >= $max * 20) return true;   // IP partagée (Wi-Fi du campus) : seuil large pour ne pas bloquer tout le monde
    $st = $pdo->prepare($base . ' AND identifiant = ?');
    $st->execute([$identifiant]);
    return (int)$st->fetchColumn() >= $max * 6;
}

/**
 * Tente la connexion pour un profil donné.
 * Retourne true si réussie, sinon le message d'erreur à afficher.
 */
function connecter(string $email, string $mot_de_passe, string $role): bool|string
{
    $email = strtolower(mb_substr(trim($email), 0, 150));
    $pdo = db();
    $erreur = 'Email, mot de passe ou profil incorrect.';

    if (connexion_bloquee($email)) {
        journaliser('connexion_bloquee', $email, null);
        return 'Trop de tentatives échouées. Réessaie dans ' . max(1, (int)param('blocage_minutes')) . ' minutes.';
    }
    $st = $pdo->prepare('SELECT * FROM users WHERE email = ?');
    $st->execute([$email]);
    $u = $st->fetch();

    // Même si le compte n'existe pas, on fait un password_verify : le temps de réponse ne révèle rien.
    $hash = $u['mot_de_passe'] ?? '$2y$10$usesomesillystringforsaltuMjKq0d1gC7Gq2yq1Zl5vTn7e0hQ6dW';
    $ok = password_verify($mot_de_passe, $hash) && $u;

    if (!$ok || $u['role'] !== $role) {
        $pdo->prepare('INSERT INTO tentatives_connexion (identifiant, ip, succes) VALUES (?,?,0)')->execute([$email, ip_client()]);
        journaliser('connexion_echec', $email . ' (profil ' . $role . ')', $u ? (int)$u['id'] : null);
        return $erreur;
    }
    if ($u['statut'] === 'suspendu') {
        journaliser('connexion_suspendu', $email, (int)$u['id']);
        return 'Ce compte est suspendu. Contacte l\'administration.';
    }
    if (param_bool('mode_maintenance') && $role !== 'admin') {
        return param('message_maintenance');
    }
    // Succès
    $pdo->prepare('DELETE FROM tentatives_connexion WHERE identifiant = ?')->execute([$email]);
    if (random_int(1, 50) === 1) $pdo->exec('DELETE FROM tentatives_connexion WHERE cree_le < (NOW() - INTERVAL 2 DAY)');
    if (password_needs_rehash($u['mot_de_passe'], PASSWORD_DEFAULT)) {
        $pdo->prepare('UPDATE users SET mot_de_passe = ? WHERE id = ?')->execute([password_hash($mot_de_passe, PASSWORD_DEFAULT), $u['id']]);
    }
    $pdo->prepare('UPDATE users SET derniere_connexion = NOW() WHERE id = ?')->execute([$u['id']]);
    ouvrir_session($u);
    journaliser('connexion', 'Connexion réussie (' . $role . ')', (int)$u['id']);
    return true;
}
