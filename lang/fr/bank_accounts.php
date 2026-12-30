<?php

return [

    'create' => [
        'title' => 'Ajouter un compte bancaire',
        'back' => '← Profil',
        'heading' => 'Ajouter un compte bancaire',
        'subtitle_before' => 'Connectez une banque via',
        'subtitle_after' => '. Les identifiants sont stockés chiffrés et utilisés uniquement pour synchroniser ce compte.',

        'connect_title' => '1. Connectez-vous à votre banque',
        'backend' => 'backend woob (module)',
        'enter_manually' => 'saisir manuellement',
        'select_module' => 'Sélectionnez le module de votre banque…',
        'backend_placeholder' => 'ex. cragr',
        'modules_help' => 'Choisissez parmi les modules woob installés sur ce serveur.',
        'modules_missing_help' => 'Les modules woob installés n\'ont pas pu être listés. Saisissez le nom du module manuellement, ex. cragr.',
        'login' => 'Identifiant',
        'password' => 'Mot de passe',
        'website' => 'Caisse régionale',
        'select_option' => 'Sélectionnez…',
        'module_options' => 'Options du module',
        'options_require_credentials' => 'Les options du module nécessitent un identifiant, un mot de passe ou des options avancées. Laissez-les vides pour utiliser la configuration woob du serveur.',
        'credentials_help' => 'Laissez l\'identifiant et le mot de passe vides pour utiliser la configuration woob du serveur. Les options du module sont disponibles lorsque des identifiants sont fournis.',
        'sync_since' => 'Importer les transactions depuis (facultatif)',
        'sync_since_help' => 'Laissez vide pour importer tout l\'historique disponible. Les opérations plus anciennes sont ignorées à chaque synchronisation.',
        'advanced' => 'Avancé — options supplémentaires du module',
        'extra_options' => 'Options supplémentaires du module (facultatif)',
        'extra_options_placeholder' => 'clé=valeur par ligne',
        'extra_options_help_before' => 'Pour les modules nécessitant plus que l\'identifiant/mot de passe, ex.',
        'extra_options_help_after' => '.',

        'accounts_title' => '2. Choisissez les comptes à importer',
        'accounts_help' => 'Vérifiez la connexion pour charger vos comptes.',
        'check_connection' => 'Vérifier la connexion',
        'accounts_before' => 'Cliquez sur',
        'accounts_strong' => 'Vérifier la connexion',
        'accounts_middle' => 'pour vérifier les identifiants et charger vos comptes sous forme de cartes, ou',
        'accounts_manual' => 'saisir un identifiant manuellement',
        'accounts_suffix' => '.',

        'imported_before' => 'Les transactions importées arrivent',
        'imported_strong' => 'non catégorisées',
        'imported_after' => '. Vous pouvez les catégoriser dans un budget sur la page Transactions.',
        'submit' => 'Ajouter le compte bancaire',
    ],

    'edit' => [
        'title' => 'Renommer le compte bancaire',
        'back' => '← Profil',
        'heading' => 'Renommer le compte bancaire',
        'subtitle' => '« :name » (woob : :backend · compte :id)',
        'label' => 'Libellé',
        'label_placeholder' => 'ex. Compte courant',
    ],

    /*
    | Chaînes utilisées par public/js/bank-accounts.js, passées via des
    | attributs data-* sur la vue de création (la CSP interdit les scripts
    | en ligne).
    */
    'js' => [
        'backend_placeholder' => 'ex. cragr',
        'account_id_placeholder' => 'ex. 73941722595',
        'contacting' => 'Contact de votre banque via woob…',
        'connection_failed' => 'Échec de la connexion : ',
        'connection_ok' => 'Connexion OK — :count compte(s) trouvé(s). Cochez celui (ceux) à importer.',
        'connection_ok_none' => 'Connexion OK, mais ce backend n\'a retourné aucun compte — saisissez l\'identifiant manuellement.',
        'enter_id_manually' => 'saisir l\'identifiant manuellement',
        'or' => 'ou ',
        'instead' => ' à la place.',
    ],

];
