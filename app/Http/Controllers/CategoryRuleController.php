<?php

namespace App\Http\Controllers;

use App\Models\Budget;
use App\Models\CategoryRule;
use App\Services\CategoryRuleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * User-managed rules auto-categorizing synced transactions by name:
 * "super u" → Food, etc. Managed on their own page; applied at import
 * time (BankSyncService) and on demand via the apply action.
 */
class CategoryRuleController extends Controller
{
    /**
     * List the user's rules with the add form.
     */
    public function index()
    {
        $rules = CategoryRule::where('user_id', Auth::id())
            ->with('budget')
            ->orderBy('id')
            ->get();

        $budgets = Budget::where('user_id', Auth::id())
            ->orderBy('name')
            ->get();

        return view('category-rules.index', [
            'rules' => $rules,
            'budgets' => $budgets,
        ]);
    }

    /**
     * Create a rule.
     */
    public function store(Request $request)
    {
        $budget = $this->validatedBudget($request);
        if ($budget === null) {
            return redirect()->route('category-rules.index')
                ->withErrors(['budget_id' => __('messages.budget_invalid')])
                ->withInput();
        }

        $data = $this->validateRule($request);

        CategoryRule::create([
            'user_id' => Auth::id(),
            'budget_id' => $budget->id,
            'pattern' => $data['pattern'],
        ]);

        return redirect()->route('category-rules.index')
            ->with('status', __('messages.rule_added'));
    }

    /**
     * Update a rule's pattern and/or budget.
     */
    public function update(Request $request, $id)
    {
        $rule = CategoryRule::where('user_id', Auth::id())->findOrFail($id);

        $budget = $this->validatedBudget($request);
        if ($budget === null) {
            return redirect()->route('category-rules.index')
                ->withErrors(['budget_id' => __('messages.budget_invalid')])
                ->withInput();
        }

        $data = $this->validateRule($request, (int) $rule->id);

        $rule->update([
            'budget_id' => $budget->id,
            'pattern' => $data['pattern'],
        ]);

        return redirect()->route('category-rules.index')
            ->with('status', __('messages.rule_updated'));
    }

    /**
     * Delete a rule. Existing transactions keep their category.
     */
    public function destroy($id)
    {
        $rule = CategoryRule::where('user_id', Auth::id())->findOrFail($id);
        $rule->delete();

        return redirect()->route('category-rules.index')
            ->with('status', __('messages.rule_deleted'));
    }

    /**
     * Apply the user's rules to their existing uncategorized synced
     * transactions (rules normally apply at import time only).
     */
    public function apply(CategoryRuleService $rules)
    {
        $categorized = $rules->applyToUncategorized(Auth::user());

        return redirect()->route('category-rules.index')
            ->with('status', trans_choice('messages.rules_applied', $categorized, ['count' => $categorized]));
    }

    /**
     * The selected budget if it is one of the user's own, else null.
     */
    private function validatedBudget(Request $request): ?Budget
    {
        $budgetId = $request->input('budget_id');

        return is_numeric($budgetId)
            ? Budget::where('user_id', Auth::id())->find((int) $budgetId)
            : null;
    }

    /**
     * Shared validation: the pattern must contain at least one non-blank
     * character (an empty pattern would match every transaction) and is
     * unique per user (both sides are lowercased on save, so the unique
     * index is exact). The budget itself is checked in validatedBudget.
     */
    private function validateRule(Request $request, ?int $ignoreId = null): array
    {
        // Normalize the same way the model mutator stores patterns, so the
        // per-user unique check compares like with like. Only strings are
        // touched: an array input must reach the 'string' rule and fail
        // validation (422) instead of blowing up here (500).
        $pattern = $request->input('pattern');
        if (is_string($pattern)) {
            $request->merge(['pattern' => mb_strtolower(trim($pattern))]);
        }

        $unique = Rule::unique('category_rules', 'pattern')
            ->where('user_id', Auth::id());

        if ($ignoreId !== null) {
            $unique->ignore($ignoreId, 'id');
        }

        return $request->validate([
            'pattern' => ['required', 'string', 'max:255', 'regex:/\S/', $unique],
            'budget_id' => ['required', 'integer'],
        ]);
    }
}
