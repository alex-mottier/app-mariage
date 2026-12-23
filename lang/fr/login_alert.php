<?php

declare(strict_types=1);

// E-mail de nouvelle connexion (tâche 23c1, S19). Aucun lien ni adresse IP dans ce message.
return [
    'subject' => 'Nouvelle connexion à votre compte',
    'title' => 'Nouvelle connexion à votre compte',
    'intro' => 'Votre compte vient d\'être utilisé pour se connecter depuis un appareil que nous ne connaissions pas.',
    'when' => 'Date : :when (heure de Suisse)',
    'browser' => 'Navigateur : :browser',
    'if_you' => 'Si c\'était vous, vous n\'avez rien à faire.',
    'if_not' => 'Si vous ne reconnaissez pas cette connexion, votre mot de passe est sans doute connu de quelqu\'un d\'autre :',
    'step_password' => 'changez votre mot de passe dans les réglages de votre compte, rubrique Sécurité ;',
    'step_two_factor' => 'activez le code à deux étapes, au même endroit, pour qu\'un mot de passe seul ne suffise plus.',
    'no_link' => 'Ce message ne contient volontairement aucun lien : ouvrez l\'application vous-même, comme d\'habitude.',
    'browser_on' => ':browser sur :system',
    'unknown_browser' => 'navigateur inconnu',
];
