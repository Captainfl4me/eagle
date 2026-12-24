<?php

return [

    /*
    | Flash messages and form error messages produced by the controllers.
    */

    'login_failed' => 'The provided credentials do not match our records.',
    'account_created' => 'Account created successfully. You can now sign in.',

    'budget_created' => 'Budget created successfully.',
    'budget_deleted' => 'Budget deleted successfully.',
    'month_updated' => 'Month updated.',
    'months_range_updated' => 'Budgeted amount set for :count month(s).',
    'previous_month_required' => 'Previous month :month must be created first.',
    'month_range_too_long' => 'The month range cannot exceed :max months.',
    'from_month_before_start' => 'From month cannot be before the budget start month (:month).',

    'transfer_added' => 'Transfer added.',
    'transfer_updated' => 'Transfer updated.',
    'transfer_deleted' => 'Transfer deleted.',
    'source_budget_invalid' => 'The selected source budget is invalid.',
    'reallocate_same_budget' => 'Cannot reallocate within the same budget.',
    'reallocation_exists' => 'A reallocation from this source already exists for that month. Edit it instead.',

    'transaction_added' => 'Transaction added.',
    'transaction_updated' => 'Transaction updated.',
    'transaction_deleted' => 'Transaction deleted.',
    'budget_invalid' => 'The selected budget is invalid.',

    'rule_added' => 'Rule added.',
    'rule_updated' => 'Rule updated.',
    'rule_deleted' => 'Rule deleted.',
    'rules_applied' => ':count transaction newly categorized.|:count transactions newly categorized.',

    'password_updated' => 'Password updated successfully!',
    'current_password_incorrect' => 'The current password is incorrect.',

    'mcp_token_created' => "MCP token ':name' created. Copy it now, it will not be shown again.",
    'mcp_token_updated' => "Permission of token ':name' updated to ':scope'.",
    'mcp_token_revoked' => "MCP token ':name' revoked.",

    'bank_account_added' => 'Added :count bank account.|Added :count bank accounts.',
    'bank_account_skipped' => ':count already registered.',
    'bank_account_renamed' => 'Bank account renamed.',
    'bank_account_removed' => 'Bank account removed.',
    'sync_already_in_progress' => 'A sync is already in progress for this bank account (:name).',
    'sync_queued' => 'Sync queued for “:name”.',
    'invalid_account_id' => 'Invalid account id: :id',
    'select_one_account' => 'Select at least one account.',
    'accounts_already_registered' => 'These bank accounts are already registered.',
    'invalid_option_line' => 'Invalid line (expected key=value): :line',
    'invalid_option_name' => 'Invalid option name: :key',

    'planned_added' => 'Planned transaction added. It is not included in realized totals yet.',
    'planned_updated' => 'Planned transaction updated.',
    'planned_confirmed' => 'Transaction confirmed. It is now included in realized totals.',
    'planned_matched' => 'Transaction matched and confirmed. The actual transaction is included in totals once.',
    'planned_reopened_matched' => 'Transaction moved back to pending. The matched actual transaction remains in your activity.',
    'planned_reopened' => 'Transaction moved back to pending and removed from realized totals.',
    'planned_deleted_matched' => 'Planned transaction deleted. The matched actual transaction was kept.',
    'planned_deleted' => 'Planned transaction deleted.',

    /*
    | Raised by App\Services\PlannedTransactionMatcher as exception messages
    | (translation keys) and translated by PlannedTransactionController.
    */
    'match_not_overdue' => 'Only an overdue pending planned transaction can be matched.',
    'match_not_available' => 'The selected transaction is not an available match for this planned transaction.',
    'match_already_matched' => 'The selected transaction is already matched to another planned transaction.',

];
