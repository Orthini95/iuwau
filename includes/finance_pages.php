<?php
/** finance_pages.php — Pages financières partagées entre l'administrateur et le secrétariat. */

/** Page « Paiements » : déclarations à confirmer, encaissement en espèces, situation (avec dérogation), historique. */
function page_paiements(array $u, string $retour): void
{
    $pdo = db();
    $est_admin = $u['role'] === 'admin';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            $action = post('action');
            if ($action === 'especes') {
                $mat = strtoupper(trim(post('matricule')));
                $q0 = $pdo->prepare("SELECT e.id FROM etudiants e JOIN users u ON u.id = e.user_id WHERE e.matricule = ? AND u.statut = 'actif'"); $q0->execute([$mat]);
                $etu = (int)$q0->fetchColumn(); $montant = (int)post('montant'); $mode = post('mode');
                $motif = trim(post('motif')) ?: 'Scolarité'; $date = post('date_paiement') ?: date('Y-m-d');
                $ref = ref_normaliser(post('ref_transaction'));
                if (!$etu) throw new RuntimeException('Matricule introuvable (ou compte non actif). Vérifie le matricule de l\'étudiant.');
                if (!in_array($mode, MODES_PAIEMENT, true)) $mode = 'Espèces';
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date > date('Y-m-d')) throw new RuntimeException('Date invalide.');
                if ($mode !== 'Espèces' && $ref === '') throw new RuntimeException('Pour ce mode de paiement, indique la référence de la transaction.');
                if ($ref !== '' && reference_deja_utilisee($pdo, $ref)) throw new RuntimeException('Cette référence a déjà été enregistrée.');
                $pdo->beginTransaction();
                $r = enregistrer_paiement($pdo, $etu, $montant, $motif, $mode, $date, $ref ?: null, (int)$u['id']);
                $pdo->commit();
                $uid = $pdo->prepare('SELECT user_id FROM etudiants WHERE id = ?'); $uid->execute([$etu]);
                notifier((int)$uid->fetchColumn(), 'Paiement enregistré', fcfa($montant) . ' reçus (' . $r['reference'] . '). Ton reçu est dans Ma scolarité.', 'etudiant/scolarite.php', 'succes');
                journaliser('paiement_enregistre', $r['reference'] . ' ' . fcfa($montant));
                flash('ok', 'Paiement enregistré (reçu ' . $r['reference'] . ').');
            } elseif ($action === 'declaration') {
                flash('ok', traiter_declaration($pdo, $u, (int)post('id'), post('decision') === 'valider' ? 'valider' : 'refuser', post('motif')));
            } elseif ($action === 'annuler') {
                if (!$est_admin) throw new RuntimeException('Seul l\'administrateur peut annuler un paiement.');
                $motif = trim(post('motif'));
                if (mb_strlen($motif) < 5) throw new RuntimeException('Indique le motif de l\'annulation (5 caractères minimum).');
                $st = $pdo->prepare('UPDATE paiements SET annule_le = NOW(), annule_par = ?, annule_motif = ? WHERE id = ? AND annule_le IS NULL');
                $st->execute([$u['id'], mb_substr($motif, 0, 255), (int)post('id')]);
                journaliser('paiement_annule', '#' . (int)post('id') . ' ' . $motif);
                flash('ok', 'Paiement annulé : il n\'est plus compté et son reçu n\'est plus valide.');
            } elseif ($action === 'derogation') {
                $jusqu = post('jusqu');
                $etu = (int)post('etudiant_id');
                if ($jusqu !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $jusqu) || $jusqu < date('Y-m-d'))) throw new RuntimeException('Choisis une date à venir.');
                $pdo->prepare('UPDATE etudiants SET acces_libre_jusqu = ? WHERE id = ?')->execute([$jusqu ?: null, $etu]);
                $uid = $pdo->prepare('SELECT user_id FROM etudiants WHERE id = ?'); $uid->execute([$etu]);
                if ($jusqu !== '') notifier((int)$uid->fetchColumn(), 'Délai accordé', 'Tes accès sont rétablis jusqu\'au ' . date_fr($jusqu) . '. Pense à régler ta scolarité.', 'etudiant/scolarite.php', 'info');
                journaliser('derogation_scolarite', '#' . $etu . ' jusqu\'au ' . ($jusqu ?: 'retrait'));
                flash('ok', $jusqu !== '' ? 'Délai accordé jusqu\'au ' . date_fr($jusqu) . '.' : 'Délai retiré.');
            }
        } catch (RuntimeException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('err', $ex->getMessage());
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            flash('err', message_erreur_bdd($ex));
        }
        redirect($retour);
    }

    // Totaux calculés en SQL (rapide même avec des milliers d'étudiants)
    $tot = $pdo->query("SELECT COUNT(*) AS nb, COALESCE(SUM(f.frais_scolarite),0) AS du,
            COALESCE(SUM((SELECT COALESCE(SUM(p.montant),0) FROM paiements p WHERE p.etudiant_id = e.id AND p.annule_le IS NULL)),0) AS paye
        FROM etudiants e JOIN users u ON u.id = e.user_id JOIN filieres f ON f.id = e.filiere_id WHERE u.statut = 'actif'")->fetch();
    $total_du = (int)$tot['du']; $total_paye = (int)$tot['paye']; $nb_etudiants = (int)$tot['nb'];
    $nb_impayes = (int)$pdo->query("SELECT COUNT(*) FROM etudiants e JOIN users u ON u.id = e.user_id JOIN filieres f ON f.id = e.filiere_id
        WHERE u.statut = 'actif' AND f.frais_scolarite > (SELECT COALESCE(SUM(p.montant),0) FROM paiements p WHERE p.etudiant_id = e.id AND p.annule_le IS NULL)")->fetchColumn();
    $impayes_seuls = isset($_GET['impayes']);
    $qs = trim((string)($_GET['qs'] ?? ''));
    $where = "u.statut = 'actif'"; $pr = [];
    if ($qs !== '') { $where .= ' AND (u.nom LIKE ? OR u.prenom LIKE ? OR e.matricule LIKE ?)'; array_push($pr, "%$qs%", "%$qs%", "%$qs%"); }
    $base = "FROM etudiants e JOIN users u ON u.id = e.user_id JOIN filieres f ON f.id = e.filiere_id WHERE $where";
    $having = $impayes_seuls ? ' AND f.frais_scolarite > (SELECT COALESCE(SUM(p.montant),0) FROM paiements p WHERE p.etudiant_id = e.id AND p.annule_le IS NULL)' : '';
    $c = $pdo->prepare("SELECT COUNT(*) $base $having"); $c->execute($pr);
    $nb_affiches = (int)$c->fetchColumn();
    $pg = pagination($nb_affiches, 25);
    $st = $pdo->prepare("SELECT e.id, e.matricule, e.niveau, e.acces_libre_jusqu, u.nom, u.prenom, f.code AS filiere $base $having ORDER BY u.nom, u.prenom LIMIT {$pg['par_page']} OFFSET {$pg['offset']}");
    $st->execute($pr);
    $affichees = [];
    foreach ($st->fetchAll() as $e) {
        $sit = situation_scolarite($pdo, (int)$e['id']);
        $affichees[] = $e + ['du' => $sit['du'], 'paye' => $sit['paye'], 'reste' => $sit['reste'], 'statut' => $sit['statut'], 'prochaine' => $sit['prochaine']];
    }
    $liste = $nb_etudiants > 0 ? [1] : [];

    $decls = $pdo->query("SELECT d.*, e.matricule, u.nom, u.prenom, (SELECT COUNT(*) FROM declarations_paiement x WHERE x.reference_transaction = d.reference_transaction AND x.id <> d.id) AS doublons FROM declarations_paiement d JOIN etudiants e ON e.id = d.etudiant_id JOIN users u ON u.id = e.user_id WHERE d.statut = 'attente' ORDER BY d.cree_le")->fetchAll();

    $filtre = 0; $mat_f = strtoupper(trim((string)($_GET['matricule'] ?? '')));
    if ($mat_f !== '') { $q1 = $pdo->prepare('SELECT id FROM etudiants WHERE matricule = ?'); $q1->execute([$mat_f]); $filtre = (int)$q1->fetchColumn() ?: -1; }
    $sql = 'SELECT p.*, e.matricule, u.nom, u.prenom FROM paiements p JOIN etudiants e ON e.id = p.etudiant_id JOIN users u ON u.id = e.user_id';
    $params = [];
    if ($filtre !== 0) { $sql .= ' WHERE p.etudiant_id = ?'; $params[] = $filtre; }
    $st = $pdo->prepare($sql . ' ORDER BY p.id DESC LIMIT 100');
    $st->execute($params);
    $paiements = $st->fetchAll();

    $titre_page = 'Paiements';
    require __DIR__ . '/header.php';
    ?>
<div class="grid">
  <div class="stat"><span class="ic"><?= icon('wallet') ?></span><div><div class="n"><?= e(fcfa($total_paye)) ?></div><div class="l">Total encaissé</div></div></div>
  <div class="stat"><span class="ic"><?= icon('layers') ?></span><div><div class="n"><?= e(fcfa(max(0, $total_du - $total_paye))) ?></div><div class="l">Reste à recouvrer</div></div></div>
  <div class="stat"><span class="ic"><?= icon('users') ?></span><div><div class="n"><?= $nb_impayes ?></div><div class="l">Étudiant(s) non soldé(s)</div></div></div>
</div>

<div class="card">
  <h2><?= icon('shield-check') ?> Paiements déclarés à confirmer (<?= count($decls) ?>)</h2>
  <?php if (!$decls): ?><p class="vide">Rien à confirmer.</p><?php endif; ?>
  <?php foreach ($decls as $d): ?>
  <div class="dossier">
    <b><?= e($d['prenom'] . ' ' . mb_strtoupper($d['nom'])) ?></b> <small>(<?= e($d['matricule']) ?>)</small> — <b><?= e(fcfa($d['montant'])) ?></b> · <?= e($d['mode']) ?> · <?= e(date_fr($d['date_paiement'])) ?>
    <?php foreach (alertes_declaration($pdo, $d) as $al): ?><p class="alert alert-err" style="margin:6px 0">⚠ <?= e($al) ?></p><?php endforeach; ?>
    <div class="kv"><div><span>Référence</span><b><?= e($d['reference_transaction']) ?></b></div>
      <div><span>Preuve</span><b><?= $d['preuve'] ? '<a href="' . e(url('fichier_preuve.php?id=' . (int)$d['id'])) . '" target="_blank" rel="noopener">Voir la capture</a>' : 'aucune' ?></b></div></div>
    <?php if ($d['doublons'] > 0): ?><div class="alert alert-err">⚠ Cette référence apparaît dans une autre déclaration : possible tentative de fraude.</div><?php endif; ?>
    <p class="aide">Compare le montant et la référence avec le relevé Mobile Money / bancaire <b>avant</b> de confirmer.</p>
    <form method="post" class="decision"><?= csrf_field() ?><input type="hidden" name="action" value="declaration"><input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
      <input type="text" name="motif" maxlength="255" placeholder="Motif (si refus)" aria-label="Motif du refus">
      <button class="btn btn-sm" name="decision" value="valider" type="submit"><?= icon('check') ?> Confirmer</button>
      <button class="btn btn-sm btn-danger" name="decision" value="refuser" type="submit">Refuser</button></form>
  </div>
  <?php endforeach; ?>
</div>

<?php if ($liste): ?>
<div class="card">
  <h2><?= icon('plus') ?> Enregistrer un paiement (espèces au guichet)</h2>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="especes">
    <div class="form-grid">
      <div class="full"><label for="matricule">Matricule de l'étudiant</label><input id="matricule" name="matricule" required maxlength="30" placeholder="Ex. IUW26-0001" autocomplete="off"></div>
      <div><label>Montant (FCFA)</label><input type="number" inputmode="numeric" name="montant" min="1" required></div>
      <div><label>Motif</label><input name="motif" value="Scolarité" maxlength="120"></div>
      <div><label>Mode</label><select name="mode"><?php foreach (MODES_PAIEMENT as $m): ?><option><?= e($m) ?></option><?php endforeach; ?></select></div>
      <div><label>Date</label><input type="date" name="date_paiement" value="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d')) ?>"></div>
      <div class="full"><label>Référence (obligatoire sauf espèces)</label><input name="ref_transaction" maxlength="60" autocomplete="off"></div>
    </div>
    <button class="btn" type="submit"><?= icon('check') ?> Enregistrer et créer le reçu</button>
  </form>
</div>
<?php endif; ?>

<div class="card">
  <h2>Situation des étudiants</h2>
  <div class="tabs"><a class="<?= !$impayes_seuls ? 'on' : '' ?>" href="?">Tous (<?= $nb_etudiants ?>)</a><a class="<?= $impayes_seuls ? 'on' : '' ?>" href="?impayes=1">Non soldés</a></div>
  <form method="get" class="toolbar"><?php if ($impayes_seuls): ?><input type="hidden" name="impayes" value="1"><?php endif; ?>
    <div><label for="qs">Rechercher</label><input id="qs" name="qs" value="<?= e($qs) ?>" placeholder="Nom, prénom ou matricule"></div><div class="fit"><button class="btn" type="submit"><?= icon('search') ?> Chercher</button></div></form>
  <?php if (!$affichees): ?><p class="vide">Aucun étudiant à afficher.</p><?php else: ?>
  <div class="table-wrap"><table class="stack">
    <thead><tr><th>Étudiant</th><th>Classe</th><th>Dû</th><th>Payé</th><th>Reste</th><th>Statut</th><th>Délai d'accès</th></tr></thead><tbody>
    <?php foreach ($affichees as $s): ?>
      <tr><td data-label="Étudiant"><b><?= e($s['nom']) ?></b> <?= e($s['prenom']) ?></td><td data-label="Classe"><span class="badge"><?= e($s['filiere'] . ' ' . $s['niveau']) ?></span></td>
        <td data-label="Dû"><?= e(fcfa($s['du'])) ?></td><td data-label="Payé"><?= e(fcfa($s['paye'])) ?></td><td data-label="Reste"><b><?= e(fcfa($s['reste'])) ?></b></td>
        <td data-label="Statut"><span class="badge <?= ['Soldé' => 'badge-ok', 'Partiel' => 'badge-warn', 'Impayé' => 'badge-ko'][$s['statut']] ?>"><?= e($s['statut']) ?></span></td>
        <td data-label="Délai d'accès"><?php if ($s['reste'] > 0): ?>
          <form method="post" class="decision"><?= csrf_field() ?><input type="hidden" name="action" value="derogation"><input type="hidden" name="etudiant_id" value="<?= (int)$s['id'] ?>">
            <input type="date" name="jusqu" value="<?= e($s['acces_libre_jusqu'] ?? '') ?>" min="<?= e(date('Y-m-d')) ?>" aria-label="Accès libre jusqu'au"><button class="btn btn-sm btn-light" type="submit">OK</button></form>
          <?php else: ?>—<?php endif; ?></td></tr>
    <?php endforeach; ?></tbody></table></div>
  <?= html_pagination($pg) ?>
  <p class="aide">« Délai d'accès » : accorde à un étudiant non soldé l'accès aux rubriques bloquées jusqu'à une date (laisse vide puis OK pour retirer).</p>
  <?php endif; ?>
</div>

<div class="card">
  <h2><?= icon('clock') ?> Historique des paiements</h2>
  <form method="get" class="toolbar">
    <div><label for="mf">Matricule</label><input id="mf" name="matricule" maxlength="30" value="<?= e($mat_f) ?>" placeholder="Tous les paiements"></div>
    <div class="fit"><button class="btn" type="submit">Filtrer</button></div>
  </form>
  <?php if (!$paiements): ?><p class="vide">Aucun paiement.</p><?php else: ?>
  <div class="table-wrap"><table class="stack">
    <thead><tr><th>Reçu</th><th>Date</th><th>Étudiant</th><th>Mode</th><th>Montant</th><th></th></tr></thead><tbody>
    <?php foreach ($paiements as $p): $an = !empty($p['annule_le']); ?>
      <tr<?= $an ? ' class="annule"' : '' ?>><td data-label="Reçu"><?= e($p['reference']) ?></td><td data-label="Date"><?= e(date_fr($p['date_paiement'])) ?></td>
        <td data-label="Étudiant"><?= e($p['nom'] . ' ' . $p['prenom']) ?></td><td data-label="Mode"><?= e($p['mode']) ?></td>
        <td data-label="Montant"><b><?= e(fcfa($p['montant'])) ?></b></td>
        <td class="actions"><?php if ($an): ?><span class="badge badge-ko" title="<?= e($p['annule_motif']) ?>">Annulé</span>
          <?php else: ?><a class="btn btn-sm btn-light" href="<?= e(url('pdf/recu.php?id=' . (int)$p['id'])) ?>"><?= icon('download') ?> Reçu</a>
          <?php if ($est_admin): ?><form method="post" class="decision"><?= csrf_field() ?><input type="hidden" name="action" value="annuler"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><input type="text" name="motif" placeholder="Motif d'annulation" maxlength="255" required aria-label="Motif"><button class="btn btn-sm btn-danger" type="submit">Annuler</button></form><?php endif; endif; ?></td></tr>
    <?php endforeach; ?></tbody></table></div>
  <?php endif; ?>
</div>
    <?php
    require __DIR__ . '/footer.php';
}

/** Page « Moyens de paiement » : où l'étudiant doit payer (banque, Mobile Money, caisse). */
function page_moyens(array $u, string $retour): void
{
    $pdo = db();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            $a = post('action');
            if ($a === 'ajouter') {
                $type = array_key_exists(post('type'), TYPES_MOYEN) ? post('type') : 'autre';
                $lib = trim(post('libelle')); $num = trim(post('numero'));
                if ($lib === '' || $num === '') throw new RuntimeException('Le nom et le numéro de compte sont obligatoires.');
                $pdo->prepare('INSERT INTO moyens_paiement (type, libelle, titulaire, numero, details, ordre) VALUES (?,?,?,?,?,?)')
                    ->execute([$type, mb_substr($lib, 0, 80), mb_substr(trim(post('titulaire')), 0, 120) ?: null, mb_substr($num, 0, 80), mb_substr(trim(post('details')), 0, 255) ?: null, (int)post('ordre')]);
                flash('ok', 'Moyen de paiement ajouté.');
            } elseif ($a === 'basculer') {
                $pdo->prepare('UPDATE moyens_paiement SET actif = 1 - actif WHERE id = ?')->execute([(int)post('id')]);
                flash('ok', 'Visibilité modifiée.');
            } elseif ($a === 'supprimer') {
                $pdo->prepare('DELETE FROM moyens_paiement WHERE id = ?')->execute([(int)post('id')]);
                flash('ok', 'Moyen de paiement supprimé.');
            }
            journaliser('moyen_paiement_' . $a, '');
        } catch (RuntimeException $ex) {
            flash('err', $ex->getMessage());
        }
        redirect($retour);
    }
    $liste = $pdo->query('SELECT * FROM moyens_paiement ORDER BY ordre, id')->fetchAll();
    $titre_page = 'Moyens de paiement';
    require __DIR__ . '/header.php';
    ?>
<div class="card">
  <h2><?= icon('plus') ?> Ajouter un moyen de paiement</h2>
  <p class="aide">Ces informations sont affichées aux étudiants dans « Ma scolarité » : vérifie bien les numéros.</p>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="ajouter">
    <div class="form-grid">
      <div><label>Type</label><select name="type"><?php foreach (TYPES_MOYEN as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
      <div><label>Nom (ex. MTN MoMo, Ecobank)</label><input name="libelle" required maxlength="80"></div>
      <div><label>Titulaire du compte</label><input name="titulaire" maxlength="120"></div>
      <div><label>Numéro de compte / de téléphone</label><input name="numero" required maxlength="80"></div>
      <div class="full"><label>Précisions (agence, consignes…)</label><input name="details" maxlength="255"></div>
      <div><label>Ordre d'affichage</label><input type="number" name="ordre" value="10"></div>
    </div>
    <button class="btn" type="submit"><?= icon('check') ?> Ajouter</button>
  </form>
</div>
<div class="card"><h2>Moyens enregistrés</h2>
  <?php if (!$liste): ?><p class="vide">Aucun moyen de paiement.</p><?php else: ?>
  <div class="table-wrap"><table class="stack"><thead><tr><th>Type</th><th>Nom</th><th>Numéro</th><th>Affiché</th><th></th></tr></thead><tbody>
  <?php foreach ($liste as $m): ?><tr><td data-label="Type"><?= e(TYPES_MOYEN[$m['type']]) ?></td><td data-label="Nom"><b><?= e($m['libelle']) ?></b><br><small><?= e($m['titulaire'] ?? '') ?></small></td><td data-label="Numéro"><code><?= e($m['numero']) ?></code></td>
    <td data-label="Affiché"><span class="badge <?= $m['actif'] ? 'badge-ok' : 'badge-ko' ?>"><?= $m['actif'] ? 'Oui' : 'Masqué' ?></span></td>
    <td class="actions"><form method="post" class="decision"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
      <button class="btn btn-sm btn-light" name="action" value="basculer" type="submit"><?= $m['actif'] ? 'Masquer' : 'Afficher' ?></button>
      <button class="btn btn-sm btn-danger" name="action" value="supprimer" type="submit"><?= icon('trash') ?></button></form></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</div>
    <?php
    require __DIR__ . '/footer.php';
}
