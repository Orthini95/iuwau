<?php
/** footer.php — Bas de page : ferme les balises ouvertes par header.php et affiche la barre du bas. */
$nom_univ = $nom_univ ?? param('nom_universite', APP_NAME);
?>
<?php if ($espace === 'auth'): ?>
</main>
</body>
</html>
<?php elseif ($espace === 'site'): ?>
</main>
<footer class="site-footer">
  <div class="wrap footer-grid">
    <div>
      <div class="brand brand-foot"><?= $logo ?><span class="brand-txt"><b><?= e($sigle) ?></b><small><?= e($nom_univ) ?></small></span></div>
      <p class="muted-light"><?= e(param('slogan')) ?></p>
    </div>
    <div>
      <h4>Liens utiles</h4>
      <a href="<?= e(url('site/a_propos.php')) ?>">À propos</a>
      <a href="<?= e(url('site/formations.php')) ?>">Formations</a>
      <a href="<?= e(url('site/exploits.php')) ?>">Exploits</a>
      <?php if (param_bool('galerie_publique')): ?><a href="<?= e(url('site/galerie.php')) ?>">Galerie</a><?php endif; ?>
      <?php if (param_bool('ecrits_publics')): ?><a href="<?= e(url('site/ecrits.php')) ?>">Écrits</a><?php endif; ?>
      <a href="<?= e(url('site/faq.php')) ?>">Questions fréquentes</a>
      <a href="<?= e(url('site/confidentialite.php')) ?>">Confidentialité</a>
      <a href="<?= e(url('site/verifier.php')) ?>">Vérifier une attestation</a>
      <a href="<?= e(url('index.php')) ?>">Espace de connexion</a>
    </div>
    <div>
      <h4>Contact</h4>
      <span><?= icon('pin') ?> <?= e(param('adresse')) ?></span>
      <span><?= icon('phone') ?> <?= e(param('telephone')) ?></span>
      <span><?= icon('mail') ?> <?= e(param('email_contact')) ?></span>
      <?php if (param('horaires') !== ''): ?><span><?= icon('clock') ?> <?= e(param('horaires')) ?></span><?php endif; ?>
      <a href="<?= e(param('whatsapp_url', '#')) ?>" target="_blank" rel="noopener"><?= icon('chat') ?> Rejoindre la communauté WhatsApp</a>
    </div>
  </div>
  <?php $reseaux = array_filter(['Facebook' => param('facebook_url'), 'Instagram' => param('instagram_url'), 'YouTube' => param('youtube_url'), 'LinkedIn' => param('linkedin_url')], fn($v) => preg_match('#^https?://#i', $v)); ?>
  <?php if ($reseaux): ?><div class="wrap social"><?php foreach ($reseaux as $nom => $lien): ?><a href="<?= e($lien) ?>" target="_blank" rel="noopener noreferrer"><?= e($nom) ?></a><?php endforeach; ?></div><?php endif; ?>
  <div class="footer-bas">© <?= date('Y') ?> <?= e($nom_univ) ?> — Plateforme <?= e(APP_NAME) ?></div>
</footer>
<?= render_bottom_nav($items, $espace) ?>
</body>
</html>
<?php else: ?>
    </main>
  </div>
</div>
<?= render_bottom_nav($items, $espace) ?>
</body>
</html>
<?php endif; ?>
