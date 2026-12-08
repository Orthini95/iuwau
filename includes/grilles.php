<?php
/**
 * grilles.php — Saisie des notes et fiches de présence.
 * Utilisé à la fois par l'espace professeur (ses cours) et l'administrateur (tous les cours).
 */
require_once __DIR__ . '/helpers.php';

/**
 * Cours que l'utilisateur a le droit de gérer.
 *  - admin : tous
 *  - professeur, usage « notes » : uniquement ses propres cours
 *  - professeur, usage « presences » : ses cours + tous les cours des filières dont il est RESPONSABLE
 *    (c'est le responsable de filière qui fait l'appel et la surveillance).
 */
function cours_autorises(PDO $pdo, array $u, string $usage = 'notes'): array
{
    unset($_SESSION['_cache']);   // autorisation : pas de cache
    $sql = 'SELECT c.id, c.code, c.intitule, c.filiere_id, c.niveau, c.semestre, f.code AS filiere_code
            FROM cours c JOIN filieres f ON f.id = c.filiere_id';
    $params = [];
    if ($u['role'] === 'enseignant') {
        $sql .= ' WHERE (c.enseignant_id = ?';
        $params[] = enseignant_id_connecte();
        if ($usage === 'presences' && ($fils = filieres_du_responsable((int)$u['id']))) {
            $sql .= ' OR c.filiere_id IN (' . implode(',', array_map('intval', array_column($fils, 'id'))) . ')';
        }
        $sql .= ')';
    }
    $st = $pdo->prepare($sql . ' ORDER BY f.code, c.niveau, c.code');
    $st->execute($params);
    return $st->fetchAll();
}

/** Liste déroulante de choix du cours (formulaire GET). */
function select_cours(array $cours_list, int $cours_id, bool $avec_date = false, string $date = ''): void
{
    echo '<div class="card"><form method="get" class="toolbar"><div><label for="cours">Cours</label><select id="cours" name="cours">';
    echo '<option value="0">— Choisir un cours —</option>';
    foreach ($cours_list as $c) {
        echo '<option value="' . (int)$c['id'] . '" ' . sel($cours_id, $c['id']) . '>'
           . e($c['filiere_code'] . ' ' . $c['niveau'] . ' · ' . $c['code'] . ' — ' . $c['intitule']) . '</option>';
    }
    echo '</select></div>';
    if ($avec_date) {
        echo '<div><label for="date">Date de la séance</label><input type="date" id="date" name="date" value="' . e($date) . '"></div>';
    }
    echo '<div class="fit"><button class="btn" type="submit">Afficher</button></div></form>';
    if (!$cours_list) echo '<p class="vide">Aucun cours disponible.</p>';
    echo '</div>';
}

/** Trouve un cours dans la liste autorisée (sécurité : on ne fait jamais confiance à l'id seul). */
function trouver_cours(array $cours_list, int $id): ?array
{
    foreach ($cours_list as $c) {
        if ((int)$c['id'] === $id) return $c;
    }
    return null;
}

/** Étudiants de la classe d'un cours. */
function etudiants_du_cours(PDO $pdo, array $cours): array
{
    $st = $pdo->prepare(
        'SELECT e.id, e.matricule, u.nom, u.prenom FROM etudiants e JOIN users u ON u.id = e.user_id
         WHERE e.filiere_id = ? AND e.niveau = ? ORDER BY u.nom, u.prenom'
    );
    $st->execute([$cours['filiere_id'], $cours['niveau']]);
    return $st->fetchAll();
}

// ---------------- NOTES ----------------
function enregistrer_notes(PDO $pdo, array $cours): void
{
    $cc  = $_POST['cc'] ?? [];
    $exm = $_POST['examen'] ?? [];
    $ids = array_map(fn($e) => (int)$e['id'], etudiants_du_cours($pdo, $cours));   // seuls les étudiants de la classe sont acceptés
    $pdo->beginTransaction();
    try {
        $existe = $pdo->prepare('SELECT id FROM notes WHERE etudiant_id = ? AND cours_id = ?');
        $maj = $pdo->prepare('UPDATE notes SET note_cc = ?, note_examen = ? WHERE id = ?');
        $ins = $pdo->prepare('INSERT INTO notes (etudiant_id, cours_id, note_cc, note_examen) VALUES (?,?,?,?)');
        foreach ($ids as $id) {
            $n_cc  = lire_note((string)(is_array($cc) ? ($cc[$id] ?? '') : ''));
            $n_exm = lire_note((string)(is_array($exm) ? ($exm[$id] ?? '') : ''));
            $existe->execute([$id, $cours['id']]);
            if ($ligne = $existe->fetchColumn()) {
                $maj->execute([$n_cc, $n_exm, $ligne]);
            } else {
                $ins->execute([$id, $cours['id'], $n_cc, $n_exm]);
            }
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

function afficher_grille_notes(PDO $pdo, array $cours): void
{
    $st = $pdo->prepare(
        'SELECT e.id, e.matricule, u.nom, u.prenom, n.note_cc, n.note_examen
         FROM etudiants e JOIN users u ON u.id = e.user_id
         LEFT JOIN notes n ON n.etudiant_id = e.id AND n.cours_id = ?
         WHERE e.filiere_id = ? AND e.niveau = ? ORDER BY u.nom, u.prenom'
    );
    $st->execute([$cours['id'], $cours['filiere_id'], $cours['niveau']]);
    $etudiants = $st->fetchAll();

    echo '<div class="card"><h2>' . e($cours['code'] . ' — ' . $cours['intitule']) . '</h2>';
    echo '<p class="aide">Notes sur 20 (virgule acceptée). Moyenne = contrôle continu × ' . (int)(POIDS_CC * 100) . ' % + examen × ' . (int)(POIDS_EXAMEN * 100) . ' %. Laisse vide une note qui n\'existe pas encore.</p>';
    if (!$etudiants) {
        echo '<p class="vide">Aucun étudiant inscrit dans cette classe.</p></div>';
        return;
    }
    echo '<form method="post">' . csrf_field() . '<input type="hidden" name="cours_id" value="' . (int)$cours['id'] . '">';
    echo '<div class="table-wrap"><table class="stack"><thead><tr><th>Matricule</th><th>Étudiant</th><th>Contrôle continu</th><th>Examen</th><th>Moyenne</th></tr></thead><tbody>';
    foreach ($etudiants as $et) {
        $moy = moyenne_cours($et['note_cc'], $et['note_examen']);
        echo '<tr><td data-label="Matricule">' . e($et['matricule']) . '</td>'
           . '<td data-label="Étudiant"><b>' . e($et['nom']) . '</b> ' . e($et['prenom']) . '</td>'
           . '<td data-label="CC"><input class="note" type="number" inputmode="decimal" step="0.25" min="0" max="20" name="cc[' . (int)$et['id'] . ']" value="' . e($et['note_cc'] ?? '') . '"></td>'
           . '<td data-label="Examen"><input class="note" type="number" inputmode="decimal" step="0.25" min="0" max="20" name="examen[' . (int)$et['id'] . ']" value="' . e($et['note_examen'] ?? '') . '"></td>'
           . '<td data-label="Moyenne">' . ($moy !== null ? '<b>' . e(nombre_fr($moy)) . '</b>' : '—') . '</td></tr>';
    }
    echo '</tbody></table></div><p class="mt"><button class="btn" type="submit">' . icon('check') . ' Enregistrer les notes</button></p></form></div>';
}

// ---------------- PRÉSENCES ----------------
function enregistrer_presences(PDO $pdo, array $cours, string $date, int $user_id): void
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !strtotime($date)) {
        throw new RuntimeException('Date invalide.');
    }
    $statuts = $_POST['statut'] ?? [];
    $ids = array_map(fn($e) => (int)$e['id'], etudiants_du_cours($pdo, $cours));
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT id FROM fiches_presence WHERE cours_id = ? AND date_seance = ?');
        $st->execute([$cours['id'], $date]);
        $fiche = (int)$st->fetchColumn();
        if (!$fiche) {
            $pdo->prepare('INSERT INTO fiches_presence (cours_id, date_seance, cree_par) VALUES (?,?,?)')->execute([$cours['id'], $date, $user_id]);
            $fiche = (int)$pdo->lastInsertId();
        }
        $existe = $pdo->prepare('SELECT id FROM presences WHERE fiche_id = ? AND etudiant_id = ?');
        $maj = $pdo->prepare('UPDATE presences SET statut = ? WHERE id = ?');
        $ins = $pdo->prepare('INSERT INTO presences (fiche_id, etudiant_id, statut) VALUES (?,?,?)');
        foreach ($ids as $id) {
            $s = is_array($statuts) ? ($statuts[$id] ?? 'present') : 'present';
            if (!isset(STATUTS_PRESENCE[$s])) $s = 'present';
            $existe->execute([$fiche, $id]);
            if ($ligne = $existe->fetchColumn()) $maj->execute([$s, $ligne]);
            else $ins->execute([$fiche, $id, $s]);
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

/** Lignes (étudiant + statut éventuel) d'une séance. */
function lignes_presence(PDO $pdo, array $cours, string $date): array
{
    $st = $pdo->prepare(
        'SELECT e.id, e.matricule, u.nom, u.prenom, p.statut
         FROM etudiants e JOIN users u ON u.id = e.user_id
         LEFT JOIN fiches_presence f ON f.cours_id = ? AND f.date_seance = ?
         LEFT JOIN presences p ON p.fiche_id = f.id AND p.etudiant_id = e.id
         WHERE e.filiere_id = ? AND e.niveau = ? ORDER BY u.nom, u.prenom'
    );
    $st->execute([$cours['id'], $date, $cours['filiere_id'], $cours['niveau']]);
    return $st->fetchAll();
}

function afficher_grille_presences(PDO $pdo, array $cours, string $date): void
{
    $lignes = lignes_presence($pdo, $cours, $date);
    $existe = false;
    foreach ($lignes as $l) if ($l['statut'] !== null) $existe = true;

    echo '<div class="card"><h2>' . e($cours['code'] . ' — ' . $cours['intitule']) . '</h2>';
    echo '<p class="aide">Séance du ' . e(date_fr($date)) . ($existe ? ' · fiche déjà enregistrée (tu peux la corriger).' : ' · nouvelle fiche : tout le monde est « Présent » par défaut.') . '</p>';
    if (!$lignes) {
        echo '<p class="vide">Aucun étudiant inscrit dans cette classe.</p></div>';
        return;
    }
    echo '<form method="post">' . csrf_field() . '<input type="hidden" name="cours_id" value="' . (int)$cours['id'] . '"><input type="hidden" name="date" value="' . e($date) . '">';
    echo '<div class="row-list">';
    foreach ($lignes as $l) {
        $courant = $l['statut'] ?? 'present';
        echo '<div class="row-item"><div class="who"><b>' . e(mb_strtoupper($l['nom']) . ' ' . $l['prenom']) . '</b><small>' . e($l['matricule']) . '</small></div><div class="seg">';
        foreach (STATUTS_PRESENCE as $cle => $lib) {
            $id = 'p' . (int)$l['id'] . '_' . $cle;
            echo '<input class="s-' . $cle . '" type="radio" id="' . $id . '" name="statut[' . (int)$l['id'] . ']" value="' . $cle . '"' . ($courant === $cle ? ' checked' : '') . '>'
               . '<label for="' . $id . '">' . e($lib) . '</label>';
        }
        echo '</div></div>';
    }
    echo '</div><div class="btn-row mt"><button class="btn" type="submit">' . icon('check') . ' Enregistrer la fiche</button>'
       . '<a class="btn btn-light" href="' . e(url('pdf/fiche_presence.php?cours=' . (int)$cours['id'] . '&date=' . urlencode($date))) . '">' . icon('download') . ' Fiche PDF</a></div></form></div>';
}

/** Historique des fiches d'un cours. */
function afficher_historique_fiches(PDO $pdo, array $cours): void
{
    $st = $pdo->prepare(
        "SELECT f.date_seance,
                SUM(p.statut = 'present') AS nb_p, SUM(p.statut = 'absent') AS nb_a,
                SUM(p.statut = 'retard') AS nb_r, SUM(p.statut = 'excuse') AS nb_e
         FROM fiches_presence f LEFT JOIN presences p ON p.fiche_id = f.id
         WHERE f.cours_id = ? GROUP BY f.id, f.date_seance ORDER BY f.date_seance DESC LIMIT 15"
    );
    $st->execute([$cours['id']]);
    $fiches = $st->fetchAll();
    echo '<div class="card"><h2>' . icon('clock') . ' Fiches déjà enregistrées</h2>';
    if (!$fiches) {
        echo '<p class="vide">Aucune fiche pour ce cours.</p></div>';
        return;
    }
    echo '<div class="table-wrap"><table class="stack"><thead><tr><th>Date</th><th>Présents</th><th>Absents</th><th>Retards</th><th>Excusés</th><th></th></tr></thead><tbody>';
    foreach ($fiches as $f) {
        echo '<tr><td data-label="Date"><b>' . e(date_fr($f['date_seance'])) . '</b></td><td data-label="Présents">' . (int)$f['nb_p'] . '</td><td data-label="Absents">' . (int)$f['nb_a']
           . '</td><td data-label="Retards">' . (int)$f['nb_r'] . '</td><td data-label="Excusés">' . (int)$f['nb_e'] . '</td><td class="actions">'
           . '<a class="btn btn-sm btn-gris" href="?cours=' . (int)$cours['id'] . '&date=' . e($f['date_seance']) . '">Ouvrir</a> '
           . '<a class="btn btn-sm btn-light" href="' . e(url('pdf/fiche_presence.php?cours=' . (int)$cours['id'] . '&date=' . $f['date_seance'])) . '">PDF</a></td></tr>';
    }
    echo '</tbody></table></div></div>';
}
