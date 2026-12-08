<?php
/**
 * i18n.php — Langue de l'interface : français (par défaut) ou anglais.
 *
 * Méthode simple et stable : le site est écrit en français ; quand l'utilisateur choisit l'anglais,
 * la page finie est traduite à la sortie à l'aide des dictionnaires includes/i18n/*.tsv
 * (texte exact -> traduction, plus quelques règles pour les phrases à nombres/noms).
 * Ce qui n'est pas dans le dictionnaire reste en français : rien ne casse, et on complète le dictionnaire au fil du temps.
 * Les contenus écrits par les utilisateurs (publications, messages…) ne sont jamais traduits.
 */

function langue(): string
{
    static $l = null;
    if ($l === null) $l = (($_COOKIE['iuwau_lang'] ?? '') === 'en') ? 'en' : 'fr';
    return $l;
}

/** Lien qui bascule la langue en restant sur la même page. */
function langue_lien(): string
{
    $uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
    $uri = preg_replace('/([?&])lang=[a-z]{2}(&|$)/', '$1', $uri);
    $uri = rtrim($uri, '?&');
    return $uri . (strpos($uri, '?') === false ? '?' : '&') . 'lang=' . (langue() === 'en' ? 'fr' : 'en');
}

/** ?lang=en|fr : mémorise le choix (cookie 1 an) puis revient sur la page sans le paramètre. */
function langue_choisir(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || !isset($_GET['lang'])) return;
    $l = $_GET['lang'] === 'en' ? 'en' : 'fr';
    setcookie('iuwau_lang', $l, ['expires' => time() + 31536000, 'path' => '/', 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
    $uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
    $uri = preg_replace('/([?&])lang=[^&]*(&|$)/', '$1', $uri);
    $uri = rtrim($uri, '?&');
    if ($uri === '' || $uri[0] !== '/' || strpos($uri, '//') === 0) $uri = '/';
    header('Location: ' . $uri, true, 303);
    exit;
}

function i18n_dico(): array
{
    static $d = null;
    if ($d !== null) return $d;
    $d = ['mots' => [], 'regles' => [], 'frag' => []];
    $dir = __DIR__ . '/i18n/';
    foreach (glob($dir . 'en_*.tsv') ?: [] as $f) {
        $est_regles = substr($f, -strlen('en_regles.tsv')) === 'en_regles.tsv';
        foreach (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $ligne) {
            $p = explode("\t", $ligne, 2);
            if (count($p) !== 2 || $p[0] === '') continue;
            if ($est_regles) $d['regles'][] = $p; else $d['mots'][str_replace("\u{2019}", "'", $p[0])] = $p[1];
        }
    }
    foreach ($d['mots'] as $fr => $en) if (mb_strlen($fr) >= 16) $d['frag'][$fr] = $en;
    uksort($d['frag'], fn($a, $b) => strlen($b) <=> strlen($a));
    return $d;
}

const I18N_MOIS = ['JANV.' => 'JAN', 'FÉVR.' => 'FEB', 'MARS' => 'MAR', 'AVR.' => 'APR', 'MAI' => 'MAY', 'JUIN' => 'JUN', 'JUIL.' => 'JUL', 'AOÛT' => 'AUG', 'SEPT.' => 'SEP', 'OCT.' => 'OCT', 'NOV.' => 'NOV', 'DÉC.' => 'DEC'];

function i18n_texte(string $t, array $d): string
{
    $n = str_replace("\u{2019}", "'", preg_replace('/\s+/u', ' ', trim($t)));
    if ($n === '' || !preg_match('/\p{L}/u', $n)) return $t;
    if (isset($d['mots'][$n])) return $d['mots'][$n];
    if (strlen($n) > 3) {
        foreach ($d['regles'] as [$re, $rep]) {
            $r = @preg_replace($re, $rep, $n, 1, $nb);
            if ($nb) return i18n_mots(i18n_mots_partiels($r, $d));
        }
    }
    // « 3 DÉC., 01:14 » -> « 3 DEC, 01:14 »
    if (preg_match('/^(\d{1,2}) (JANV\.|FÉVR\.|MARS|AVR\.|MAI|JUIN|JUIL\.|AOÛT|SEPT\.|OCT\.|NOV\.|DÉC\.)(, .*)?$/u', $n, $m)) return $m[1] . ' ' . I18N_MOIS[$m[2]] . ($m[3] ?? '');
    // « A · B · C » : chaque morceau est traduit séparément
    if (strpos($n, ' · ') !== false) {
        $ch = false; $parts = explode(' · ', $n);
        foreach ($parts as $k => $pt) { $x = i18n_texte($pt, $d); if ($x !== $pt) { $parts[$k] = $x; $ch = true; } }
        if ($ch) return implode(' · ', $parts);
    }
    foreach ([' → ', ' — '] as $sep) {
        if (strpos($n, $sep) === false) continue;
        $ch = false; $parts = explode($sep, $n);
        foreach ($parts as $k => $pt) { $x = i18n_texte($pt, $d); if ($x !== $pt) { $parts[$k] = $x; $ch = true; } }
        if ($ch) return implode($sep, $parts);
    }
    // Phrase construite avec des valeurs variables : on traduit les morceaux connus (clés assez longues pour ne pas toucher au texte des utilisateurs)
    if (strlen($n) >= 14 && $d['frag']) {
        $x = strtr($n, $d['frag']);
        if ($x !== $n) return i18n_mots($x);
    }
    // dernier recours : phrase à nombres contenant des mots courants du site
    if (preg_match('/\d/', $n)) { $x = i18n_mots($n); if ($x !== $n) return $x; }
    if (strpos($n, ' ') !== false && preg_match('/^Matricule (\S+)$/u', $n, $m)) return 'ID ' . $m[1];
    return $t;
}

/** Après une règle : traduit ce qui reste (noms de filières, etc.) sans toucher aux morceaux déjà en anglais. */
function i18n_mots_partiels(string $r, array $d): string
{
    return strtr($r, $d['frag']);
}

/** Petits mots courants dans une phrase déjà en partie traduite (jamais appliqué au texte brut des utilisateurs). */
function i18n_mots(string $t): string
{
    static $m = null;
    if ($m === null) $m = [
        '/\bpar semaine\b/u' => 'per week', '/\bétudiants\b/u' => 'students', '/\bétudiant\(s\)/u' => 'student(s)', '/\bprofesseur\(s\)/u' => 'teacher(s)', '/\bpaiement\(s\)/u' => 'payment(s)', '/\bséance\(s\)/u' => 'session(s)', '/\bdéclaré\(s\)/u' => 'declared', '/\bconcerné\(s\)/u' => 'concerned', '/\bévénement\(s\)/u' => 'event(s)', '/\bde la filière\b/u' => 'of the program', '/\bde la classe\b/u' => 'of the class', '/\bétudiant\(e\)/u' => 'student', '/\bétudiant\b/u' => 'student', '/\bétudiante\b/u' => 'student',
        '/\bprofesseurs?\b/u' => 'teacher', '/\bsemaines\b/u' => 'weeks', '/\bjours\b/u' => 'days', '/\bheures\b/u' => 'hours',
        '/\best déjà occupée\b/u' => 'is already booked', '/\best déjà prise\b/u' => 'is already taken', '/\best en retard\b/u' => 'is late',
        '/\best maintenant visible sur le site officiel\b/u' => 'is now visible on the official site', '/\best à payer aujourd\'hui\b/u' => 'is due today',
        '/\bdans (\d+) jours?\b/u' => 'in $1 days', '/\bau titre de l\'année académique\b/u' => 'for the academic year',
        '/\bpour toi en ce moment\b/u' => 'for you right now', '/\bLe professeur doit d\'abord ouvrir le pointage de son cours\b/u' => 'The teacher must first open the attendance of their course',
        '/\bcours\b/u' => 'course', '/\bclasse\b/u' => 'class', '/\bfilière\b/u' => 'program', '/\bet\b/u' => 'and', '/\bou\b/u' => 'or', '/\bpar\b/u' => 'by',
    ];
    return preg_replace(array_keys($m), array_values($m), $t);
}

/** Callback de ob_start : traduit le HTML complet de la page. */
function i18n_sortie(string $html): string
{
    if (strlen($html) < 20 || ($html[0] !== '<' && stripos($html, '<html') === false)) return $html;   // pas du HTML (JSON, fichier…)
    $d = i18n_dico();
    $morceaux = preg_split('/(<!--.*?-->|<[^>]+>)/s', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    $saute = false;
    $attrs = '/\b(placeholder|title|aria-label|alt|data-confirm|data-titre|data-oui|data-ok|data-non)="([^"]*)"/u';
    foreach ($morceaux as $i => $m) {
        if ($m === '') continue;
        if ($m[0] === '<') {
            if (preg_match('/^<(script|style|textarea)\b/i', $m)) $saute = strtolower($m[1] ?? '') === '' ? true : true;
            if (preg_match('/^<\/(script|style|textarea)\b/i', $m)) $saute = false;
            if (strncmp($m, '<!--', 4) === 0) continue;
            if (stripos($m, '<html') === 0) $morceaux[$i] = preg_replace('/lang="fr"/', 'lang="en"', $m, 1);
            elseif (strpos($m, '="') !== false) {
                $morceaux[$i] = preg_replace_callback($attrs, function ($a) use ($d) {
                    $v = html_entity_decode($a[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    $tr = i18n_texte($v, $d);
                    return $tr === $v ? $a[0] : $a[1] . '="' . htmlspecialchars($tr, ENT_QUOTES, 'UTF-8') . '"';
                }, $morceaux[$i]);
                if (preg_match('/^<input\b[^>]*type="(submit|button)"/i', $m)) {
                    $morceaux[$i] = preg_replace_callback('/\bvalue="([^"]*)"/u', function ($a) use ($d) {
                        $v = html_entity_decode($a[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                        $tr = i18n_texte($v, $d);
                        return $tr === $v ? $a[0] : 'value="' . htmlspecialchars($tr, ENT_QUOTES, 'UTF-8') . '"';
                    }, $morceaux[$i]);
                }
            }
            continue;
        }
        if ($saute || trim($m) === '') continue;
        $v = html_entity_decode($m, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $tr = i18n_texte($v, $d);
        if ($tr !== $v) {
            preg_match('/^(\s*).*?(\s*)$/su', $m, $esp);
            $morceaux[$i] = ($esp[1] ?? '') . htmlspecialchars($tr, ENT_QUOTES, 'UTF-8') . ($esp[2] ?? '');
        }
    }
    return implode('', $morceaux);
}

/** À appeler tout en haut d'une page HTML complète. */
function i18n_demarrer(): void
{
    static $fait = false;
    if ($fait || langue() !== 'en') return;
    $fait = true;
    ob_start('i18n_sortie');
}
