<?php

return [

    'title' => 'Politique de confidentialité',
    'heading' => 'Politique de confidentialité',
    'intro' => ':app est conçu avec la confidentialité comme principe fondamental. Cette page explique comment vos données sont traitées.',

    'self_hosted_title' => 'Auto-hébergé par conception',
    'self_hosted_text' => ':app est une application auto-hébergée. Votre instance fonctionne sur votre propre infrastructure et toutes vos données sont stockées localement sur votre serveur. L\'éditeur n\'exploite aucun serveur, ne collecte aucune télémétrie et n\'a accès à aucune de vos données.',

    'data_title' => 'Données stockées sur votre instance',
    'data_text' => 'Votre instance stocke les données suivantes dans sa base de données locale :',
    'data_items' => [
        'account' => 'Informations de compte (nom d\'utilisateur, mot de passe hashé)',
        'budgets' => 'Budgets, montants mensuels et réallocations',
        'transactions' => 'Transactions et catégories',
        'bank' => 'Identifiants bancaires et transactions synchronisées (uniquement si vous activez la synchronisation bancaire)',
    ],

    'third_party_title' => 'Services tiers',
    'third_party_text' => 'Aucune donnée n\'est envoyée à un tiers par défaut. Si vous activez la fonction optionnelle de synchronisation bancaire, votre instance se connecte directement à votre banque via woob pour récupérer vos transactions. Cette connexion se fait de votre serveur vers votre banque — aucun serveur intermédiaire n\'est impliqué.',

    'cookies_title' => 'Cookies',
    'cookies_text' => ':app utilise uniquement un cookie de session, strictement nécessaire à l\'authentification. Aucun cookie de suivi ou publicitaire n\'est utilisé.',

    'rights_title' => 'Vos droits',
    'rights_text' => 'Comme vous hébergez votre propre instance, vous avez un contrôle total sur vos données. Vous pouvez les exporter ou les supprimer à tout moment en administrant votre instance directement. Pour toute question, contactez l\'éditeur à :email.',

];
