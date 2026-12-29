<?php

return [

    /*
    | Chaînes partagées : navigation, boutons et libellés communs, formats de date.
    */

    'skip_to_content' => 'Aller au contenu principal',

    'nav' => [
        'label' => 'Navigation principale',
        'dashboard' => 'Tableau de bord',
        'budgets' => 'Budgets',
        'transactions' => 'Transactions',
        'planned' => 'Planifiées',
        'profile' => 'Profil',
        'login' => 'Se connecter',
        'register' => "S'inscrire",
    ],

    'language' => [
        'label' => "Langue d'affichage",
        'switch_to' => 'Changer la langue : :language',
        'en' => 'English',
        'fr' => 'Français',
    ],

    'footer' => [
        'nav_label' => 'Navigation légale',
        'about' => 'À propos',
        'legal' => 'Mentions légales',
        'privacy' => 'Confidentialité',
    ],

    'actions' => [
        'save' => 'Enregistrer',
        'save_changes' => 'Enregistrer les modifications',
        'cancel' => 'Annuler',
        'delete' => 'Supprimer',
        'edit' => 'Modifier',
        'go' => 'OK',
        'filter' => 'Filtrer',
        'back_to_home' => "← Retour à l'accueil",
        'previous_month' => 'Mois précédent',
        'next_month' => 'Mois suivant',
    ],

    'labels' => [
        'budget' => 'Budget',
        'budget_category' => 'Budget (catégorie)',
        'all_budgets' => 'Tous les budgets',
        'description' => 'Description',
        'date' => 'Date',
        'uncategorized' => 'Non catégorisé',
        'optional' => '(facultatif)',
        'select_budget' => 'Sélectionnez un budget',
    ],

    'misc' => [
        'lent' => 'Prêté',
        'borrowed' => 'Emprunté',
        'in' => 'Entrée',
        'out' => 'Sortie',
        'synced' => 'synchronisé',
    ],

    /*
    | Formats de date pour translatedFormat(). Les formats mois-année sont
    | identiques dans toutes les langues ; les dates complètes diffèrent
    | (ex. « Jan 5, 2025 » vs « 5 janv. 2025 »). Les formats ISO (Y-m-d, Y-m)
    | restent dans les vues.
    */
    'date_format' => 'j M Y',
    'date_time_format' => 'j M Y H:i',

];
