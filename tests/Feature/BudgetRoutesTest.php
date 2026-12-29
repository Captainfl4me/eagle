<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BudgetRoutesTest extends TestCase
{
    use RefreshDatabase;

    public function test_budget_index_requires_authentication()
    {
        $response = $this->get(route('budgets.index'));
        $response->assertRedirect(route('login'));
    }

    public function test_guest_sees_welcome_page_at_root()
    {
        $response = $this->get('/');
        $response->assertStatus(200);
        $response->assertSee('Take control of your money with');
        $response->assertSee('Get started');
        $response->assertSee('Dashboard preview');
        $response->assertSee('Monthly tracking');
        $response->assertSee('Reallocations');
    }

    public function test_authenticated_user_sees_dashboard_at_root()
    {
        $user = User::create([
            'username' => 'testuser',
            'password' => bcrypt('password123'),
        ]);

        $response = $this->actingAs($user)->get('/');
        $response->assertStatus(200);
        $response->assertSee('Dashboard');
    }

    public function test_dashboard_renders_envelope_and_cashflow_charts()
    {
        $user = User::create([
            'username' => 'chartuser',
            'password' => bcrypt('password123'),
        ]);

        // Two budgets with known envelope totals.
        $housing = $user->budgets()->create([
            'name' => 'Housing',
            'start_month' => '2026-01-01',
            'start_amount' => 2000,
        ]);
        $user->budgets()->create([
            'name' => 'Food',
            'start_month' => '2026-01-01',
            'start_amount' => 600,
        ]);

        // Latest (Feb 2026) budgeted vs realized for the cash-flow chart.
        // Realized comes from the categorized transactions now.
        $housing->months()->create([
            'month' => '2026-02-01',
            'budgeted_amount' => 2000,
        ]);
        $this->realize($housing, '2026-02-15', 1750);

        $response = $this->actingAs($user)->get('/?month=2026-02');
        $response->assertStatus(200);

        $response->assertSee('id="envelope-chart"', false);
        $response->assertSee('id="cashflow-chart"', false);
        $response->assertDontSee('id="pie-chart"', false);
        $response->assertSee('chart-container', false);
        $response->assertSee('min-w-0', false);
        $response->assertSee('February 2026');

        $response->assertSee('Housing', false);
        $response->assertSee('Food', false);
        $response->assertSee('2000', false);
        $response->assertSee('600', false);
        $response->assertSee('2250', false);
        $response->assertSee('1750', false);
        $response->assertSee('data-values', false);
        $response->assertSee('data-budgeted', false);
        $response->assertSee('data-realized', false);
    }

    public function test_budget_show_links_to_the_filtered_transactions_page()
    {
        $user = User::factory()->create();
        $budget = $user->budgets()->create([
            'name' => 'Test Budget',
            'start_month' => '2024-01-01',
            'start_amount' => 1000,
        ]);

        $response = $this->actingAs($user)->get(route('budgets.show', ['id' => $budget->id, 'month' => '2024-01']));

        $response->assertStatus(200);
        // The button targets the transactions page pre-filtered to this budget
        // and the currently displayed month.
        $response->assertSee('View transactions');
        // The href is HTML-escaped in the markup (& → &amp;), so assert with
        // the default escaping rather than raw.
        $response->assertSee(route('transactions.index', ['month' => '2024-01', 'budget' => $budget->id]));
    }

    public function test_budget_show_requires_authentication()
    {
        // Create a budget for a user
        $user = User::create([
            'username' => 'testuser',
            'password' => bcrypt('password123'),
        ]);
        $budget = $user->budgets()->create([
            'name' => 'Test Budget',
            'start_month' => '2024-01-01',
            'start_amount' => 1000,
        ]);

        // Attempt to access without auth
        $response = $this->get(route('budgets.show', $budget->id));
        $response->assertRedirect(route('login'));
    }

    public function test_dashboard_month_param_does_not_overflow_on_short_months()
    {
        Carbon::setTestNow(Carbon::create(2026, 1, 31));

        $user = User::create([
            'username' => 'overflowuser',
            'password' => bcrypt('password123'),
        ]);
        $user->budgets()->create([
            'name' => 'Housing',
            'start_month' => '2026-01-01',
            'start_amount' => 2000,
        ]);

        // On Jan 31, parsing "2026-02" (February has 28 days in 2026) must not
        // overflow into March. The dashboard should display February 2026.
        $response = $this->actingAs($user)->get('/?month=2026-02');
        $response->assertStatus(200);
        $response->assertSee('February 2026');
        $response->assertDontSee('March 2026');

        Carbon::setTestNow();
    }
}
