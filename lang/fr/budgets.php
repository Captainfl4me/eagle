<?php

return [

    'index' => [
        'title' => 'Mes budgets',
        'heading' => 'Mes budgets',
        'subtitle' => 'Consultez les soldes et ouvrez un budget pour gérer son activité mensuelle.',
        'create' => 'Créer un budget',
        'empty_title' => 'Pas encore de budget',
        'empty_text' => 'Créez votre première enveloppe pour commencer à planifier vos dépenses mensuelles.',
        'empty_cta' => 'Créez votre premier budget',
        'view_label' => 'Voir le budget :name',
        'envelope' => 'Solde de l\'enveloppe',
        'started' => 'Commencé en :month',
    ],

    'create' => [
        'title' => 'Créer un budget',
        'back' => '← Retour aux budgets',
        'heading' => 'Créer un nouveau budget',
        'subtitle' => 'Configurez une enveloppe et son solde de départ.',
        'name' => 'Nom du budget',
        'name_placeholder' => 'ex. Courses mensuelles',
        'start_month' => 'Mois de départ',
        'start_amount' => 'Montant de départ (:currency)',
        'amount_placeholder' => 'ex. 500,00',
        'submit' => 'Créer le budget',
    ],

    'show' => [
        'back' => '← Retour aux budgets',
        'started' => 'Commencé en :month',
        'view_transactions' => 'Voir les transactions',

        'alert' => [
            'title' => 'Alerte : enveloppe négative',
            'text' => 'L\'enveloppe cumulée passe en négatif en : :months.',
            'resolve' => 'Résoudre avec un transfert',
        ],

        'summary' => [
            'label' => 'Résumé du budget',
            'start_amount' => 'Montant de départ',
            'envelope' => 'Solde de l\'enveloppe',
            'budgeted' => 'Budgété',
            'spent' => 'Dépensé (net)',
        ],

        'month_nav' => [
            'title' => 'Choisissez un mois',
            'previous_label' => 'Mois précédent, :month',
            'next_label' => 'Mois suivant, :month',
            'month' => 'Mois',
        ],

        'details' => [
            'title' => 'Détails du mois',
            'budgeted_amount' => 'Montant budgété (:currency)',
            'spent' => 'Dépensé (net)',
            'spent_help' => 'Calculé à partir des transactions catégorisées dans ce budget (débits moins crédits).',
            'categorize_link' => 'Catégoriser les transactions',
            'spent_help_unset_before' => 'Calculé à partir des transactions catégorisées de ce mois-ci, mais',
            'not_counted' => 'pas encore compté dans le total ci-dessus',
            'spent_help_unset_after' => ': enregistrez ce mois ci-dessous pour créer sa fiche et l\'inclure.',
            'save' => 'Enregistrer le mois',
        ],

        'transfer' => [
            'title' => 'Transférer de l\'argent',
            'help' => 'Déplacez de l\'argent vers ce budget depuis un autre budget pour :month.',
            'recipient' => 'Budget destinataire',
            'source' => 'Budget source',
            'source_placeholder' => 'Sélectionnez un budget depuis lequel transférer…',
            'source_option' => ':name — net :amount',
            'month' => 'Mois',
            'amount' => 'Montant (:currency)',
            'submit' => 'Ajouter le transfert',
        ],

        'transfers' => [
            'title' => 'Transferts · :month',
            'view_all' => 'Voir tous les transferts',
            'empty' => 'Aucun transfert pour ce mois.',
            'delete_confirm' => 'Supprimer ce transfert ?',
            'amount' => 'Montant du transfert',
        ],

        'advanced' => [
            'title' => 'Paramètres avancés',
            'from_month' => 'Du mois',
            'to_month' => 'Au mois',
            'budgeted_amount' => 'Montant budgété',
            'help' => 'Définit le montant budgété sur chaque mois de la plage.',
            'submit' => 'Appliquer à la plage de mois',
        ],

        'danger' => [
            'title' => 'Zone dangereuse',
            'heading' => 'Supprimer ce budget',
            'help' => 'Cette action supprime définitivement le budget et toutes ses données.',
            'confirm' => 'Voulez-vous vraiment supprimer ce budget et toutes ses données ?',
            'submit' => 'Supprimer le budget',
        ],
    ],

];
