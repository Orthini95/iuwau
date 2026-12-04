<?php
/** logout.php — Déconnexion : le journal garde la trace, la session est détruite. */
require_once __DIR__ . '/includes/auth.php';
if (user()) journaliser('deconnexion');
oublier_connexion();
fermer_session();
session_start();
flash('ok', 'Tu es déconnecté(e). À bientôt !');
redirect('index.php');
