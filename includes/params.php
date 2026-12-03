<?php
/**
 * params.php — Liste de TOUS les paramètres réglables par l'administrateur.
 * Chaque entrée : clé => [groupe, libellé, type, valeur par défaut, aide]
 * Types : text, email, url, area, number, bool, color, select:<a|b|c>, file (image)
 * Si un paramètre n'existe pas encore en base, sa valeur par défaut est utilisée.
 */
const GROUPES_PARAMS = [
    'identite'     => ['Identité de l\'université', 'building'],
    'reseaux'      => ['Contacts et réseaux sociaux', 'chat'],
    'textes'       => ['Textes du site public', 'file'],
    'academique'   => ['Vie académique', 'book'],
    'inscriptions' => ['Inscriptions', 'user-plus'],
    'documents'    => ['Logo, signatures et cachet', 'edit'],
    'finances'     => ['Scolarité, paiements et prospectus', 'wallet'],
    'securite'     => ['Sécurité', 'lock'],
    'site'         => ['Site public et contributions', 'globe'],
];

const PARAMS_DEF = [
    // --- Identité
    'nom_universite'   => ['identite', 'Nom de l\'université', 'text', 'Institut Universitaire West Africa Union', ''],
    'sigle'            => ['identite', 'Sigle', 'text', 'UGU', ''],
    'slogan'           => ['identite', 'Slogan', 'text', 'Former aujourd\'hui les talents de demain', ''],
    'couleur'          => ['identite', 'Couleur principale du site', 'color', '#1d3f9c', 'Change les boutons et le bandeau du site public.'],
    'ville'            => ['identite', 'Ville (pour « Fait à … »)', 'text', 'Calavi', ''],
    'adresse'          => ['identite', 'Adresse', 'text', 'Abomey-Calavi, Bénin', ''],
    'horaires'         => ['identite', 'Horaires d\'ouverture', 'text', 'Lundi – Vendredi : 8h – 17h', ''],
    // --- Contacts
    'telephone'        => ['reseaux', 'Téléphone principal', 'text', '', ''],
    'telephone2'       => ['reseaux', 'Téléphone secondaire', 'text', '', ''],
    'email_contact'    => ['reseaux', 'Email de contact', 'email', '', ''],
    'whatsapp_url'     => ['reseaux', 'Lien de la communauté WhatsApp', 'url', '#', 'Doit commencer par https://chat.whatsapp.com/…'],
    'facebook_url'     => ['reseaux', 'Page Facebook', 'url', '', ''],
    'instagram_url'    => ['reseaux', 'Compte Instagram', 'url', '', ''],
    'youtube_url'      => ['reseaux', 'Chaîne YouTube', 'url', '', ''],
    'linkedin_url'     => ['reseaux', 'Page LinkedIn', 'url', '', ''],
    // --- Textes
    'a_propos'         => ['textes', 'Texte « À propos »', 'area', '', ''],
    'mission'          => ['textes', 'Mission', 'area', '', ''],
    'vision'           => ['textes', 'Vision', 'area', '', ''],
    'valeurs'          => ['textes', 'Valeurs (une par ligne)', 'area', "Rigueur\nIntégrité\nInnovation\nSolidarité", 'Affichées sur la page « À propos ».'],
    'mot_directeur'    => ['textes', 'Mot du directeur', 'area', '', 'Affiché sur la page « À propos » s\'il est rempli.'],
    // --- Vie académique
    'annee_academique' => ['academique', 'Année académique en cours', 'text', '2026-2027', 'Ex. 2026-2027. Utilisée à chaque nouvelle inscription.'],
    'semestre_courant' => ['academique', 'Semestre en cours', 'select:S1|S2', 'S1', 'Pré-sélectionné pour les bulletins et notes.'],
    'poids_cc'         => ['academique', 'Poids du contrôle continu (%)', 'number', '40', 'L\'examen compte pour le reste (100 − CC).'],
    'note_passage'     => ['academique', 'Note de passage (sur 20)', 'number', '10', ''],
    'seuil_assiduite'  => ['academique', 'Seuil d\'assiduité d\'alerte (%)', 'number', '75', 'En dessous, l\'étudiant apparaît dans la liste « À surveiller ».'],
    'reseaux_autorises'=> ['academique', 'Pointage : réseaux autorisés (facultatif)', 'text', '', 'Adresses IP ou débuts d\'adresse du campus, séparés par des virgules (ex. 197.234., 41.74.12.5). Si rempli, le pointage n\'est accepté que depuis ces réseaux : impossible de pointer de chez soi. Vide = pas de restriction.'],
    'url_publique'     => ['academique', 'Adresse du site pour les QR codes', 'text', '', 'Adresse que les téléphones peuvent atteindre, ex. http://192.168.1.20/iuwau (sur XAMPP, « localhost » ne marche pas depuis un téléphone). Vide = adresse détectée.'],
    'qr_duree_min'     => ['academique', 'Durée d\'ouverture d\'un pointage QR (minutes)', 'number', '180', 'Après ce délai, le QR code ne marque plus la présence.'],
    'qr_tolerance_min' => ['academique', 'Tolérance avant « retard » (minutes)', 'number', '15', 'Arrivée après ce délai = retard.'],
    // --- Scolarité et paiements
    'restr_notes'      => ['finances', 'Accès aux notes : tranche minimale à avoir payée', 'select:0|1|2|3|4', '0', '0 = aucune restriction. 1 = 1re tranche payée, 2 = 1re + 2e tranche, etc. 4 = scolarité soldée. Le montant exact vient du tableau « Échéancier » de chaque filière.'],
    'restr_emploi'     => ['finances', 'Accès à l\'emploi du temps : tranche minimale', 'select:0|1|2|3|4', '0', 'Même principe : l\'étudiant en dessous voit le montant à payer d\'abord.'],
    'restr_bulletin'   => ['finances', 'Bulletin de notes (PDF) : tranche minimale', 'select:0|1|2|3|4', '0', ''],
    'restr_attestation'=> ['finances', 'Attestation d\'inscription (PDF) : tranche minimale', 'select:0|1|2|3|4', '0', ''],
    'montant_notes'      => ['finances', 'Notes : somme minimale à avoir payée (FCFA, même pour toutes les filières)', 'number', '0', 'Ex. 50000 : l\'étudiant qui a payé moins de 50 000 FCFA ne voit pas ses notes. 0 = on utilise plutôt la règle « tranche minimale » ci-dessus. Si les deux sont remplies, la somme en FCFA passe en premier.'],
    'montant_emploi'     => ['finances', 'Emploi du temps : somme minimale à avoir payée (FCFA)', 'number', '0', '0 = règle par tranche (ci-dessus).'],
    'montant_bulletin'   => ['finances', 'Bulletin de notes (PDF) : somme minimale (FCFA)', 'number', '0', '0 = règle par tranche.'],
    'montant_attestation'=> ['finances', 'Attestation d\'inscription (PDF) : somme minimale (FCFA)', 'number', '0', '0 = règle par tranche.'],
    'restr_message'    => ['finances', 'Message affiché à l\'étudiant restreint', 'area', 'Cette rubrique est bloquée tant que la tranche demandée n\'est pas réglée. Paye au secrétariat ou par Mobile Money / virement (moyens indiqués dans « Ma scolarité »), puis déclare ton paiement.', ''],
    'preuve_obligatoire' => ['finances', 'Exiger une capture / photo du reçu pour un paiement déclaré', 'bool', '1', 'Recommandé : la secrétaire compare la preuve avec le relevé avant de confirmer.'],
    'prospectus_actif' => ['finances', 'Prospectus téléchargeable sur le site', 'bool', '1', 'Décoche pour retirer le bouton « Télécharger le prospectus » du site public.'],
    'prospectus_intro' => ['finances', 'Prospectus : texte de présentation', 'area', '', 'Vide = le texte « À propos » de l\'université.'],
    'prospectus_conditions' => ['finances', 'Prospectus : conditions d\'admission et pièces à fournir', 'area', 'Baccalauréat ou diplôme équivalent ; 2 photos d\'identité ; copie de la pièce d\'identité ; acte de naissance ; frais d\'inscription (1re tranche).', ''],
    'notes_publiees'   => ['academique', 'Les étudiants voient leurs notes', 'bool', '1', 'Décoche pendant la saisie des notes.'],
    'bulletins_publies'=> ['academique', 'Les étudiants téléchargent leur bulletin', 'bool', '1', ''],
    // --- Inscriptions
    'inscriptions_etudiants'    => ['inscriptions', 'Inscriptions des étudiants ouvertes', 'bool', '1', 'Décoche pour fermer les inscriptions.'],
    'inscriptions_professeurs'  => ['inscriptions', 'Candidatures des professeurs ouvertes', 'bool', '1', ''],
    'code_professeur'  => ['inscriptions', 'Code d\'invitation pour les professeurs', 'text', '', 'Vide = pas de code. Sinon, il est exigé en plus de la validation.'],
    'photo_obligatoire'=> ['inscriptions', 'Photo d\'identité obligatoire', 'bool', '1', ''],
    'piece_obligatoire'=> ['inscriptions', 'Pièce justificative obligatoire', 'bool', '1', 'Carte d\'identité, acte de naissance, relevé du bac… (visible par l\'administration seulement).'],
    'age_minimum'      => ['inscriptions', 'Âge minimum des étudiants', 'number', '15', 'Vérifié avec la date de naissance.'],
    'message_attente'  => ['inscriptions', 'Message affiché pendant l\'attente de validation', 'area', 'Ta demande est en cours d\'examen par l\'administration. Tu seras notifié(e) dès qu\'elle sera traitée.', ''],
    // --- Logo, signatures et cachet
    'logo'             => ['documents', 'Logo de l\'établissement (PNG ou JPG)', 'file', '', 'Affiché sur le site et en en-tête de tous les documents PDF.'],
    'signature_manuelle' => ['documents', 'Signature et cachet à faire apposer au secrétariat (par défaut)', 'bool', '1', 'Activé : si aucune signature n\'est enregistrée ci-dessous, le document imprimé contient un espace « Signature et cachet » : l\'étudiant passe au secrétariat pour les faire apposer.'],
    'signataire_recu'  => ['documents', 'Qui signe les reçus de paiement ?', 'select:secretariat|directeur', 'secretariat', 'Par défaut le secrétariat.'],
    'secretariat_nom'  => ['documents', 'Nom du responsable du secrétariat', 'text', '', 'Imprimé sous la signature des reçus.'],
    'secretariat_fonction' => ['documents', 'Fonction (secrétariat)', 'text', 'Le Secrétariat', ''],
    'signature_secretariat' => ['documents', 'Signature du secrétariat (reçus)', 'file', '', 'PNG sur fond transparent conseillé. Laisse vide pour faire signer à la main.'],
    'directeur'        => ['documents', 'Nom du signataire principal', 'text', 'Le Directeur', 'Apparaît sous la signature.'],
    'directeur_fonction'=> ['documents', 'Fonction du signataire principal', 'text', 'Le Directeur', ''],
    'de_nom'           => ['documents', 'Nom du Directeur des Études', 'text', 'Le Directeur des Études', ''],
    'de_fonction'      => ['documents', 'Fonction du Directeur des Études', 'text', 'Directeur des Études', ''],
    'signature_directeur' => ['documents', 'Signature du directeur (PNG fond transparent conseillé)', 'file', '', 'Placée sur l\'attestation et les reçus.'],
    'signature_de'     => ['documents', 'Signature du Directeur des Études', 'file', '', 'Placée sur les bulletins et fiches.'],
    'cachet'           => ['documents', 'Cachet de l\'université', 'file', '', 'Placé à côté de la signature.'],
    'pied_document'    => ['documents', 'Mention en bas des documents', 'text', '', 'Ex. : Arrêté d\'autorisation n° …'],
    // --- Sécurité
    'cle_personnel'    => ['securite', 'Clé d\'accès du personnel (administrateur / secrétariat)', 'text', '', 'Si remplie, la connexion du personnel n\'est accessible que par l\'adresse login.php?role=admin&k=VOTRE_CLE (aucun lien public ne l\'affiche). Vide = pas de clé. Garde cette adresse en favori.'],
    'session_duree'    => ['securite', 'Déconnexion automatique après inactivité (minutes)', 'number', '30', ''],
    'tentatives_max'   => ['securite', 'Échecs de connexion avant blocage', 'number', '5', ''],
    'blocage_minutes'  => ['securite', 'Durée du blocage (minutes)', 'number', '10', ''],
    'mdp_longueur_min' => ['securite', 'Longueur minimale des mots de passe', 'number', '8', ''],
    'mdp_special'      => ['securite', 'Exiger un caractère spécial dans les mots de passe', 'bool', '0', ''],
    'afficher_demo'    => ['securite', 'Afficher les comptes de démonstration sur la page de connexion', 'bool', '0', 'À DÉCOCHER avant la vraie mise en service.'],
    'mode_maintenance' => ['securite', 'Mode maintenance (seul l\'administrateur accède au site)', 'bool', '0', ''],
    'message_maintenance' => ['securite', 'Message de maintenance', 'text', 'Le site est en maintenance. Merci de revenir dans quelques instants.', ''],
    // --- Site public
    'galerie_publique' => ['site', 'Afficher la galerie sur le site', 'bool', '1', ''],
    'ecrits_publics'   => ['site', 'Afficher les écrits sur le site', 'bool', '1', ''],
    'contributions_ouvertes' => ['site', 'Étudiants et professeurs peuvent proposer photos et écrits', 'bool', '1', 'Toute proposition est validée par l\'administration avant publication.'],
    'afficher_stats'   => ['site', 'Afficher les chiffres clés sur l\'accueil', 'bool', '1', ''],
];
