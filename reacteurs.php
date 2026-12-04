<?php
/** reacteurs.php — Liste de ceux qui ont réagi à une publication (JSON), pour la fenêtre « Réactions ». */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/uploads.php';
require_once __DIR__ . '/includes/fil.php';
$u = require_role('etudiant', 'enseignant', 'admin');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$id = (int)get_str('id');
$lignes = fil_sur(function () use ($id) {
    $q = db()->prepare("SELECT r.type, r.user_id, u.nom, u.prenom, u.photo, u.role FROM fil_reactions r
        JOIN fil_posts p ON p.id = r.post_id AND p.supprime = 0 JOIN users u ON u.id = r.user_id
        WHERE r.post_id = ? AND u.statut <> 'suspendu' ORDER BY (r.user_id = ?) DESC, u.prenom LIMIT 300");
    $q->execute([$id, (int)$_SESSION['user']['id']]);
    return $q->fetchAll();
});
$items = [];
foreach ($lignes as $l) {
    $items[] = [
        'type' => $l['type'], 'emo' => FIL_REACTIONS[$l['type']] ?? '👍',
        'nom' => $l['prenom'] . ' ' . $l['nom'] . ((int)$l['user_id'] === (int)$_SESSION['user']['id'] ? ' (toi)' : ''),
        'avatar' => avatar($l), 'lien' => url('membre.php?id=' . (int)$l['user_id']),
        'role' => $l['role'] === 'enseignant' ? 'Enseignant' : '',
    ];
}
echo json_encode(['ok' => true, 'items' => $items, 'types' => (object)array_map(fn($e) => $e, FIL_REACTIONS)], JSON_UNESCAPED_UNICODE);
