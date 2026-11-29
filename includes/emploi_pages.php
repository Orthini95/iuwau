<?php
/** Page « Emplois du temps (PDF) » pour l'administration et le secrétariat : choisir une classe ou un professeur. */
function page_emplois_pdf(array $u): void
{
    $pdo = db();
    $filieres = $pdo->query('SELECT id, code, nom FROM filieres ORDER BY code')->fetchAll();
    $profs = $pdo->query("SELECT t.id, u.nom, u.prenom FROM enseignants t JOIN users u ON u.id = t.user_id WHERE u.statut = 'actif' ORDER BY u.nom, u.prenom")->fetchAll();
    $titre_page = 'Emplois du temps (PDF)';
    require __DIR__ . '/header.php';
    ?>
<div class="card">
  <h2><?= icon('calendar') ?> Emploi du temps d'une classe</h2>
  <p class="aide">Télécharge le PDF, puis envoie-le dans le groupe WhatsApp ou la communauté de la classe.</p>
  <form method="get" action="<?= e(url('pdf/emploi.php')) ?>">
    <div class="form-grid">
      <div><label for="filiere">Filière</label><select id="filiere" name="filiere"><?php foreach ($filieres as $f): ?><option value="<?= (int)$f['id'] ?>"><?= e($f['code'] . ' — ' . $f['nom']) ?></option><?php endforeach; ?></select></div>
      <div><label for="niveau">Niveau</label><select id="niveau" name="niveau"><?php foreach (NIVEAUX as $n): ?><option><?= e($n) ?></option><?php endforeach; ?></select></div>
    </div>
    <p><button class="btn" type="submit"><?= icon('download') ?> Télécharger le PDF</button></p>
  </form>
</div>
<div class="card">
  <h2><?= icon('briefcase') ?> Emploi du temps d'un professeur</h2>
  <form method="get" action="<?= e(url('pdf/emploi.php')) ?>">
    <div class="form-grid"><div class="full"><label for="prof">Professeur</label><select id="prof" name="prof"><?php foreach ($profs as $p): ?><option value="<?= (int)$p['id'] ?>"><?= e(mb_strtoupper($p['nom']) . ' ' . $p['prenom']) ?></option><?php endforeach; ?></select></div></div>
    <p><button class="btn" type="submit"><?= icon('download') ?> Télécharger le PDF</button></p>
  </form>
</div>
    <?php
    require __DIR__ . '/footer.php';
}
