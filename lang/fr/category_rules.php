<?php

return [

    'title' => 'Règles de catégorisation',
    'back' => '← Retour aux transactions',
    'subtitle' => 'Les transactions synchronisées sont automatiquement catégorisées selon la première règle dont le mot-clé apparaît dans le nom de la transaction, sans tenir compte de la casse.',

    'empty_budgets' => [
        'title' => 'Créez d\'abord un budget',
        'text' => 'Les règles classent les transactions dans l\'un de vos budgets.',
        'cta' => 'Créer un budget',
    ],

    'add' => [
        'title' => 'Ajouter une règle',
        'help' => 'Exemple : mot-clé « super u » → Alimentation.',
        'pattern' => 'Mot-clé contenu dans le nom',
        'submit' => 'Ajouter la règle',
    ],

    'list' => [
        'title' => 'Vos règles',
        'empty' => 'Pas encore de règle.',
        'delete_confirm' => 'Supprimer cette règle ? Les transactions existantes gardent leur catégorie.',
        'pattern' => 'Mot-clé',
    ],

    'apply' => [
        'title' => 'Appliquer les règles aux transactions existantes',
        'help' => 'Les règles s\'appliquent normalement lors de l\'import. Cette action met à jour les transactions synchronisées existantes non catégorisées.',
        'submit' => 'Appliquer les règles aux transactions non catégorisées existantes',
    ],

];
