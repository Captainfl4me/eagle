<?php

return [

    'title' => 'Transactions planifiées',
    'subtitle' => 'Planifiez les débits, crédits et remboursements futurs, puis confirmez-les lorsque l\'argent bouge réellement.',
    'view_actual' => 'Voir les transactions réelles',

    'note' => [
        'strong' => 'En attente signifie planifié, pas dépensé.',
        'text' => 'Les mouvements en attente restent hors des totaux réalisés. Confirmez un mouvement manuellement ou choisissez une transaction réelle suggérée lorsque sa date prévue est dépassée. Les transactions manuelles et synchronisées peuvent toutes deux être associées.',
    ],

    'empty_budgets' => [
        'title' => 'Créez d\'abord un budget',
        'text' => 'Les mouvements planifiés sont catégorisés dans l\'un de vos budgets.',
        'cta' => 'Créer un budget',
    ],

    'add' => [
        'title' => 'Planifier un mouvement',
        'help' => 'Ajoutez la date prévue maintenant. Vous pourrez confirmer la date réelle plus tard.',
    ],

    'filters' => [
        'label' => 'Filtrer les transactions planifiées',
        'status' => 'Statut',
        'all_statuses' => 'Tous les statuts',
        'pending' => 'En attente',
        'completed' => 'Confirmé',
        'type' => 'Type',
        'all_types' => 'Tous les types',
        'apply' => 'Appliquer les filtres',
        'reset_label' => 'Réinitialiser les filtres des transactions planifiées',
        'reset' => 'Réinitialiser',
    ],

    'plan' => [
        'title' => 'Votre plan',
        'shown' => ':count mouvement affiché|:count mouvements affichés',
        'empty_filtered' => 'Aucun mouvement ne correspond à ces filtres',
        'empty' => 'Pas encore de mouvement planifié',
        'empty_filtered_help' => 'Essayez un autre statut, type ou budget.',
        'empty_help' => 'Utilisez le formulaire pour ajouter votre premier débit, crédit ou remboursement futur.',
        'reset_filters' => 'Réinitialiser les filtres',
        'needs_confirmation' => 'Nécessite une confirmation',
        'pending_count' => ':count en attente',
        'confirmed_title' => 'Mouvements confirmés',
        'confirmed_count' => ':count confirmés',
    ],

    'types' => [
        'debit' => 'Débit',
        'credit' => 'Crédit',
        'refund' => 'Remboursement',
        'debit_description' => 'Argent qui sort',
        'credit_description' => 'Argent qui entre',
        'refund_description' => 'Argent rendu',
    ],

    'status' => [
        'pending' => 'En attente',
        'confirmed' => 'Confirmé',
        'overdue' => 'En retard',
    ],

    'transaction' => [
        'movement' => 'Mouvement :type',
        'planned_date' => 'Date prévue :',
        'actual_date' => 'Date réelle :',
        'overdue_text' => 'La date prévue est dépassée. Choisissez une correspondance suggérée ci-dessous ou confirmez le mouvement manuellement.',
        'signed_amount' => 'Montant signé : ',

        'matched' => [
            'title' => 'Transaction réelle associée',
            'fallback' => 'Transaction réelle n° :id',
            'help' => 'La transaction réelle liée est incluse une seule fois dans l\'activité mensuelle et les totaux réalisés.',
        ],

        'matches' => [
            'title' => 'Correspondances suggérées',
            'help' => 'Transactions réelles du même montant, de la même catégorie et de la même direction, datées du jour de la date prévue ou après. Les transactions manuelles et synchronisées sont incluses.',
            'close_label' => 'Clore avec la transaction : :description, :date',
            'fallback' => 'Transaction réelle n° :id',
            'fallback_short' => 'transaction n° :id',
            'synced' => 'Synchronisée',
            'manual' => 'Manuelle',
            'close' => 'Clore la transaction planifiée avec cette transaction réelle',
            'empty' => 'Aucune transaction réelle disponible ne correspond à ces critères pour le moment.',
        ],

        'confirm' => [
            'title' => 'Confirmer le mouvement',
            'actual_date' => 'Date réelle',
            'help' => 'La date du jour par défaut. Utilisez la date à laquelle l\'argent a réellement bougé ; elle contrôle l\'activité mensuelle et les totaux réalisés.',
            'submit' => 'Confirmer et inclure dans les totaux',
        ],

        'reopen' => [
            'confirm_matched' => 'Remettre ce mouvement en attente ? La transaction réelle associée restera dans votre activité.',
            'confirm' => 'Remettre ce mouvement en attente ? Il sera retiré des totaux réalisés.',
            'submit' => 'Remettre en attente',
        ],

        'delete' => [
            'confirm_matched' => 'Supprimer ce mouvement planifié ? La transaction réelle associée sera conservée.',
            'confirm_pending' => 'Supprimer ce mouvement planifié ? Cette action est irréversible.',
            'confirm_confirmed' => 'Supprimer ce mouvement confirmé et le retirer des totaux réalisés ? Cette action est irréversible.',
        ],
    ],

    'form' => [
        'type_legend' => 'Type de mouvement',
        'description_placeholder' => 'ex. Loyer, salaire ou remboursement fournisseur',
        'amount' => 'Montant (:currency)',
        'planned_date' => 'Date prévue',
        'planned_date_help' => 'Date attendue ; les dates passées sont signalées comme en retard.',
        'actual_date' => 'Date réelle',
        'actual_date_matched_help' => 'Cette date provient de la transaction réelle associée.',
        'actual_date_help' => 'Utilisée pour l\'activité mensuelle et les totaux budgétaires réalisés.',
        'submit' => 'Ajouter au plan',
    ],

];
