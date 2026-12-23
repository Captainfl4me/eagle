<?php

return [

    'title' => 'Transactions',
    'subtitle' => 'Consultez, catégorisez et modifiez votre activité mensuelle.',
    'plan_ahead' => 'Planifier à l\'avance',
    'add_transaction' => 'Ajouter une transaction',

    'months_label' => 'Mois des transactions',

    'filters' => [
        'label' => 'Filtres de transactions',
        'categorization_label' => 'Filtre de catégorisation',
        'all' => 'Toutes',
        'uncategorized_only' => 'Non catégorisées uniquement',
        'rules_link' => 'Règles de catégorisation',
        'active' => 'Filtre actif :',
        'reset' => 'Réinitialiser les filtres',
    ],

    'empty_budgets' => [
        'title' => 'Créez d\'abord un budget',
        'text' => 'Les transactions sont catégorisées dans l\'un de vos budgets.',
        'cta' => 'Créer un budget',
    ],

    'empty' => [
        'none' => 'Aucune transaction',
        'none_uncategorized' => 'Aucune transaction non catégorisée',
        'for_month' => 'pour :month',
        'try_other' => 'Essayez un autre mois ou réinitialisez les filtres.',
        'add_first' => 'Ajoutez votre première transaction pour ce mois.',
    ],

    'list' => [
        'shown' => ':count transaction affichée|:count transactions affichées',
        'net_total' => 'Total net',
        'uncategorized_transaction' => 'Transaction non catégorisée',
        'confirmed_plan' => 'plan confirmé',
        'linked_plan' => 'plan lié',
        'delete_confirm' => 'Supprimer cette transaction ?',
        'delete_confirm_linked' => 'Supprimer cette transaction et son mouvement planifié lié ?',
    ],

    'form' => [
        'amount' => 'Montant (:currency)',
        'close_label' => 'Fermer la fenêtre d\'ajout de transaction',
    ],

];
