<?php
/**
 * vues.php — Morceaux d'affichage réutilisés par plusieurs pages.
 */

/** Affiche un emploi du temps par jour. $avec_prof : montrer le professeur (étudiant) ou la classe (professeur). */
function afficher_emploi(array $seances, bool $avec_prof): void
{
    $groupes = grouper_par_jour($seances);
    if (!$groupes) {
        echo '<div class="card"><p class="vide">Aucune séance programmée pour le moment.</p></div>';
        return;
    }
    echo '<div class="edt">';
    foreach ($groupes as $jour => $liste) {
        $aujourdhui = $jour === jour_actuel();
        echo '<section class="jour' . ($aujourdhui ? ' today' : '') . '"><h3>' . e($jour)
           . ($aujourdhui ? ' <span class="badge badge-ok">Aujourd\'hui</span>' : '') . '</h3>';
        foreach ($liste as $s) {
            echo '<div class="seance"><b>' . e(heure_fr($s['heure_debut']) . ' – ' . heure_fr($s['heure_fin'])) . ' · ' . e($s['intitule']) . '</b>';
            echo '<div class="meta"><span>' . icon('book') . e($s['code']) . ' · ' . (int)$s['credits'] . ' crédits</span>';
            if ($s['salle']) echo '<span>' . icon('pin') . e($s['salle']) . '</span>';
            if ($avec_prof) {
                if (!empty($s['ens_nom'])) {
                    echo '<span>' . icon('user') . e(trim(($s['grade'] ? $s['grade'] . ' ' : '') . $s['ens_prenom'] . ' ' . mb_strtoupper($s['ens_nom']))) . '</span>';
                    if (!empty($s['ens_tel'])) echo '<span>' . icon('phone') . '<a href="tel:' . e($s['ens_tel']) . '">' . e($s['ens_tel']) . '</a></span>';
                    if (!empty($s['ens_email'])) echo '<span>' . icon('mail') . '<a href="mailto:' . e($s['ens_email']) . '">' . e($s['ens_email']) . '</a></span>';
                } else {
                    echo '<span>' . icon('user') . 'Enseignant à venir</span>';
                }
            } else {
                echo '<span>' . icon('users') . e($s['filiere_code'] . ' ' . $s['niveau']) . '</span>';
            }
            echo '</div></div>';
        }
        echo '</section>';
    }
    echo '</div>';
}

/** Affiche une liste de communiqués. $non_lus : ids des communiqués non lus (pour les mettre en évidence). */
function afficher_communiques(array $liste, array $non_lus = []): void
{
    if (!$liste) {
        echo '<div class="card"><p class="vide">Aucun communiqué pour le moment.</p></div>';
        return;
    }
    $libelle_cible = ['tous' => 'Tout le monde', 'etudiants' => 'Étudiants', 'enseignants' => 'Professeurs'];
    foreach ($liste as $c) {
        $nouveau = in_array((int)$c['id'], $non_lus, true);
        echo '<article class="comm' . ($c['urgent'] ? ' urgent' : '') . ($nouveau ? ' nouveau' : '') . '">';
        echo '<h3>' . e($c['titre']) . '</h3><div class="date">' . e(date('d/m/Y à H:i', strtotime($c['cree_le'])));
        if ($c['urgent']) echo ' <span class="badge badge-ko">Urgent</span>';
        if ($nouveau) echo ' <span class="badge badge-ok">Nouveau</span>';
        echo ' <span class="badge">' . e($libelle_cible[$c['cible']] ?? '') . '</span>';
        if (!empty($c['filiere_id'])) echo ' <span class="badge">Ma classe' . (empty($c['niveau']) ? ' (filière)' : '') . '</span>';
        if (!empty($c['auteur_role']) && $c['auteur_role'] === 'enseignant') echo ' <span class="badge">Responsable : ' . e($c['auteur_nom'] ?? '') . '</span>';
        if (!empty($c['auteur_role']) && $c['auteur_role'] === 'etudiant') echo ' <span class="badge">Délégué : ' . e($c['auteur_nom'] ?? '') . '</span>';
        echo '</div>';
        echo '<p>' . e($c['contenu']) . '</p></article>';
    }
}

/** Séances de la classe d'un étudiant, avec les coordonnées du professeur. */
function seances_etudiant(PDO $pdo, int $filiere_id, string $niveau): array
{
    $st = $pdo->prepare(
        'SELECT s.jour, s.heure_debut, s.heure_fin, s.salle, c.code, c.intitule, c.credits,
                t.grade, t.telephone AS ens_tel, u.nom AS ens_nom, u.prenom AS ens_prenom, u.email AS ens_email
         FROM emploi_du_temps s JOIN cours c ON c.id = s.cours_id
         LEFT JOIN enseignants t ON t.id = c.enseignant_id LEFT JOIN users u ON u.id = t.user_id
         WHERE c.filiere_id = ? AND c.niveau = ?'
    );
    $st->execute([$filiere_id, $niveau]);
    return $st->fetchAll();
}

/** Séances d'un professeur. */
function seances_enseignant(PDO $pdo, int $enseignant_id): array
{
    $st = $pdo->prepare(
        'SELECT s.jour, s.heure_debut, s.heure_fin, s.salle, c.code, c.intitule, c.credits, c.niveau, f.code AS filiere_code
         FROM emploi_du_temps s JOIN cours c ON c.id = s.cours_id JOIN filieres f ON f.id = c.filiere_id
         WHERE c.enseignant_id = ?'
    );
    $st->execute([$enseignant_id]);
    return $st->fetchAll();
}
