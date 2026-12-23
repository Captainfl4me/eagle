<?php

return [

    'title' => 'Tableau de bord',
    'subtitle' => 'Les soldes de vos enveloppes et l\'activité enregistrée pour :month.',
    'create_budget' => 'Créer un budget',
    'add_transaction' => 'Ajouter une transaction',

    'month_nav' => [
        'label' => 'Mois du tableau de bord',
        'input_label' => 'Mois du tableau de bord',
    ],

    'alert' => [
        'title' => 'Alerte :',
        'text' => 'L\'enveloppe passe en négatif pour le(s) budget(s) suivant(s). Résolvez chacun en ajoutant un transfert.',
        'resolve' => 'Résoudre',
    ],

    'empty' => [
        'title' => 'Bienvenue sur votre tableau de bord budgétaire',
        'text' => 'Commencez par créer une enveloppe. Ajoutez ensuite son montant budgété mensuel et catégorisez des transactions pour voir votre solde ici.',
        'cta' => 'Créez votre premier budget',
    ],

    'summary' => [
        'label' => 'Résumé mensuel',
        'envelope' => 'Solde total des enveloppes',
        'budgeted' => 'Budgété ce mois-ci',
        'spent' => 'Dépensé (net) ce mois-ci',
    ],

    'envelope_chart' => [
        'title' => 'Soldes des enveloppes',
        'help' => 'Soldes signés par budget. Les valeurs négatives apparaissent de l\'autre côté de zéro.',
        'canvas_label' => 'Soldes signés des enveloppes par budget pour :month. Un tableau de données suit.',
        'canvas_fallback' => 'Voir le tableau des données d\'enveloppe ci-dessous.',
        'table_toggle' => 'Voir le tableau des données d\'enveloppe',
        'table_caption' => 'Soldes des enveloppes pour :month',
        'dataset_label' => 'Solde de l\'enveloppe',
    ],

    'cashflow_chart' => [
        'title' => 'Flux de trésorerie · :month',
        'help' => 'Montants budgétés vs dépensés (nets) enregistrés pour le même mois sélectionné.',
        'canvas_label' => 'Montants budgétés versus dépensés nets par budget pour :month. Un tableau de données suit.',
        'canvas_fallback' => 'Voir le tableau des flux de trésorerie ci-dessous.',
        'table_toggle' => 'Voir le tableau des flux de trésorerie',
        'table_caption' => 'Montants budgétés et dépensés nets pour :month',
        'budgeted_label' => 'Budgété',
        'spent_label' => 'Dépensé (net)',
    ],

    'table' => [
        'budget' => 'Budget',
        'balance' => 'Solde',
        'budgeted' => 'Budgété',
        'spent' => 'Dépensé (net)',
    ],

    'budgets' => [
        'title' => 'Vos budgets',
        'view_label' => 'Voir :name pour :month',
        'envelope' => 'Solde de l\'enveloppe',
        'overall' => 'au total',
    ],

];
