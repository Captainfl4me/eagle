<?php

return [

    /*
    | Messages flash et messages d'erreur de formulaire produits par les
    | contrôleurs.
    */

    'login_failed' => 'Les identifiants fournis ne correspondent pas à nos enregistrements.',
    'account_created' => 'Compte créé avec succès. Vous pouvez maintenant vous connecter.',

    'budget_created' => 'Budget créé avec succès.',
    'budget_deleted' => 'Budget supprimé avec succès.',
    'month_updated' => 'Mois mis à jour.',
    'months_range_updated' => 'Montant budgété défini pour :count mois.',
    'previous_month_required' => 'Le mois précédent (:month) doit d\'abord être créé.',
    'month_range_too_long' => 'La plage de mois ne peut pas dépasser :max mois.',
    'from_month_before_start' => 'Le mois de début ne peut pas précéder le mois de départ du budget (:month).',

    'transfer_added' => 'Transfert ajouté.',
    'transfer_updated' => 'Transfert mis à jour.',
    'transfer_deleted' => 'Transfert supprimé.',
    'source_budget_invalid' => 'Le budget source sélectionné est invalide.',
    'reallocate_same_budget' => 'Impossible de réallouer au sein du même budget.',
    'reallocation_exists' => 'Une réallocation depuis cette source existe déjà pour ce mois. Modifiez-la plutôt.',

    'transaction_added' => 'Transaction ajoutée.',
    'transaction_updated' => 'Transaction mise à jour.',
    'transaction_deleted' => 'Transaction supprimée.',
    'budget_invalid' => 'Le budget sélectionné est invalide.',

    'rule_added' => 'Règle ajoutée.',
    'rule_updated' => 'Règle mise à jour.',
    'rule_deleted' => 'Règle supprimée.',
    'rules_applied' => ':count transaction nouvellement catégorisée.|:count transactions nouvellement catégorisées.',

    'password_updated' => 'Mot de passe mis à jour avec succès !',
    'current_password_incorrect' => 'Le mot de passe actuel est incorrect.',

    'mcp_token_created' => 'Jeton MCP « :name » créé. Copiez-le maintenant, il ne sera plus montré.',
    'mcp_token_updated' => 'Permission du jeton « :name » mise à jour : :scope.',
    'mcp_token_revoked' => 'Jeton MCP « :name » révoqué.',

    'bank_account_added' => ':count compte bancaire ajouté.|:count comptes bancaires ajoutés.',
    'bank_account_skipped' => ':count déjà enregistré.|:count déjà enregistrés.',
    'bank_account_renamed' => 'Compte bancaire renommé.',
    'bank_account_removed' => 'Compte bancaire retiré.',
    'sync_already_in_progress' => 'Une synchronisation est déjà en cours pour ce compte bancaire (:name).',
    'sync_queued' => 'Synchronisation mise en file d\'attente pour « :name ».',
    'invalid_account_id' => 'Identifiant de compte invalide : :id',
    'select_one_account' => 'Sélectionnez au moins un compte.',
    'accounts_already_registered' => 'Ces comptes bancaires sont déjà enregistrés.',
    'invalid_option_line' => 'Ligne invalide (clé=valeur attendu) : :line',
    'invalid_option_name' => 'Nom d\'option invalide : :key',

    'planned_added' => 'Transaction planifiée ajoutée. Elle n\'est pas encore incluse dans les totaux réalisés.',
    'planned_updated' => 'Transaction planifiée mise à jour.',
    'planned_confirmed' => 'Transaction confirmée. Elle est maintenant incluse dans les totaux réalisés.',
    'planned_matched' => 'Transaction associée et confirmée. La transaction réelle est incluse une seule fois dans les totaux.',
    'planned_reopened_matched' => 'Transaction remise en attente. La transaction réelle associée reste dans votre activité.',
    'planned_reopened' => 'Transaction remise en attente et retirée des totaux réalisés.',
    'planned_deleted_matched' => 'Transaction planifiée supprimée. La transaction réelle associée a été conservée.',
    'planned_deleted' => 'Transaction planifiée supprimée.',

    /*
    | Levées par App\Services\PlannedTransactionMatcher comme messages
    | d'exception (clés de traduction) et traduites par
    | PlannedTransactionController.
    */
    'match_not_overdue' => 'Seule une transaction planifiée en attente et en retard peut être associée.',
    'match_not_available' => 'La transaction sélectionnée n\'est pas une correspondance disponible pour cette transaction planifiée.',
    'match_already_matched' => 'La transaction sélectionnée est déjà associée à une autre transaction planifiée.',

];
