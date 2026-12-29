<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BudgetMonthNavigationTest extends TestCase
{
    use RefreshDatabase;

    private function budgetFor(User $user): Budget
    {
        return Budget::factory()->create([
            'user_id' => $user->id,
            'start_month' => '2024-01-01',
            'start_amount' => 1000,
        ]);
    }

    public function test_navigation_shows_adjacent_month_labels_and_current_month_heading()
    {
        $user = User::factory()->create();
        $budget = $this->budgetFor($user);

        $response = $this->actingAs($user)->get(route('budgets.show', ['id' => $budget->id, 'month' => '2024-03']));

        $response->assertStatus(200);
        $response->assertSee('aria-label="Choose a month"', false);
        $response->assertSee('aria-label="Previous month, February 2024"', false);
        $response->assertSee('aria-label="Next month, April 2024"', false);
        $response->assertSee('>Feb 2024</span>', false);
        $response->assertSee('>Apr 2024</span>', false);
        $response->assertSee('March 2024');
        // The old month input and its submit button are gone from the navigation.
        $response->assertDontSee('id="month"', false);
        $response->assertDontSee('>Go</button>', false);
    }

    public function test_previous_month_is_disabled_at_the_budget_start_month()
    {
        $user = User::factory()->create();
        $budget = $this->budgetFor($user);

        $response = $this->actingAs($user)->get(route('budgets.show', ['id' => $budget->id, 'month' => '2024-01']));

        $response->assertStatus(200);
        $response->assertDontSee('Previous month', false);
        $response->assertSee('Next month', false);
        $response->assertSee('January 2024');
    }

    public function test_next_month_is_disabled_at_the_current_month()
    {
        $user = User::factory()->create();
        $budget = $this->budgetFor($user);

        $response = $this->actingAs($user)->get(route('budgets.show', ['id' => $budget->id, 'month' => now()->format('Y-m')]));

        $response->assertStatus(200);
        $response->assertDontSee('Next month', false);
        $response->assertSee('Previous month', false);
        $response->assertSee(now()->format('F Y'));
    }

    public function test_invalid_month_param_falls_back_to_default_month()
    {
        $user = User::factory()->create();
        $budget = $this->budgetFor($user);

        $response = $this->actingAs($user)->get(route('budgets.show', ['id' => $budget->id, 'month' => 'not-a-month']));

        $response->assertStatus(200);
        $response->assertSee('January 2024');
    }

    public function test_month_before_start_month_is_clamped_to_start_month()
    {
        $user = User::factory()->create();
        $budget = $this->budgetFor($user);

        $response = $this->actingAs($user)->get(route('budgets.show', ['id' => $budget->id, 'month' => '2023-05']));

        $response->assertStatus(200);
        $response->assertSee('January 2024');
        $response->assertDontSee('Previous month', false);
    }

    public function test_month_param_does_not_overflow_on_short_months()
    {
        Carbon::setTestNow(Carbon::create(2024, 1, 31));

        $user = User::factory()->create();
        $budget = $this->budgetFor($user);

        // On Jan 31, parsing "2024-02" (February has 29 days in 2024) must not
        // overflow into March. The page should display February 2024.
        $response = $this->actingAs($user)->get(route('budgets.show', ['id' => $budget->id, 'month' => '2024-02']));

        $response->assertStatus(200);
        $response->assertSee('February 2024');
        $response->assertDontSee('March 2024');

        Carbon::setTestNow();
    }
}
