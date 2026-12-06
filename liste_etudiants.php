<?php
/**
 * liste_etudiants.php — Liste alphabétique des étudiants à télécharger (Excel/CSV) ou imprimer (PDF).
 * Qui voit quoi :
 *  - administrateur, secrétaire : toutes les filières, ou une seule ;
 *  - enseignant : les filières où il est responsable ou dont il enseigne un cours ;
 *  - délégué de classe : sa classe uniquement (ou sa filière).
 * Seuls les étudiants actifs sont listés.
 */
require_once __DIR__ . '/includes/auth.php';
$u = require_role('admin', 'secretaire', 'enseignant', 'etudiant');
$pdo = db();
$role = $u['role'];
$del = null;

// ---- Périmètre autorisé : liste de filières (null = toutes) ----
$autorisees = null;
unset($_SESSION['_cache']);
$resp_e = $role === 'etudiant' ? array_map('intval', array_column(filieres_du_responsable((int)$u['id']), 'id')) : [];
if ($role === 'etudiant' && $resp_e) {
    $autorisees = $resp_e;          // responsable étudiant : toute sa filière (comme un responsable)
} elseif ($role === 'etudiant') {
    $del = delegation_de((int)$u['id']);
    if (!$del) {
        journaliser('acces_refuse', 'liste_etudiants (non délégué)', (int)$u['id']);
        http_response_code(403);
        exit('<!doctype html><meta charset="utf-8"><body style="font-family:system-ui;padding:24px"><h2>Accès réservé</h2><p>Cette liste est réservée au délégué de classe, aux enseignants et à l\'administration.</p><p><a href="' . e(url('dashboard.php')) . '">Retour</a></p></body>');
    }
    $autorisees = [(int)$del['filiere_id']];
} elseif ($role === 'enseignant') {
    $ids = array_map('intval', array_column(filieres_du_responsable((int)$u['id']), 'id'));
    $st = $pdo->prepare('SELECT DISTINCT c.filiere_id FROM cours c JOIN enseignants t ON t.id = c.enseignant_id WHERE t.user_id = ?');
    $st->execute([$u['id']]);
    $ids = array_values(array_unique(array_merge($ids, array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)))));
    $autorisees = $ids;
}
if ($autorisees !== null && !$autorisees) {
    flash('err', 'Aucune filière ne t\'est rattachée pour le moment.');
    redirect('dashboard.php');
}

$sql_f = 'SELECT id, code, nom FROM filieres' . ($autorisees !== null ? ' WHERE id IN (' . implode(',', $autorisees) . ')' : '') . ' ORDER BY code';
$filieres = $pdo->query($sql_f)->fetchAll();

$mode_deleg = $role === 'etudiant' && !$resp_e;
// ---- Choix demandés (toujours re-validés contre le périmètre) ----
$fil = (int)($_GET['filiere'] ?? 0);
if ($fil > 0 && !in_array($fil, array_map('intval', array_column($filieres, 'id')), true)) $fil = 0;
$niv = in_array($_GET['niveau'] ?? '', NIVEAUX, true) ? $_GET['niveau'] : '';
$tri = ($_GET['tri'] ?? '') === 'filiere' ? 'filiere' : 'alpha';
$format = in_array($_GET['format'] ?? '', ['csv', 'imprimer'], true) ? $_GET['format'] : '';
if ($mode_deleg) {   // un délégué : sa classe (ou sa filière)
    $fil = (int)$del['filiere_id'];
    $niv = ($_GET['portee'] ?? 'classe') === 'filiere' ? '' : (string)$del['niveau'];
}
$voir_email = $role !== 'etudiant';

$where = "us.statut = 'actif'"; $par = [];
if ($fil > 0) { $where .= ' AND e.filiere_id = ?'; $par[] = $fil; }
elseif ($autorisees !== null) { $where .= ' AND e.filiere_id IN (' . implode(',', $autorisees) . ')'; }
if ($niv !== '') { $where .= ' AND e.niveau = ?'; $par[] = $niv; }
$ordre = $tri === 'filiere' ? 'f.code, e.niveau, us.nom, us.prenom' : 'us.nom, us.prenom';
$st = $pdo->prepare("SELECT e.matricule, us.nom, us.prenom, e.sexe, f.code AS filiere, e.niveau, e.telephone, us.email
    FROM etudiants e JOIN users us ON us.id = e.user_id JOIN filieres f ON f.id = e.filiere_id
    WHERE $where ORDER BY $ordre");
$st->execute($par);
$lignes = $st->fetchAll();

$portee_txt = ($fil > 0 ? ($filieres ? (array_column($filieres, 'code', 'id')[$fil] ?? '') : '') : 'Toutes les filières') . ($niv !== '' ? ' ' . $niv : '');
$portee_txt = trim($portee_txt);

if ($format === 'csv') {
    journaliser('export_liste_etudiants', $portee_txt . ' (' . count($lignes) . ')');
    $nom = 'etudiants_' . preg_replace('/[^A-Za-z0-9]+/', '_', $portee_txt) . '_' . date('Y-m-d') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $nom . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    $ent = ['N°', 'Matricule', 'Nom', 'Prénom', 'Sexe', 'Filière', 'Niveau', 'Téléphone'];
    if ($voir_email) $ent[] = 'Email';
    fputcsv($out, $ent, ';');
    $i = 0;
    foreach ($lignes as $r) {
        $i++;
        $l = [$i, $r['matricule'], mb_strtoupper($r['nom']), $r['prenom'], $r['sexe'], $r['filiere'], $r['niveau'], $r['telephone']];
        if ($voir_email) $l[] = $r['email'];
        // Protection contre l'injection de formules Excel
        $l = array_map(fn($v) => is_string($v) && $v !== '' && strpbrk($v[0], '=+-@') !== false ? "'" . $v : $v, $l);
        fputcsv($out, $l, ';');
    }
    exit;
}

$titre_page = 'Liste des étudiants';
if ($format === 'imprimer') {
    journaliser('impression_liste_etudiants', $portee_txt . ' (' . count($lignes) . ')');
    ?><!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Liste des étudiants — <?= e($portee_txt) ?></title>
<style>body{font:13px system-ui,Arial,sans-serif;margin:20px;color:#111}h1{font-size:18px;margin:0 0 4px}p{margin:0 0 12px;color:#444}table{border-collapse:collapse;width:100%}th,td{border:1px solid #999;padding:4px 7px;text-align:left}th{background:#eee}tr{break-inside:avoid}.bar{margin-bottom:14px}.bar a,.bar button{font:inherit;padding:7px 12px;border:1px solid #666;border-radius:6px;background:#fff;cursor:pointer;text-decoration:none;color:#111;margin-right:6px}@media print{.bar{display:none}body{margin:8mm}}</style></head><body>
<div class="bar"><button type="button" data-imprimer>Imprimer / Enregistrer en PDF</button><a href="<?= e(url('liste_etudiants.php')) ?>">Retour</a></div>
<h1>IUWAU — Liste des étudiants : <?= e($portee_txt) ?></h1>
<p><?= count($lignes) ?> étudiant(s) · classés par ordre alphabétique<?= $tri === 'filiere' ? ' dans chaque filière' : '' ?> · édité le <?= e(date('d/m/Y')) ?></p>
<table><thead><tr><th>N°</th><th>Matricule</th><th>Nom</th><th>Prénom(s)</th><th>Sexe</th><th>Filière</th><th>Niveau</th><th>Téléphone</th></tr></thead><tbody>
<?php $i = 0; foreach ($lignes as $r): $i++; ?><tr><td><?= $i ?></td><td><?= e($r['matricule']) ?></td><td><?= e(mb_strtoupper($r['nom'])) ?></td><td><?= e($r['prenom']) ?></td><td><?= e($r['sexe']) ?></td><td><?= e($r['filiere']) ?></td><td><?= e($r['niveau']) ?></td><td><?= e($r['telephone']) ?></td></tr><?php endforeach; ?>
</tbody></table><script src="<?= e(url('assets/app.js')) ?>" defer></script></body></html>
<?php
    exit;
}

require __DIR__ . '/includes/header.php';
$q = fn(array $x) => url('liste_etudiants.php?' . http_build_query(array_filter(['filiere' => $fil ?: null, 'niveau' => $niv ?: null, 'tri' => $tri] + $x)));
?>
<div class="card">
  <h2><?= icon('users') ?> Liste alphabétique des étudiants</h2>
  <p class="aide"><?= $role === 'admin' || $role === 'secretaire' ? 'Toutes les filières (ensemble ou séparément).' : (($role === 'enseignant' || $resp_e) ? 'Les filières où tu es responsable' . ($role === 'enseignant' ? ' ou enseignant' : '') . '.' : 'Ta classe.') ?> Seuls les étudiants actifs apparaissent.</p>
  <?php if (!$mode_deleg): ?>
  <form method="get" class="toolbar">
    <div><label>Filière</label><select name="filiere"><option value="0"><?= count($filieres) > 1 ? 'Toutes (confondues)' : 'Toutes' ?></option><?php foreach ($filieres as $f): ?><option value="<?= (int)$f['id'] ?>" <?= $fil === (int)$f['id'] ? 'selected' : '' ?>><?= e($f['code'] . ' — ' . $f['nom']) ?></option><?php endforeach; ?></select></div>
    <div><label>Niveau</label><select name="niveau"><option value="">Tous</option><?php foreach (NIVEAUX as $nv): ?><option <?= $niv === $nv ? 'selected' : '' ?>><?= e($nv) ?></option><?php endforeach; ?></select></div>
    <div><label>Classement</label><select name="tri"><option value="alpha" <?= $tri === 'alpha' ? 'selected' : '' ?>>A → Z (tout mélangé)</option><option value="filiere" <?= $tri === 'filiere' ? 'selected' : '' ?>>Par filière puis A → Z</option></select></div>
    <div class="fit"><button class="btn btn-light" type="submit">Afficher</button></div>
  </form>
  <?php endif; ?>
  <p><b><?= count($lignes) ?></b> étudiant(s) — <?= e($portee_txt) ?></p>
  <div class="btn-row">
    <a class="btn" href="<?= e($q(['format' => 'csv'] + ($mode_deleg ? ['portee' => $_GET['portee'] ?? 'classe'] : []))) ?>"><?= icon('download') ?> Télécharger (Excel)</a>
    <a class="btn btn-light" href="<?= e($q(['format' => 'imprimer'] + ($mode_deleg ? ['portee' => $_GET['portee'] ?? 'classe'] : []))) ?>"><?= icon('file') ?> Version imprimable (PDF)</a>
  </div>
</div>
<div class="card"><div class="table-wrap"><table class="stack"><thead><tr><th>N°</th><th>Matricule</th><th>Nom</th><th>Prénom(s)</th><th>Filière</th><th>Niveau</th></tr></thead><tbody>
<?php $i = 0; foreach (array_slice($lignes, 0, 200) as $r): $i++; ?><tr><td data-label="N°"><?= $i ?></td><td data-label="Matricule"><?= e($r['matricule']) ?></td><td data-label="Nom"><?= e(mb_strtoupper($r['nom'])) ?></td><td data-label="Prénom(s)"><?= e($r['prenom']) ?></td><td data-label="Filière"><?= e($r['filiere']) ?></td><td data-label="Niveau"><?= e($r['niveau']) ?></td></tr><?php endforeach; ?>
<?php if (!$lignes): ?><tr><td colspan="6" class="vide">Aucun étudiant.</td></tr><?php endif; ?>
</tbody></table></div><?php if (count($lignes) > 200): ?><p class="muted">Aperçu des 200 premiers : le fichier téléchargé contient la liste complète.</p><?php endif; ?></div>
<?php require __DIR__ . '/includes/footer.php';
