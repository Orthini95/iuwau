<?php
/**
 * helpers.php — Petites fonctions utilitaires réutilisées partout.
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/params.php';

/** Échappe le texte avant de l'afficher (protège contre les failles XSS). */
function e($valeur): string
{
    return htmlspecialchars((string)$valeur, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Construit une URL à partir d'un chemin : url('admin/cours.php'). */
function url(string $chemin = ''): string
{
    return BASE_URL . '/' . ltrim($chemin, '/');
}

/** Redirige vers une page puis arrête le script. */
function redirect(string $chemin): never
{
    header('Location: ' . url($chemin));
    exit;
}

/** Lit un champ de formulaire (POST) nettoyé des espaces. */
function post(string $cle, string $defaut = ''): string
{
    $v = $_POST[$cle] ?? $defaut;
    return is_string($v) ? trim($v) : $defaut;
}

/** Lit un paramètre de l'URL (GET) nettoyé. */
function get_str(string $cle, string $defaut = ''): string
{
    $v = $_GET[$cle] ?? $defaut;
    return is_string($v) ? trim($v) : $defaut;
}

/** Retourne "selected" si les deux valeurs sont égales (pour les <select>). */
function sel($a, $b): string
{
    return (string)$a === (string)$b ? 'selected' : '';
}

/** Réglage de l'université (table parametres), avec valeur par défaut (voir params.php). */
function param(string $cle, string $defaut = ''): string
{
    static $cache = null;
    if ($cache === null) {
        // Les réglages changent rarement : on les garde 60 s dans la session (évite une requête vers la base à chaque page).
        $actif = session_status() === PHP_SESSION_ACTIVE;
        $c = $actif ? ($_SESSION['_params'] ?? null) : null;
        if (is_array($c) && time() - (int)($c['t'] ?? 0) < 60 && is_array($c['v'] ?? null)) {
            $cache = $c['v'];
        } else {
            try {
                $cache = db()->query('SELECT cle, valeur FROM parametres')->fetchAll(PDO::FETCH_KEY_PAIR);
                if ($actif) $_SESSION['_params'] = ['t' => time(), 'v' => $cache];
            } catch (Throwable $ex) {
                $cache = [];
            }
        }
    }
    if (isset($cache[$cle])) return $cache[$cle];
    return $defaut !== '' ? $defaut : (string)(PARAMS_DEF[$cle][3] ?? '');
}

/** Un réglage « oui/non » : param_bool('notes_publiees'). */
function param_bool(string $cle): bool
{
    return param($cle) === '1';
}

// ---------- Protection CSRF (empêche l'envoi de formulaires piégés) ----------
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** À mettre dans chaque <form method="post"> */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/** Vérifie le jeton sur toute requête POST. */
function csrf_verifier(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $envoye = $_POST['csrf'] ?? '';
        $attendu = $_SESSION['csrf'] ?? '';
        if (!is_string($envoye) || !is_string($attendu) || $attendu === '' || !hash_equals($attendu, $envoye)) {
            http_response_code(419);
            exit('Session expirée ou requête invalide. Retourne en arrière, recharge la page et réessaie.');
        }
    }
}

// ---------- Messages flash (affichés une seule fois) ----------
function flash(string $type, string $message): void   // $type : 'ok' ou 'err'
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $message];
}

function flashes(): array
{
    $liste = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $liste;
}

/** Traduit une erreur MySQL en message compréhensible. */
function message_erreur_bdd(PDOException $ex): string
{
    $code = $ex->errorInfo[1] ?? 0;
    return match ($code) {
        1062    => 'Cette valeur existe déjà (doublon : code, email ou matricule).',
        1451    => 'Suppression impossible : des données dépendent encore de cet élément.',
        1452    => 'Référence invalide : l\'élément lié n\'existe pas.',
        default => 'Erreur de base de données.',
    };
}

/** Vérifie la force d'un mot de passe selon les réglages de sécurité (lève une erreur sinon). */
function verifier_mot_de_passe(string $mdp, ?string $confirmation = null): void
{
    $min = max(6, (int)param('mdp_longueur_min'));
    $faibles = ['password', 'motdepasse', '12345678', '123456789', 'azerty123', 'qwerty123', 'iuwau123', 'admin123', 'admin@123'];
    if (strlen($mdp) < $min || !preg_match('/[A-Za-z]/', $mdp) || !preg_match('/\d/', $mdp)) {
        throw new RuntimeException("Le mot de passe doit contenir au moins $min caractères, avec des lettres et des chiffres.");
    }
    if (param_bool('mdp_special') && !preg_match('/[^A-Za-z0-9]/', $mdp)) {
        throw new RuntimeException('Le mot de passe doit aussi contenir un caractère spécial (par exemple @ # ! ?).');
    }
    if (in_array(strtolower($mdp), $faibles, true)) {
        throw new RuntimeException('Ce mot de passe est trop courant. Choisis-en un autre.');
    }
    if ($confirmation !== null && $mdp !== $confirmation) {
        throw new RuntimeException('Les deux mots de passe ne sont pas identiques.');
    }
}

/** Code aléatoire lisible (sans 0/O/1/I) — sert aux codes de vérification. */
function generer_code(int $longueur = 10): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $code = '';
    for ($i = 0; $i < $longueur; $i++) {
        $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return $code;
}

// ---------- Calculs académiques ----------
/** Moyenne d'un cours = CC × 40 % + Examen × 60 % (null si une note manque). */
function moyenne_cours($cc, $examen): ?float
{
    if ($cc === null || $cc === '' || $examen === null || $examen === '') {
        return null;
    }
    return round((float)$cc * POIDS_CC + (float)$examen * POIDS_EXAMEN, 2);
}

function mention(?float $moyenne): string
{
    if ($moyenne === null) return '—';
    if ($moyenne >= 16) return 'Très bien';
    if ($moyenne >= 14) return 'Bien';
    if ($moyenne >= 12) return 'Assez bien';
    if ($moyenne >= NOTE_PASSAGE) return 'Passable';
    return 'Ajourné';
}

/** Lit une note saisie (accepte la virgule). null si vide ; erreur si hors de 0–20. */
function lire_note(string $texte): ?float
{
    $texte = str_replace(',', '.', trim($texte));
    if ($texte === '') return null;
    if (!is_numeric($texte) || (float)$texte < 0 || (float)$texte > 20) {
        throw new RuntimeException('Les notes doivent être comprises entre 0 et 20.');
    }
    return round((float)$texte, 2);
}

function nombre_fr($n, int $dec = 2): string
{
    return number_format((float)$n, $dec, ',', '');
}

function fcfa($montant): string
{
    return number_format((int)$montant, 0, ',', ' ') . ' FCFA';
}

function date_fr(?string $date): string
{
    return $date ? date('d/m/Y', strtotime($date)) : '—';
}

function heure_fr(?string $h): string
{
    return $h ? substr($h, 0, 5) : '';
}

function initiales(array $u): string
{
    return mb_strtoupper(mb_substr($u['prenom'] ?? '', 0, 1) . mb_substr($u['nom'] ?? '', 0, 1));
}

/** Nom français du jour actuel (pour mettre "Aujourd'hui" en évidence). */
function jour_actuel(): string
{
    return ['', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'][(int)date('N')];
}

/**
 * Moyennes d'une classe (filière + niveau) sur un semestre.
 * Retourne [id_etudiant => ['moyenne' => float, 'credits' => int, 'valides' => int]]
 * Seuls les cours ayant CC et examen sont comptés.
 */
function moyennes_classe(PDO $pdo, int $filiere_id, string $niveau, string $semestre): array
{
    $st = $pdo->prepare(
        'SELECT n.etudiant_id, c.credits, n.note_cc, n.note_examen
         FROM notes n
         JOIN cours c ON c.id = n.cours_id
         JOIN etudiants e ON e.id = n.etudiant_id
         WHERE e.filiere_id = ? AND e.niveau = ? AND c.filiere_id = ? AND c.niveau = ? AND c.semestre = ?'
    );
    $st->execute([$filiere_id, $niveau, $filiere_id, $niveau, $semestre]);
    $acc = [];
    foreach ($st->fetchAll() as $l) {
        $m = moyenne_cours($l['note_cc'], $l['note_examen']);
        if ($m === null) continue;
        $id = (int)$l['etudiant_id'];
        $acc[$id]['somme']   = ($acc[$id]['somme'] ?? 0) + $m * $l['credits'];
        $acc[$id]['credits'] = ($acc[$id]['credits'] ?? 0) + (int)$l['credits'];
        $acc[$id]['valides'] = ($acc[$id]['valides'] ?? 0) + ($m >= NOTE_PASSAGE ? (int)$l['credits'] : 0);
    }
    $res = [];
    foreach ($acc as $id => $a) {
        $res[$id] = ['moyenne' => round($a['somme'] / $a['credits'], 2), 'credits' => $a['credits'], 'valides' => $a['valides']];
    }
    return $res;
}

/** Rang d'un étudiant dans sa classe (1 = premier). null s'il n'a pas de moyenne. */
function rang_dans(array $moyennes, int $etudiant_id): ?int
{
    if (!isset($moyennes[$etudiant_id])) return null;
    $rang = 1;
    foreach ($moyennes as $id => $m) {
        if ($id !== $etudiant_id && $m['moyenne'] > $moyennes[$etudiant_id]['moyenne']) $rang++;
    }
    return $rang;
}

/** Toutes les données d'un bulletin (utilisées par la page web et par le PDF). */
function bulletin_data(PDO $pdo, int $etudiant_id, string $semestre): ?array
{
    $st = $pdo->prepare(
        'SELECT e.*, u.nom, u.prenom, u.email, f.code AS filiere_code, f.nom AS filiere_nom
         FROM etudiants e JOIN users u ON u.id = e.user_id JOIN filieres f ON f.id = e.filiere_id
         WHERE e.id = ?'
    );
    $st->execute([$etudiant_id]);
    $etu = $st->fetch();
    if (!$etu) return null;

    $st = $pdo->prepare(
        'SELECT c.code, c.intitule, c.credits, n.note_cc, n.note_examen
         FROM cours c LEFT JOIN notes n ON n.cours_id = c.id AND n.etudiant_id = ?
         WHERE c.filiere_id = ? AND c.niveau = ? AND c.semestre = ? ORDER BY c.code'
    );
    $st->execute([$etudiant_id, $etu['filiere_id'], $etu['niveau'], $semestre]);
    $lignes = $st->fetchAll();
    $total_credits = 0;
    foreach ($lignes as &$l) {
        $l['moyenne'] = moyenne_cours($l['note_cc'], $l['note_examen']);
        $total_credits += (int)$l['credits'];
    }
    unset($l);

    $classe = moyennes_classe($pdo, (int)$etu['filiere_id'], $etu['niveau'], $semestre);
    $moy = $classe[$etudiant_id]['moyenne'] ?? null;
    return [
        'etu' => $etu, 'semestre' => $semestre, 'lignes' => $lignes,
        'moyenne' => $moy,
        'credits_total' => $total_credits,
        'credits_valides' => $classe[$etudiant_id]['valides'] ?? 0,
        'mention' => mention($moy),
        'rang' => rang_dans($classe, $etudiant_id),
        'effectif' => count($classe),
        'decision' => $moy === null ? 'En attente' : ($moy >= NOTE_PASSAGE ? ($etu['sexe'] === 'F' ? 'Admise' : 'Admis') : ($etu['sexe'] === 'F' ? 'Ajournée' : 'Ajourné')),
    ];
}

// ---------- Communiqués ----------
/** Quelles cibles de communiqués concernent ce rôle ? */
function cibles_role(string $role): array
{
    return match ($role) {
        'etudiant'   => ['tous', 'etudiants'],
        'enseignant' => ['tous', 'enseignants'],
        'secretaire' => ['tous'],
        default      => [],
    };
}

/** Nombre de communiqués non lus (affiché en badge dans le menu). */
function nb_non_lus(int $user_id, string $role): int
{
    static $cache = [];
    $cibles = cibles_role($role);
    if (!$cibles) return 0;
    if (isset($cache[$user_id])) return $cache[$user_id];
    $in = implode(',', array_fill(0, count($cibles), '?'));
    $st = db()->prepare(
        "SELECT COUNT(*) FROM communiques c WHERE c.cible IN ($in)
         AND NOT EXISTS (SELECT 1 FROM communiques_lus l WHERE l.communique_id = c.id AND l.user_id = ?)"
    );
    $st->execute([...$cibles, $user_id]);
    return $cache[$user_id] = (int)$st->fetchColumn();
}

function nb_messages_non_lus(): int
{
    if (isset($GLOBALS['_pre']['messages'])) return (int)$GLOBALS['_pre']['messages'];   // déjà compté avec les validations
    return (int)db()->query('SELECT COUNT(*) FROM messages_contact WHERE lu = 0')->fetchColumn();
}

// ---------- Emploi du temps : affichage commun étudiant / professeur ----------
/** Trie les séances par jour de la semaine puis par heure. */
function grouper_par_jour(array $seances): array
{
    $ordre = array_flip(JOURS);
    usort($seances, fn($a, $b) => [$ordre[$a['jour']] ?? 9, $a['heure_debut']] <=> [$ordre[$b['jour']] ?? 9, $b['heure_debut']]);
    $res = [];
    foreach ($seances as $s) $res[$s['jour']][] = $s;
    return $res;
}

// ---------- Réglages académiques lus en base (modifiables par l'administrateur) ----------
$poids_cc = max(0.0, min(100.0, (float)str_replace(',', '.', param('poids_cc')))) / 100;
define('POIDS_CC', $poids_cc);
define('POIDS_EXAMEN', 1 - $poids_cc);
define('NOTE_PASSAGE', (float)str_replace(',', '.', param('note_passage')));
unset($poids_cc);

require_once __DIR__ . '/outils.php';

require_once __DIR__ . '/finance.php';

/** Calcule la page demandée (?page=N) : ['page', 'pages', 'par_page', 'offset', 'total']. */
function pagination(int $total, int $par_page = 30): array
{
    $pages = max(1, (int)ceil($total / $par_page));
    $page = min($pages, max(1, (int)($_GET['page'] ?? 1)));
    return ['page' => $page, 'pages' => $pages, 'par_page' => $par_page, 'offset' => ($page - 1) * $par_page, 'total' => $total];
}

/** Liens « Précédent / 1 2 3 … / Suivant » en conservant les autres filtres de l'adresse (sans JavaScript). */
function html_pagination(array $pg): string
{
    if ($pg['pages'] <= 1) return '';
    $lien = function (int $n, string $txt, bool $actif = false, bool $off = false) {
        $q = $_GET; $q['page'] = $n;
        if ($off) return '<span class="pg off">' . $txt . '</span>';
        return '<a class="pg' . ($actif ? ' on' : '') . '" href="?' . e(http_build_query($q)) . '">' . $txt . '</a>';
    };
    $h = '<nav class="pagination" aria-label="Pages">' . $lien($pg['page'] - 1, '‹ Précédent', false, $pg['page'] <= 1);
    $debut = max(1, $pg['page'] - 2); $fin = min($pg['pages'], $pg['page'] + 2);
    if ($debut > 1) $h .= $lien(1, '1') . ($debut > 2 ? '<span class="pg off">…</span>' : '');
    for ($i = $debut; $i <= $fin; $i++) $h .= $lien($i, (string)$i, $i === $pg['page']);
    if ($fin < $pg['pages']) $h .= ($fin < $pg['pages'] - 1 ? '<span class="pg off">…</span>' : '') . $lien($pg['pages'], (string)$pg['pages']);
    return $h . $lien($pg['page'] + 1, 'Suivant ›', false, $pg['page'] >= $pg['pages']) . '<span class="pg-info">' . $pg['total'] . ' résultat(s)</span></nav>';
}


/** Bouton « œil » (sans JavaScript) : coche une case cachée qui démasque le champ mot de passe voisin. */
function mdp_oeil(string $id): string
{
    return '<label class="mdp-oeil" for="' . e($id) . '" title="Afficher / masquer le mot de passe">'
         . '<span class="on">' . icon('eye') . '</span><span class="off">' . icon('eye-slash') . '</span>'
         . '<span class="sr-only">Afficher ou masquer le mot de passe</span></label>';
}
