<?php
/** push.php — Abonnement aux notifications du téléphone (JSON). GET ?info=1 : clé publique + jeton ; POST : abonner / desabonner / tester. */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/webpush.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function pj(array $d, int $code = 200): never { http_response_code($code); if (langue() === 'en' && isset($d['erreur']) && is_string($d['erreur'])) $d['erreur'] = i18n_texte($d['erreur'], i18n_dico()); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }
if (empty($_SESSION['user'])) pj(['ok' => false, 'erreur' => 'connexion'], 401);
$u = $_SESSION['user'];
try {
    if (!wp_disponible()) pj(['ok' => false, 'erreur' => 'Ce serveur ne gère pas les notifications téléphone.'], 503);
    wp_table();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        pj(['ok' => true, 'cle' => wp_cle_publique_b64(), 'csrf' => csrf_token(), 'nb' => (int)db()->query('SELECT COUNT(*) FROM push_abonnements WHERE user_id = ' . (int)$u['id'])->fetchColumn()]);
    }
    $a = post('action'); $pdo = db();
    if ($a === 'abonner') {
        $ep = (string)($_POST['endpoint'] ?? ''); $k = (string)($_POST['p256dh'] ?? ''); $au = (string)($_POST['auth'] ?? '');
        if (!preg_match('#^https://[^\s]{10,1000}$#', $ep) || strlen(wp_b64d($k)) !== 65 || strlen(wp_b64d($au)) < 8) pj(['ok' => false, 'erreur' => 'Abonnement invalide.'], 422);
        $n = $pdo->prepare('SELECT COUNT(*) FROM push_abonnements WHERE user_id = ? AND hash <> ?'); $h = hash('sha256', $ep); $n->execute([$u['id'], $h]);
        if ($n->fetchColumn() >= 6) $pdo->prepare('DELETE FROM push_abonnements WHERE user_id = ? ORDER BY id ASC LIMIT 1')->execute([$u['id']]);
        $pdo->prepare('INSERT INTO push_abonnements (user_id, hash, endpoint, p256dh, auth, appareil) VALUES (?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), endpoint = VALUES(endpoint), p256dh = VALUES(p256dh), auth = VALUES(auth), appareil = VALUES(appareil), echecs = 0')
            ->execute([$u['id'], $h, $ep, $k, $au, mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 160)]);
        pj(['ok' => true]);
    }
    if ($a === 'desabonner') {
        $ep = (string)($_POST['endpoint'] ?? '');
        if ($ep !== '') $pdo->prepare('DELETE FROM push_abonnements WHERE user_id = ? AND hash = ?')->execute([$u['id'], hash('sha256', $ep)]);
        else $pdo->prepare('DELETE FROM push_abonnements WHERE user_id = ?')->execute([$u['id']]);
        pj(['ok' => true]);
    }
    if ($a === 'tester') {
        $lim = $pdo->prepare("SELECT COUNT(*) FROM journal WHERE user_id = ? AND action = 'test_push' AND cree_le > DATE_SUB(NOW(), INTERVAL 1 MINUTE)");
        try { $lim->execute([$u['id']]); if ($lim->fetchColumn() >= 3) pj(['ok' => false, 'erreur' => 'Doucement : réessaie dans une minute.'], 429); } catch (Throwable $e) {}
        journaliser('test_push', '');
        $n = push_envoyer((int)$u['id'], 'IUWAU', 'Les notifications fonctionnent sur ce téléphone ✅', 'notifications.php');
        pj(['ok' => $n > 0, 'envoyes' => $n, 'erreur' => $n > 0 ? '' : 'Aucun envoi accepté : réactive les notifications puis réessaie.']);
    }
    pj(['ok' => false, 'erreur' => 'Action inconnue.'], 400);
} catch (Throwable $e) {
    pj(['ok' => false, 'erreur' => 'Erreur technique.'], 500);
}
