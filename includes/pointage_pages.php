<?php
/** pointage_pages.php — Pages du pointage : séance (prof/admin), scanner (étudiant/prof), salles et affiches (admin). */

/** L'utilisateur peut-il gérer cette séance (voir la liste, marquer à la main, annuler) ? */
function peut_gerer_seance(PDO $pdo, array $u, array $s): bool
{
    if ($u['role'] === 'admin' || (int)$s['cree_par'] === (int)$u['id']) return true;
    if ($u['role'] === 'enseignant' && $s['cours_id']) {   // responsable de la filière du cours
        require_once __DIR__ . '/grilles.php';
        return trouver_cours(cours_autorises($pdo, $u, 'presences'), (int)$s['cours_id']) !== null;
    }
    return false;
}

function badge_statut_pointage(string $statut): string
{
    return '<span class="badge ' . ($statut === 'retard' ? 'badge-warn' : 'badge-ok') . '">' . ($statut === 'retard' ? 'Retard' : 'À l\'heure') . '</span>';
}

/**
 * Page « Pointage QR » du professeur / de l'administrateur :
 * choisir cours + salle → le code du jour s'affiche → liste en direct, marquage manuel, annulation.
 */
function page_qr_enseignant(array $u, string $retour, bool $avec_enseignants): void
{
    require_once __DIR__ . '/grilles.php';
    $pdo = db();
    $autorises = cours_autorises($pdo, $u, 'presences');
    $sid = (int)($_GET['s'] ?? 0);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            $act = post('action');
            if ($act === 'ouvrir') {
                $salle = (int)post('salle_id') ?: null;
                if ($salle !== null) {
                    $st = $pdo->prepare('SELECT COUNT(*) FROM salles WHERE id = ? AND actif = 1');
                    $st->execute([$salle]);
                    if (!$st->fetchColumn()) throw new RuntimeException('Salle introuvable.');
                }
                if ($avec_enseignants && post('cible') === 'enseignants') {
                    $nid = ouvrir_seance($pdo, (int)$u['id'], null, $salle, 'enseignants', 'Arrivée des enseignants — ' . date('d/m/Y'));
                } else {
                    $c = trouver_cours($autorises, (int)post('cours_id'));
                    if (!$c) throw new RuntimeException('Choisis un de tes cours.');
                    $nid = ouvrir_seance($pdo, (int)$u['id'], $c, $salle, 'etudiants', $c['code'] . ' — ' . $c['intitule'] . ' (' . $c['filiere_code'] . ' ' . $c['niveau'] . ')');
                }
                redirect($retour . '?s=' . $nid);
            }
            $s = seance_par_id($pdo, (int)post('id'));
            if (!$s || !peut_gerer_seance($pdo, $u, $s)) throw new RuntimeException('Séance introuvable.');
            $retour_s = $retour . '?s=' . $s['id'];
            if ($act === 'fermer') {
                $pdo->prepare('UPDATE seances_qr SET ouverte = 0, ferme_le = LEAST(ferme_le, ?) WHERE id = ?')->execute([date('Y-m-d H:i:s'), $s['id']]);
                flash('ok', 'Pointage fermé. Les absents restent « absent » sur la fiche : tu peux la compléter dans Présences.');
            } elseif ($act === 'prolonger') {
                $pdo->prepare('UPDATE seances_qr SET ouverte = 1, ferme_le = ? WHERE id = ?')->execute([date('Y-m-d H:i:s', time() + 3600), $s['id']]);
                flash('ok', 'Pointage rouvert pour 1 heure.');
            } elseif ($act === 'nouveau_code') {
                $pdo->prepare('UPDATE seances_qr SET code_pin = ? WHERE id = ?')->execute([nouveau_pin(), $s['id']]);
                journaliser('pin_change', '#' . $s['id']);
                flash('ok', 'Nouveau code généré : l\'ancien ne marche plus. Les personnes déjà pointées restent pointées.');
            } elseif ($act === 'manuel') {
                $n = 0;
                foreach ((array)($_POST['users'] ?? []) as $uid) {
                    try { pointer_manuel($pdo, $s, (int)$uid, post('statut_manuel'), $u); $n++; } catch (RuntimeException $ex) { /* déjà pointé : on ignore */ }
                }
                flash('ok', $n . ' personne(s) marquée(s) présente(s) à la main.');
            } elseif ($act === 'annuler') {
                annuler_pointage($pdo, $s, (int)post('user_id'), $u);
                flash('ok', 'Pointage annulé : la personne repasse « absente ».');
            }
            redirect($retour_s);
        } catch (RuntimeException $ex) {
            flash('err', $ex->getMessage());
            redirect($retour);
        } catch (PDOException $ex) {
            flash('err', message_erreur_bdd($ex));
            redirect($retour);
        }
    }

    $s = $sid ? seance_par_id($pdo, $sid) : null;
    if ($s && !peut_gerer_seance($pdo, $u, $s)) $s = null;
    if ($s && seance_ouverte($s)) $GLOBALS['refresh_secondes'] = 20;
    $titre_page = 'Pointage QR';
    require __DIR__ . '/header.php';

    if ($s) {
        $ouverte = seance_ouverte($s);
        $st = $pdo->prepare('SELECT p.user_id, p.heure_arrivee, p.statut, p.mode, u.nom, u.prenom, e.matricule FROM pointages p JOIN users u ON u.id = p.user_id LEFT JOIN etudiants e ON e.user_id = u.id WHERE p.seance_id = ? ORDER BY p.heure_arrivee DESC');
        $st->execute([$s['id']]);
        $arrivees = $st->fetchAll();
        $deja = array_column($arrivees, 'user_id');
        if ($s['cible'] === 'etudiants') {
            $st = $pdo->prepare("SELECT u.id, u.nom, u.prenom, e.matricule FROM etudiants e JOIN users u ON u.id = e.user_id WHERE e.filiere_id = ? AND e.niveau = ? AND u.statut = 'actif' ORDER BY u.nom, u.prenom");
            $st->execute([$s['filiere_id'], $s['niveau']]);
        } else {
            $st = $pdo->query("SELECT u.id, u.nom, u.prenom, '' AS matricule FROM enseignants t JOIN users u ON u.id = t.user_id WHERE u.statut = 'actif' ORDER BY u.nom, u.prenom");
        }
        $absents = array_values(array_filter($st->fetchAll(), fn($x) => !in_array((int)$x['id'], array_map('intval', $deja), true)));
        $id_s = (int)$s['id'];
        ?>
<div class="card qr-card">
  <h2><?= icon('qr') ?> <?= e($s['libelle']) ?></h2>
  <?php if ($ouverte): ?>
    <p class="aide">Annonce ce code à voix haute ou écris-le au tableau. Les étudiants scannent le QR collé sur la porte<?= $s['salle_nom'] ? ' de <b>' . e($s['salle_nom']) . '</b>' : '' ?>, puis tapent ce code.</p>
    <div class="pin-zone"><span class="pin-label">Code du jour</span><span class="pin"><?= e($s['code_pin']) ?></span></div>
    <p class="aide">Ouvert jusqu'à <?= e(date('H:i', strtotime($s['ferme_le']))) ?> · « retard » après <?= (int)$s['tolerance_min'] ?> min · la liste ci-dessous se met à jour seule.</p>
    <div class="actions-row">
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="nouveau_code"><input type="hidden" name="id" value="<?= $id_s ?>"><button class="btn btn-light" type="submit"><?= icon('refresh') ?> Changer le code</button></form>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="fermer"><input type="hidden" name="id" value="<?= $id_s ?>"><button class="btn btn-danger" type="submit">Fermer le pointage</button></form>
    </div>
    <p class="aide">Conseil : après les premières arrivées, clique sur « Changer le code » — quelqu'un qui a reçu l'ancien code par message ne pourra plus pointer de chez lui.</p>
  <?php else: ?>
    <p class="vide">Ce pointage est fermé.</p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="prolonger"><input type="hidden" name="id" value="<?= $id_s ?>"><button class="btn" type="submit">Rouvrir 1 heure</button></form>
  <?php endif; ?>
</div>

<div class="card">
  <h2><?= icon('users') ?> Arrivées (<?= count($arrivees) ?>)</h2>
  <?php if (!$arrivees): ?><p class="vide">Personne n'a encore pointé.</p><?php else: ?>
  <div class="table-wrap"><table class="stack"><thead><tr><th>Heure</th><th>Nom</th><th>Matricule</th><th>Statut</th><th>Mode</th><th></th></tr></thead><tbody>
  <?php foreach ($arrivees as $a): ?><tr><td data-label="Heure"><b><?= e(date('H:i:s', strtotime($a['heure_arrivee']))) ?></b></td><td data-label="Nom"><?= e(mb_strtoupper($a['nom']) . ' ' . $a['prenom']) ?></td><td data-label="Matricule"><?= e($a['matricule'] ?? '—') ?></td>
    <td data-label="Statut"><?= badge_statut_pointage($a['statut']) ?></td><td data-label="Mode"><?= $a['mode'] === 'manuel' ? 'Marqué à la main' : 'Scan' ?></td>
    <td class="actions"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="annuler"><input type="hidden" name="id" value="<?= $id_s ?>"><input type="hidden" name="user_id" value="<?= (int)$a['user_id'] ?>"><button class="btn btn-sm btn-danger" type="submit" title="Annuler ce pointage (suspect ou erreur)">Annuler</button></form></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</div>

<div class="card">
  <h2><?= icon('check-sq') ?> Marquer à la main (sans connexion)</h2>
  <p class="aide">Pour ceux qui n'ont pas de téléphone, de réseau ou de forfait : coche-les ici, leur présence est enregistrée avec l'heure actuelle.</p>
  <?php if (!$absents): ?><p class="vide">Tout le monde est déjà pointé.</p><?php else: ?>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="manuel"><input type="hidden" name="id" value="<?= $id_s ?>">
    <div class="checklist"><?php foreach ($absents as $x): ?>
      <label class="check"><input type="checkbox" name="users[]" value="<?= (int)$x['id'] ?>"> <?= e(mb_strtoupper($x['nom']) . ' ' . $x['prenom']) ?></label>
    <?php endforeach; ?></div>
    <div class="form-grid"><div><label for="statut_manuel">Enregistrer comme</label><select id="statut_manuel" name="statut_manuel"><option value="present">À l'heure</option><option value="retard">En retard</option></select></div></div>
    <p><button class="btn" type="submit">Marquer les personnes cochées</button></p>
  </form><?php endif; ?>
  <p><a class="btn btn-light btn-sm" href="<?= e(url($retour)) ?>">Nouvelle séance</a>
     <?php if ($s['cible'] === 'etudiants'): ?><a class="btn btn-light btn-sm" href="<?= e(url($u['role'] === 'admin' ? 'admin/presences.php' : 'enseignant/presences.php')) ?>">Fiche de présence</a><?php endif; ?></p>
</div>
        <?php
    } else {
        $salles = salles_actives($pdo);
        ?>
<div class="card">
  <h2><?= icon('qr') ?> Ouvrir le pointage d'un cours</h2>
  <ol class="etapes">
    <li>Choisis ton cours et la salle où il a lieu.</li>
    <li>Un <b>code à 4 chiffres</b> s'affiche : dis-le à la classe.</li>
    <li>Les étudiants scannent le QR collé sur la porte de la salle et tapent ce code : leur heure d'arrivée est enregistrée.</li>
  </ol>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="ouvrir">
    <div class="form-grid">
      <div class="full"><label for="cours_id">Cours</label><select id="cours_id" name="cours_id"><option value="0">— Choisir un cours —</option>
        <?php foreach ($autorises as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['filiere_code'] . ' ' . $c['niveau'] . ' · ' . $c['code'] . ' — ' . $c['intitule']) ?></option><?php endforeach; ?></select></div>
      <div class="full"><label for="salle_id">Salle</label><select id="salle_id" name="salle_id"><option value="0">— Aucune / autre —</option>
        <?php foreach ($salles as $sa): ?><option value="<?= (int)$sa['id'] ?>"><?= e($sa['nom']) ?></option><?php endforeach; ?></select></div>
    </div>
    <button class="btn" type="submit"><?= icon('qr') ?> Ouvrir et afficher le code</button>
  </form>
</div>
<?php if ($avec_enseignants): ?>
<div class="card">
  <h2><?= icon('briefcase') ?> Pointage des enseignants</h2>
  <p>Ouvre une séance d'arrivée pour les professeurs : ils saisissent le code (annoncé au secrétariat) dans leur page « Mon arrivée ».</p>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="ouvrir"><input type="hidden" name="cible" value="enseignants"><input type="hidden" name="salle_id" value="0"><button class="btn btn-light" type="submit"><?= icon('qr') ?> Ouvrir le pointage des enseignants</button></form>
</div>
<?php endif;
        $st = $pdo->prepare("SELECT s.*, (SELECT COUNT(*) FROM pointages p WHERE p.seance_id = s.id) AS nb FROM seances_qr s " . ($u['role'] === 'admin' ? '' : 'WHERE s.cree_par = ' . (int)$u['id']) . ' ORDER BY s.id DESC LIMIT 10');
        $st->execute();
        $hist = $st->fetchAll();
        if ($hist): ?>
<div class="card"><h2>Dernières séances</h2><div class="table-wrap"><table class="stack"><thead><tr><th>Date</th><th>Séance</th><th>Arrivées</th><th></th></tr></thead><tbody>
<?php foreach ($hist as $h): ?><tr><td data-label="Date"><?= e(date('d/m H:i', strtotime($h['ouvre_le']))) ?></td><td data-label="Séance"><?= e($h['libelle']) ?></td><td data-label="Arrivées"><?= (int)$h['nb'] ?></td><td><a class="btn btn-light btn-sm" href="<?= e(url($retour . '?s=' . $h['id'])) ?>">Voir</a></td></tr><?php endforeach; ?></tbody></table></div></div>
<?php endif;
    }
    require __DIR__ . '/footer.php';
}

/** Page « Pointer ma présence » (étudiant ou enseignant) : mode d'emploi, saisie directe du code, historique. */
function page_scanner(array $u): void
{
    $pdo = db();
    $retour = ($u['role'] === 'etudiant' ? 'etudiant' : 'enseignant') . '/scanner.php';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            $s = seance_par_id($pdo, (int)post('seance_id'));
            if (!$s) throw new RuntimeException('Séance introuvable.');
            $r = pointer($pdo, $u, $s, post('code'));
            flash('ok', 'Présence enregistrée à ' . $r['heure'] . ($r['statut'] === 'retard' ? ' (retard).' : '.'));
        } catch (RuntimeException $ex) {
            flash('err', $ex->getMessage());
        } catch (PDOException $ex) {
            flash('err', message_erreur_bdd($ex));
        }
        redirect($retour);
    }
    $ouvertes = seances_pointables($pdo, $u);
    $st = $pdo->prepare('SELECT p.heure_arrivee, p.statut, p.mode, s.libelle FROM pointages p JOIN seances_qr s ON s.id = p.seance_id WHERE p.user_id = ? ORDER BY p.heure_arrivee DESC LIMIT 12');
    $st->execute([$u['id']]);
    $hist = $st->fetchAll();
    $titre_page = 'Pointer ma présence';
    require __DIR__ . '/header.php';
    ?>
<div class="card">
  <h2><?= icon('qr') ?> Comment pointer ma présence ?</h2>
  <?php if ($u['role'] === 'enseignant'): ?>
  <ol class="etapes">
    <li>Arrive dans la salle de ton cours : un <b>QR code est collé sur la porte</b>.</li>
    <li>Scanne-le avec l'<b>appareil photo</b> de ton téléphone et touche le lien (connecte-toi si besoin).</li>
    <li>Saisis le <b>code à 4 chiffres</b> affiché par l'administration : ton heure d'arrivée est enregistrée.</li>
  </ol>
  <p class="aide">Pas de téléphone ? L'administration ou la secrétaire peut enregistrer ton arrivée à la main. Pour faire pointer <b>tes étudiants</b>, utilise « Pointage QR ».</p>
<?php else: ?>
  <ol class="etapes">
    <li>Entre en salle : un <b>QR code est collé sur la porte</b>.</li>
    <li>Ouvre l'<b>appareil photo</b> de ton téléphone et vise ce QR code, puis touche le lien (connecte-toi si besoin).</li>
    <li>Tape le <b>code à 4 chiffres</b> donné par ton professeur : ton heure d'arrivée est enregistrée.</li>
  </ol>
  <p class="aide">Pas de forfait ou de téléphone ? Ton professeur ou ton responsable peut te marquer présent lui-même.</p>
<?php endif; ?>
</div>
<div class="card">
  <h2>Pointages ouverts pour toi</h2>
  <?php if (!$ouvertes): ?><p class="vide">Aucun pointage ouvert en ce moment.</p><?php endif; ?>
  <?php foreach ($ouvertes as $o): ?>
    <form method="post" class="decision"><?= csrf_field() ?><input type="hidden" name="seance_id" value="<?= (int)$o['id'] ?>">
      <b><?= e($o['libelle']) ?></b><span class="aide"><?= $o['salle_nom'] ? e($o['salle_nom']) . ' · ' : '' ?>ouvert depuis <?= e(date('H:i', strtotime($o['ouvre_le']))) ?></span>
      <input type="text" name="code" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" placeholder="Code à 4 chiffres" required autocomplete="off" aria-label="Code à 4 chiffres">
      <button class="btn btn-sm" type="submit">Pointer</button></form>
  <?php endforeach; ?>
  <?php if ($ouvertes): ?><p class="aide">Tu peux aussi saisir le code ici sans scanner : le code reste obligatoire.</p><?php endif; ?>
</div>
<?php if ($hist): ?><div class="card"><h2>Mes derniers pointages</h2><div class="table-wrap"><table class="stack"><thead><tr><th>Date</th><th>Heure</th><th>Séance</th><th>Statut</th></tr></thead><tbody>
<?php foreach ($hist as $h): ?><tr><td data-label="Date"><?= e(date('d/m/Y', strtotime($h['heure_arrivee']))) ?></td><td data-label="Heure"><b><?= e(date('H:i', strtotime($h['heure_arrivee']))) ?></b></td><td data-label="Séance"><?= e($h['libelle']) ?></td><td data-label="Statut"><?= badge_statut_pointage($h['statut']) ?><?= $h['mode'] === 'manuel' ? ' <small>(marqué à la main)</small>' : '' ?></td></tr><?php endforeach; ?></tbody></table></div></div><?php endif;
    require __DIR__ . '/footer.php';
}

/** Administration des salles : ajout, activation, nouveau QR (si l'ancien est volé), suppression. */
function page_salles(array $u): void
{
    $pdo = db();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            $act = post('action'); $id = (int)post('id');
            if ($act === 'ajouter') {
                $nom = post('nom');
                if ($nom === '' || mb_strlen($nom) > 60) throw new RuntimeException('Donne un nom à la salle (60 caractères maximum).');
                $pdo->prepare('INSERT INTO salles (nom, jeton) VALUES (?, ?)')->execute([$nom, nouveau_jeton()]);
                journaliser('salle_ajoutee', $nom);
                flash('ok', 'Salle ajoutée : imprime son QR code et colle-le sur la porte.');
            } elseif ($act === 'basculer') {
                $pdo->prepare('UPDATE salles SET actif = 1 - actif WHERE id = ?')->execute([$id]);
            } elseif ($act === 'renouveler') {
                $pdo->prepare('UPDATE salles SET jeton = ? WHERE id = ?')->execute([nouveau_jeton(), $id]);
                journaliser('salle_qr_renouvele', '#' . $id);
                flash('ok', 'Nouveau QR code généré : l\'ancienne affiche ne fonctionne plus, imprime la nouvelle.');
            } elseif ($act === 'supprimer') {
                $pdo->prepare('DELETE FROM salles WHERE id = ?')->execute([$id]);
                flash('ok', 'Salle supprimée.');
            }
        } catch (RuntimeException $ex) {
            flash('err', $ex->getMessage());
        } catch (PDOException $ex) {
            flash('err', str_contains($ex->getMessage(), 'Duplicate') ? 'Une salle porte déjà ce nom.' : message_erreur_bdd($ex));
        }
        redirect('admin/salles.php');
    }
    $salles = $pdo->query('SELECT * FROM salles ORDER BY nom')->fetchAll();
    $adr = adresse_publique();
    $titre_page = 'Salles et QR codes';
    require __DIR__ . '/header.php';
    ?>
<div class="card">
  <h2><?= icon('qr') ?> Un QR code fixe par salle</h2>
  <p>Chaque salle a <b>un seul QR code, imprimé une fois et collé sur la porte</b>. Il ne change jamais : le professeur donne chaque jour un code à 4 chiffres différent, c'est lui qui prouve la présence.</p>
  <?php if (adresse_est_locale($adr)): ?><div class="alert alert-err">L'adresse du site est <b><?= e($adr) ?></b> : un téléphone ne peut pas l'atteindre. Dans <a href="<?= e(url('admin/parametres.php')) ?>">Paramètres → Vie académique → Adresse du site pour les QR codes</a>, mets l'adresse réelle (ex. http://192.168.1.20/iuwau ou https://ton-domaine.bj), <b>avant</b> d'imprimer les affiches.</div><?php endif; ?>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="ajouter">
    <div class="form-grid"><div class="full"><label for="nom">Nom de la salle</label><input id="nom" name="nom" maxlength="60" required placeholder="Ex. Salle A1, Amphithéâtre"></div></div>
    <p><button class="btn" type="submit">Ajouter la salle</button></p>
  </form>
</div>
<div class="card">
  <h2><?= icon('list') ?> Salles (<?= count($salles) ?>)</h2>
  <?php if (!$salles): ?><p class="vide">Aucune salle.</p><?php else: ?>
  <p><a class="btn btn-sm" href="<?= e(url('admin/salle_qr.php?tout=1')) ?>" target="_blank" rel="noopener"><?= icon('download') ?> Ouvrir toutes les affiches</a></p>
  <div class="table-wrap"><table class="stack"><thead><tr><th>Salle</th><th>État</th><th></th></tr></thead><tbody>
  <?php foreach ($salles as $s): ?>
    <tr><td data-label="Salle"><b><?= e($s['nom']) ?></b></td><td data-label="État"><span class="badge <?= $s['actif'] ? 'badge-ok' : 'badge-warn' ?>"><?= $s['actif'] ? 'Active' : 'Désactivée' ?></span></td>
      <td class="actions"><a class="btn btn-sm" href="<?= e(url('admin/salle_qr.php?id=' . (int)$s['id'])) ?>" target="_blank" rel="noopener">Affiche à imprimer</a>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button class="btn btn-sm btn-light" name="action" value="basculer" type="submit"><?= $s['actif'] ? 'Désactiver' : 'Activer' ?></button>
        <button class="btn btn-sm btn-light" name="action" value="renouveler" type="submit" title="Si l'affiche a été photographiée ou volée">Nouveau QR</button>
        <button class="btn btn-sm btn-danger" name="action" value="supprimer" type="submit"><?= icon('trash') ?></button></form></td></tr>
  <?php endforeach; ?></tbody></table></div>
  <?php endif; ?>
</div>
    <?php
    require __DIR__ . '/footer.php';
}
