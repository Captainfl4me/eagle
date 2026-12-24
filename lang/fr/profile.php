<?php

return [

    'title' => 'Profil',

    'account' => [
        'title' => 'Paramètres du compte',
        'help' => 'Changez votre mot de passe ou terminez cette session.',
        'current_password' => 'Mot de passe actuel',
        'new_password' => 'Nouveau mot de passe',
        'confirm_password' => 'Confirmez le nouveau mot de passe',
        'update' => 'Mettre à jour le mot de passe',
        'logout' => 'Se déconnecter',
    ],

    'bank_accounts' => [
        'title' => 'Comptes bancaires',
        'help' => 'Synchronisez les transactions automatiquement ou ajoutez-les manuellement.',
        'add' => 'Ajouter une banque',
        'sync_stale' => 'la synchronisation précédente a été interrompue · synchroniser à nouveau',
        'syncing' => 'Synchronisation…',
        'queued' => 'en file d\'attente…',
        'synced' => 'synchronisé le :date',
        'sync_failed' => 'échec de la synchronisation',
        'never_synced' => 'Jamais synchronisé',
        'rename' => 'Renommer',
        'sync_now' => 'Synchroniser',
        'remove_confirm' => 'Retirer ce compte bancaire ? Les transactions synchronisées sont conservées.',
        'remove' => 'Retirer',
        'empty' => 'Pas encore de compte bancaire.',
        'empty_add_one' => 'Ajoutez-en un',
        'empty_middle' => 'pour synchroniser les transactions automatiquement, ou continuez à saisir des',
        'empty_manual' => 'transactions manuelles',
    ],

    'mcp' => [
        'title' => 'Accès MCP (agents IA)',
        'help_before' => 'Connectez un agent IA via',
        'help_after' => 'avec un jeton bearer. Les jetons en lecture seule peuvent lister les budgets, les montants réalisés calculés, les transactions, les réallocations, l\'état des comptes bancaires et les règles de catégorisation. Les jetons à contrôle total peuvent aussi les gérer et synchroniser les comptes bancaires existants. Les identifiants bancaires ne sont jamais exposés via MCP.',
        'copy_now' => 'Copiez ce jeton maintenant — il ne sera plus montré :',
        'example_config' => 'Exemple de configuration d\'agent :',
        'token_name' => 'Nom du jeton',
        'token_name_placeholder' => 'ex. Mon agent',
        'permission' => 'Permission',
        'read_only' => 'Lecture seule',
        'full_control' => 'Contrôle total',
        'create' => 'Créer un jeton',
        'your_tokens' => 'Vos jetons',
        'no_tokens' => 'Pas encore de jeton MCP.',
        'created' => 'Créé le :date',
        'last_used' => '· Dernière utilisation : :date',
        'never_used' => '· Jamais utilisé',
        'revoke_confirm' => 'Révoquer ce jeton MCP ?',
        'revoke' => 'Révoquer',
        'scope_read' => 'lecture',
        'scope_full' => 'total',
    ],

];
