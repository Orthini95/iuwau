<?php
/**
 * appareil.php — « Comptes sur cet appareil », comme Facebook : après une déconnexion, le profil de l'étudiant (ou du professeur)
 * reste affiché sur la page d'accueil ; il suffit de retaper le mot de passe. Un ami peut aussi « ajouter un compte ».
 * Le cookie ne contient que des numéros de compte, signés (aucun nom, aucun mot de passe). Le mot de passe est TOUJOURS redemandé.
 */
const COOKIE_COMPTES = 'IUWAUCPT';

function appareil_cle(): string { return hash('sha256', DB_HOST . '|' . DB_NAME . '|' . DB_PASS . '|iuwau-appareil'); }

/** Numéros de comptes mémorisés sur cet appareil (cookie vérifié). */
function appareil_ids(): array
{
    $v = (string)($_COOKIE[COOKIE_COMPTES] ?? '');
    if (!preg_match('/^([0-9,]{1,60})\.([a-f0-9]{64})$/', $v, $m)) return [];
    if (!hash_equals(hash_hmac('sha256', $m[1], appareil_cle()), $m[2])) return [];
    return array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', $m[1]))))), 0, 4);
}

function appareil_ecrire(array $ids): void
{
    if (headers_sent()) return;
    $ids = array_slice(array_values(array_unique($ids)), 0, 4);
    $liste = implode(',', $ids);
    $val = $liste === '' ? '' : $liste . '.' . hash_hmac('sha256', $liste, appareil_cle());
    $_COOKIE[COOKIE_COMPTES] = $val;
    setcookie(COOKIE_COMPTES, $val, ['expires' => $liste === '' ? time() - 3600 : time() + 365 * 86400, 'path' => '/', 'secure' => est_https(), 'httponly' => true, 'samesite' => 'Lax']);
}

function appareil_ajouter(int $id): void { appareil_ecrire(array_merge([$id], array_diff(appareil_ids(), [$id]))); }
function appareil_retirer(int $id): void { appareil_ecrire(array_values(array_diff(appareil_ids(), [$id]))); }

/** Profils à afficher : [id, nom, prenom, photo, role, email] (comptes actifs, étudiants et professeurs seulement). */
function appareil_comptes(): array
{
    $ids = appareil_ids();
    if (!$ids) return [];
    $st = db()->query("SELECT id, nom, prenom, photo, role, email FROM users WHERE id IN (" . implode(',', array_map('intval', $ids)) . ") AND role IN ('etudiant','enseignant') AND statut <> 'suspendu'");
    $par = [];
    foreach ($st->fetchAll() as $u) $par[(int)$u['id']] = $u;
    $r = [];
    foreach ($ids as $i) if (isset($par[$i])) $r[] = $par[$i];
    return $r;
}
