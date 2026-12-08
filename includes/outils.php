<?php
/**
 * outils.php — Outils transverses : journal d'audit, notifications, anti-robot,
 * photos de profil, logo, couleur du site, responsable de filière.
 */

/** Adresse IP du visiteur. (On n'utilise PAS X-Forwarded-For : un visiteur peut le falsifier.) */
function ip_client(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

/** Écrit une ligne dans le journal d'audit (ne bloque jamais la page en cas de souci). */
function journaliser(string $action, string $details = '', ?int $user_id = null): void
{
    try {
        $user_id ??= $_SESSION['user']['id'] ?? null;
        db()->prepare('INSERT INTO journal (user_id, action, details, ip) VALUES (?,?,?,?)')
            ->execute([$user_id, mb_substr($action, 0, 60), mb_substr($details, 0, 255), ip_client()]);
    } catch (Throwable $ex) {
        // le journal ne doit jamais casser l'application
    }
}

// ---------- Notifications personnelles ----------
/** Envoie une notification à un utilisateur (visible dans son espace). */
function notifier(int $user_id, string $titre, string $message, string $lien = '', string $type = 'info'): void
{
    try {
        db()->prepare('INSERT INTO notifications (user_id, titre, message, lien, type) VALUES (?,?,?,?,?)')
            ->execute([$user_id, mb_substr($titre, 0, 150), mb_substr($message, 0, 500), $lien !== '' ? $lien : null, $type]);
        if (is_file(__DIR__ . '/webpush.php')) { require_once __DIR__ . '/webpush.php'; push_envoyer($user_id, $titre, $message, $lien); }
    } catch (Throwable $ex) {
    }
}

/** Notifie tous les administrateurs actifs. */
function notifier_admins(string $titre, string $message, string $lien = '', string $type = 'alerte'): void
{
    try {
        $ids = db()->query("SELECT id FROM users WHERE role = 'admin' AND statut = 'actif'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) notifier((int)$id, $titre, $message, $lien, $type);
    } catch (Throwable $ex) {
    }
}

function nb_notifications(int $user_id): int
{
    static $cache = [];
    if (!isset($cache[$user_id]) && isset($GLOBALS['_pre']['notifs'][$user_id])) $cache[$user_id] = $GLOBALS['_pre']['notifs'][$user_id];
    if (!isset($cache[$user_id])) {
        $st = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND lu = 0');
        $st->execute([$user_id]);
        $cache[$user_id] = (int)$st->fetchColumn();
    }
    return $cache[$user_id];
}

/** Nombre d'éléments en attente de validation (menu administrateur). */
function nb_validations(): array
{
    static $n = null;
    if ($n === null) {
        $l = db()->query("SELECT
            (SELECT COUNT(*) FROM users WHERE statut = 'attente' AND role = 'etudiant') AS etudiants,
            (SELECT COUNT(*) FROM users WHERE statut = 'attente' AND role = 'enseignant') AS enseignants,
            (SELECT COUNT(*) FROM galerie WHERE statut = 'attente') AS galerie,
            (SELECT COUNT(*) FROM ecrits WHERE statut = 'attente') AS ecrits,
            (SELECT COUNT(*) FROM declarations_paiement WHERE statut = 'attente') AS paiements,
            (SELECT COUNT(*) FROM messages_contact WHERE lu = 0) AS messages,
            (SELECT COUNT(*) FROM rapports_delegue r JOIN delegues d ON d.id = r.delegue_id WHERE r.statut = 'nouveau') AS rapports")->fetch();
        $GLOBALS['_pre']['messages'] = (int)$l['messages'];
        $GLOBALS['_pre']['rapports_admin'] = (int)$l['rapports'];
        $n = [
            'etudiants'   => (int)$l['etudiants'],
            'enseignants' => (int)$l['enseignants'],
            'galerie'     => (int)$l['galerie'],
            'ecrits'      => (int)$l['ecrits'],
        ];
        $n['total'] = array_sum($n);
        $n['paiements'] = (int)$l['paiements'];
    }
    return $n;
}

// ---------- Filière dont l'enseignant est responsable ----------
/** Filières dont l'utilisateur (enseignant) est le responsable. */
function resp_etu_table(): void
{
    // Responsables de filière ÉTUDIANTS (nommés par l'administration) — table créée automatiquement
    if (!empty($_SESSION['resp_etu_ok'])) return;
    try {
        db()->exec('CREATE TABLE IF NOT EXISTS responsables_etudiants (
            id INT AUTO_INCREMENT PRIMARY KEY, filiere_id INT NOT NULL, etudiant_id INT NOT NULL, nomme_par INT NULL,
            nomme_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            rang TINYINT NOT NULL DEFAULT 1,
            UNIQUE KEY uniq_resp_etu (filiere_id, etudiant_id), INDEX idx_resp_etu (etudiant_id)) ENGINE=InnoDB');
        if (!db()->query("SHOW COLUMNS FROM responsables_etudiants LIKE 'rang'")->fetch()) db()->exec('ALTER TABLE responsables_etudiants ADD COLUMN rang TINYINT NOT NULL DEFAULT 1');
        $_SESSION['resp_etu_ok'] = 1;
    } catch (PDOException $e) { /* base en lecture seule : on ignore */ }
}

/** Filières dont l'utilisateur est responsable (étudiant nommé, ou professeur nommé auparavant). */
function cache_session(string $cle, int $ttl, callable $f)
{
    $c = $_SESSION['_cache'][$cle] ?? null;
    if (is_array($c) && time() - $c[0] < $ttl) return $c[1];
    $v = $f();
    $_SESSION['_cache'][$cle] = [time(), $v];
    return $v;
}

function filieres_du_responsable(int $user_id): array
{
    static $cache = [];
    if (!isset($cache[$user_id])) {
        $cache[$user_id] = cache_session('resp' . $user_id, 60, fn() => filieres_du_responsable_sql($user_id));
    }
    return $cache[$user_id];
}

function filieres_du_responsable_sql(int $user_id): array
{
    static $cache = [];
    if (!isset($cache[$user_id])) {
        resp_etu_table();
        try {
            $st = db()->prepare(
                'SELECT f.id, f.code, f.nom FROM filieres f JOIN responsables_filiere r ON r.filiere_id = f.id JOIN enseignants t ON t.id = r.enseignant_id WHERE t.user_id = ?
                 UNION
                 SELECT f.id, f.code, f.nom FROM filieres f JOIN responsables_etudiants r ON r.filiere_id = f.id JOIN etudiants e ON e.id = r.etudiant_id WHERE e.user_id = ?
                 ORDER BY code'
            );
            $st->execute([$user_id, $user_id]);
        } catch (PDOException $e) {
            $st = db()->prepare('SELECT f.id, f.code, f.nom FROM filieres f JOIN responsables_filiere r ON r.filiere_id = f.id JOIN enseignants t ON t.id = r.enseignant_id WHERE t.user_id = ? ORDER BY f.code');
            $st->execute([$user_id]);
        }
        $cache[$user_id] = $st->fetchAll();
    }
    return $cache[$user_id];
}

function est_responsable(?array $u): bool
{
    return $u && in_array($u['role'], ['enseignant', 'etudiant'], true) && filieres_du_responsable((int)$u['id']) !== [];
}

/** user_id de tous les responsables d'une filière (étudiants et professeurs). */
function responsables_user_ids(int $filiere_id): array
{
    resp_etu_table();
    $ids = [];
    $q = db()->prepare('SELECT t.user_id FROM responsables_filiere r JOIN enseignants t ON t.id = r.enseignant_id WHERE r.filiere_id = ?'); $q->execute([$filiere_id]);
    $ids = $q->fetchAll(PDO::FETCH_COLUMN);
    try {
        $q = db()->prepare('SELECT e.user_id FROM responsables_etudiants r JOIN etudiants e ON e.id = r.etudiant_id WHERE r.filiere_id = ?'); $q->execute([$filiere_id]);
        $ids = array_merge($ids, $q->fetchAll(PDO::FETCH_COLUMN));
    } catch (PDOException $e) {}
    return array_map('intval', $ids);
}

// ---------- Délégué de classe (un par filière + niveau) ----------
/** Délégation de l'étudiant connecté (ou null) : id, filiere_id, niveau, code, etudiant_id. */
function delegation_de(int $user_id): ?array
{
    static $cache = [];
    if (!array_key_exists($user_id, $cache)) {
        $cache[$user_id] = cache_session('deleg' . $user_id, 60, function () use ($user_id) {
            $st = db()->prepare('SELECT d.id, d.filiere_id, d.niveau, d.etudiant_id, f.code, f.nom AS filiere FROM delegues d JOIN etudiants e ON e.id = d.etudiant_id JOIN filieres f ON f.id = d.filiere_id WHERE e.user_id = ?');
            $st->execute([$user_id]);
            return $st->fetch() ?: null;
        });
    }
    return $cache[$user_id];
}

function est_delegue(?array $u): bool
{
    return $u && $u['role'] === 'etudiant' && delegation_de((int)$u['id']) !== null;
}

/** Nombre de rapports de délégués non traités (pour l'administration ou un responsable : ses filières). */
function nb_rapports_nouveaux(array $u): int
{
    if ($u['role'] === 'admin' && isset($GLOBALS['_pre']['rapports_admin'])) return (int)$GLOBALS['_pre']['rapports_admin'];
    $sql = "SELECT COUNT(*) FROM rapports_delegue r JOIN delegues d ON d.id = r.delegue_id WHERE r.statut = 'nouveau'";
    if ($u['role'] === 'enseignant' || $u['role'] === 'etudiant') {
        $ids = array_map('intval', array_column(filieres_du_responsable((int)$u['id']), 'id'));
        if (!$ids) return 0;
        $sql .= ' AND d.filiere_id IN (' . implode(',', $ids) . ')';
    }
    return (int)db()->query($sql)->fetchColumn();
}

// ---------- Images : photo de profil, logo ----------
/** URL publique d'une image stockée dans uploads/ (ou chaîne vide). */
function upload_url(?string $chemin): string
{
    return ($chemin && preg_match('#^uploads/[a-z]+/[a-f0-9]{32}(_t)?\.(jpg|png|webp|gif)$#', $chemin)) ? url($chemin) : '';
}

/** Pastille ronde : photo si elle existe, sinon initiales. $u : tableau avec prenom, nom, photo. */
function avatar(array $u, string $classe = ''): string
{
    $src = upload_url($u['photo'] ?? null);
    $nom = trim(($u['prenom'] ?? '') . ' ' . ($u['nom'] ?? ''));
    if ($src !== '') {
        return '<span class="avatar avatar-img ' . e($classe) . '"><img src="' . e($src) . '" alt="Photo de ' . e($nom) . '" loading="lazy"></span>';
    }
    return '<span class="avatar ' . e($classe) . '" aria-hidden="true">' . e(initiales($u)) . '</span>';
}

/** Logo de l'université (balise <img>) ou icône par défaut. */
function logo_html(): string
{
    $src = upload_url(param('logo'));
    return $src !== ''
        ? '<span class="logo-mark logo-img"><img src="' . e($src) . '" alt="Logo ' . e(param('sigle')) . '"></span>'
        : '<span class="logo-mark">' . icon('cap') . '</span>';
}

/** Style CSS qui applique la couleur choisie par l'administrateur (site public et connexion). */
function style_couleur(): string
{
    $hex = param('couleur');
    if (!preg_match('/^#[0-9a-fA-F]{6}$/', $hex) || strtolower($hex) === '#1d3f9c') return '';
    [$r, $g, $b] = [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];
    $mix = fn(float $t, int $to) => sprintf('#%02x%02x%02x', (int)round($r + ($to - $r) * $t), (int)round($g + ($to - $g) * $t), (int)round($b + ($to - $b) * $t));
    return '<style>:root{--primary:' . $hex . ';--primary-2:' . $mix(.28, 255) . ';--primary-dark:' . $mix(.45, 0) . '}'
         . 'body.auth,.hero{background:linear-gradient(135deg,' . $mix(.45, 0) . ',' . $hex . ' 55%,' . $mix(.28, 255) . ')}</style>';
}

// ---------- Anti-robot sans JavaScript : petite question de calcul ----------
function captcha_question(): string
{
    if (empty($_SESSION['captcha'])) {
        $_SESSION['captcha'] = ['a' => random_int(2, 9), 'b' => random_int(2, 9)];
    }
    return $_SESSION['captcha']['a'] . ' + ' . $_SESSION['captcha']['b'];
}

function captcha_champ(): string
{
    return '<div class="full"><label for="captcha">Question anti-robot : combien font ' . e(captcha_question()) . ' ?</label>'
         . '<input id="captcha" name="captcha" inputmode="numeric" autocomplete="off" required maxlength="3" style="max-width:140px"></div>';
}

function captcha_verifier(): void
{
    $c = $_SESSION['captcha'] ?? null;
    unset($_SESSION['captcha']);   // chaque question ne sert qu'une fois
    if (!$c || trim((string)($_POST['captcha'] ?? '')) !== (string)($c['a'] + $c['b'])) {
        throw new RuntimeException('Réponse incorrecte à la question anti-robot. Réessaie.');
    }
}

/** Nombre de paiements déclarés en attente de confirmation. */
function nb_declarations_attente(): int
{
    try { return (int)db()->query("SELECT COUNT(*) FROM declarations_paiement WHERE statut = 'attente'")->fetchColumn(); }
    catch (Throwable $e) { return 0; }
}
