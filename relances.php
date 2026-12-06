<?php
/**
 * relances.php — Relances de paiement par WhatsApp (gratuit : lien pré-rempli, le personnel appuie sur « Envoyer »).
 * Réservé à l'administrateur et au secrétariat. Chaque relance est journalisée pour ne pas relancer deux fois de suite.
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/reinit.php';
$u = require_role('admin', 'secretaire');
$pdo = db();

function relances_table(PDO $pdo): void
{
    $pdo->exec('CREATE TABLE IF NOT EXISTS relances (id INT AUTO_INCREMENT PRIMARY KEY, etudiant_id INT NOT NULL, par_user_id INT NOT NULL, cree_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX (etudiant_id, cree_le)) ENGINE=InnoDB');
}
const RELANCE_DEFAUT = 'Bonjour {prenom}, il reste {reste} à payer pour {tranche} ({echeance}). Merci de régulariser dès que possible. IUWAU';
try { relances_table($pdo); } catch (Throwable $e) {}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = post('action');
    if ($a === 'marquer') {   // appelé en arrière-plan quand on clique sur le bouton WhatsApp
        $pdo->prepare('INSERT INTO relances (etudiant_id, par_user_id) VALUES (?, ?)')->execute([(int)post('etudiant'), $u['id']]);
        journaliser('relance_whatsapp', 'étudiant #' . (int)post('etudiant'));
        header('Content-Type: application/json'); exit('{"ok":true}');
    }
    if ($a === 'message' && $u['role'] === 'admin') {
        $m = trim(post('message'));
        if (mb_strlen($m) < 10 || mb_strlen($m) > 400) flash('err', 'Le message doit faire de 10 à 400 caractères.');
        else {
            $pdo->prepare('INSERT INTO parametres (cle, valeur) VALUES (?, ?) ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)')->execute(['relance_message', $m]);
            unset($_SESSION['_params']); flash('ok', 'Message de relance enregistré.');
        }
    }
    redirect('relances.php' . (isset($_GET['filtre']) ? '?filtre=' . urlencode($_GET['filtre']) : ''));
}

$filtre = in_array($_GET['filtre'] ?? '', ['retard', 'proche', 'tous'], true) ? $_GET['filtre'] : 'retard';
$modele = param('relance_message', RELANCE_DEFAUT);
$liste = [];
// Une seule requête pour tous les étudiants (10 000+) : paiements et dernières relances agrégés ; tranches mises en cache par filière.
$st = $pdo->query("SELECT e.id, e.matricule, e.telephone, e.niveau, e.filiere_id, us.nom, us.prenom, f.code AS filiere, f.frais_scolarite,
        COALESCE(p.s, 0) AS paye, r.d AS derniere
    FROM etudiants e JOIN users us ON us.id = e.user_id JOIN filieres f ON f.id = e.filiere_id
    LEFT JOIN (SELECT etudiant_id, SUM(montant) AS s FROM paiements WHERE annule_le IS NULL GROUP BY etudiant_id) p ON p.etudiant_id = e.id
    LEFT JOIN (SELECT etudiant_id, MAX(cree_le) AS d FROM relances GROUP BY etudiant_id) r ON r.etudiant_id = e.id
    WHERE us.statut = 'actif' ORDER BY us.nom, us.prenom");
$tr_cache = [];
$nb_total = 0; $MAX_LIGNES = 400;
foreach ($st as $e) {
    $fid = (int)$e['filiere_id'];
    if (!isset($tr_cache[$fid])) $tr_cache[$fid] = tranches_filiere($pdo, $fid);
    $sit = situation_depuis($tr_cache[$fid], (int)$e['frais_scolarite'], (int)$e['paye']);
    $t = $sit['prochaine'];
    if (!$t || $sit['reste'] <= 0) continue;
    $jours = !empty($t['date_limite']) ? (int)floor((strtotime($t['date_limite']) - strtotime(date('Y-m-d'))) / 86400) : null;
    $retard = $jours !== null && $jours < 0;
    $proche = $jours !== null && $jours >= 0 && $jours <= 7;
    if (($filtre === 'retard' && !$retard) || ($filtre === 'proche' && !$proche)) continue;
    $reste = max(0, (int)$t['montant'] - (int)$t['paye']);
    $e += ['reste' => $reste, 'tranche' => $t['libelle'], 'jours' => $jours, 'retard' => $retard, 'total_reste' => $sit['reste']];
    $msg = strtr($modele, ['{prenom}' => $e['prenom'], '{reste}' => fcfa($reste), '{tranche}' => 'la tranche « ' . $t['libelle'] . ' »',
        '{echeance}' => !empty($t['date_limite']) ? ($retard ? 'échéance dépassée depuis le ' : 'échéance le ') . date('d/m/Y', strtotime($t['date_limite'])) : 'sans date limite']);
    $e['wa'] = $e['telephone'] ? 'https://wa.me/' . reinit_wa_numero($e['telephone']) . '?text=' . rawurlencode($msg) : '';
    $nb_total++;
    if (count($liste) < $MAX_LIGNES) $liste[] = $e;
}
$titre_page = 'Relances de paiement';
require __DIR__ . '/includes/header.php';
?>
<div class="card">
  <h2><?= icon('wallet') ?> Relances de paiement (WhatsApp)</h2>
  <p class="aide">Appuie sur « WhatsApp » : la conversation s'ouvre avec le message déjà écrit, il ne reste qu'à envoyer. L'étudiant reçoit aussi un rappel dans le site et sur son téléphone.</p>
  <div class="btn-row">
    <?php foreach (['retard' => 'En retard', 'proche' => 'Échéance ≤ 7 jours', 'tous' => 'Tous les impayés'] as $k => $lib): ?><a class="btn btn-sm <?= $filtre === $k ? '' : 'btn-light' ?>" href="<?= e(url('relances.php?filtre=' . $k)) ?>"><?= e($lib) ?></a><?php endforeach; ?>
  </div>
</div>
<form id="rel-form" hidden><?= csrf_field() ?></form>
<div class="card">
  <h2><?= $nb_total ?> étudiant(s)</h2>
  <?php if ($nb_total > count($liste)): ?><p class="aide">Les <?= count($liste) ?> premiers (ordre alphabétique) sont affichés. Relance-les puis recharge la page, ou choisis un filtre plus précis.</p><?php endif; ?>
  <?php if (!$liste): ?><p class="vide">Personne à relancer pour ce filtre. 👍</p><?php endif; ?>
  <div class="table-wrap"><table class="stack"><tbody>
  <?php foreach ($liste as $e): $recent = $e['derniere'] && strtotime($e['derniere']) > time() - 3 * 86400; ?>
    <tr>
      <td data-label="Étudiant"><b><?= e(mb_strtoupper($e['nom']) . ' ' . $e['prenom']) ?></b><br><small><?= e($e['filiere'] . ' ' . $e['niveau'] . ' · ' . $e['matricule']) ?></small></td>
      <td data-label="Reste"><b><?= e(fcfa($e['reste'])) ?></b><br><small><?= e($e['tranche']) ?><?= $e['jours'] === null ? '' : ($e['retard'] ? ' · <span style="color:var(--ko)">en retard de ' . abs($e['jours']) . ' j</span>' : ' · dans ' . $e['jours'] . ' j') ?></small></td>
      <td data-label="Dernière relance"><span data-rel-etat="<?= (int)$e['id'] ?>"><?= $e['derniere'] ? e(date('d/m H:i', strtotime($e['derniere']))) . ($recent ? ' ✔' : '') : '—' ?></span></td>
      <td data-label="Action"><?php if ($e['wa']): ?><a class="btn btn-sm" href="<?= e($e['wa']) ?>" target="_blank" rel="noopener" data-relance="<?= (int)$e['id'] ?>">WhatsApp</a><?php else: ?><small>Pas de numéro</small><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
</div>
<?php if ($u['role'] === 'admin'): ?>
<div class="card">
  <h2>Message de relance</h2>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="message">
    <textarea name="message" rows="3" maxlength="400" style="width:100%"><?= e($modele) ?></textarea>
    <p class="aide">Mots à garder : {prenom} {reste} {tranche} {echeance}</p>
    <button class="btn" type="submit"><?= icon('check') ?> Enregistrer</button>
  </form>
</div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
