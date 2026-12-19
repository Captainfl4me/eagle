<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\Reallocation;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UiFeedbackTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Budget $budget;

    private Budget $source;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->budget = Budget::factory()->create([
            'user_id' => $this->user->id,
            'name' => 'Recipient',
            'start_month' => '2024-01-01',
            'start_amount' => 1000,
        ]);
        $this->source = Budget::factory()->create([
            'user_id' => $this->user->id,
            'name' => 'Source',
            'start_month' => '2024-01-01',
            'start_amount' => 500,
        ]);
        $this->actingAs($this->user);
    }

    public function test_duplicate_reallocation_error_is_rendered_on_the_budget_page(): void
    {
        Reallocation::create([
            'recipient_budget_id' => $this->budget->id,
            'source_budget_id' => $this->source->id,
            'month' => '2024-02-01',
            'amount' => 100,
        ]);

        $url = route('budgets.show', ['id' => $this->budget->id, 'month' => '2024-02']);
        $this->from($url)->post(route('reallocations.store', $this->budget->id), [
            'source_budget_id' => $this->source->id,
            'month' => '2024-02',
            'amount' => 100,
        ]);

        $this->get($url)
            ->assertOk()
            ->assertSee('data-error-summary', false)
            ->assertSee('reallocation_amount-error', false)
            ->assertSee('already exists');
    }

    public function test_non_contiguous_month_error_is_visible_and_input_is_preserved(): void
    {
        $url = route('budgets.show', ['id' => $this->budget->id, 'month' => '2024-03']);
        $this->from($url)->post(route('budgets.updateMonth', $this->budget->id), [
            'month' => '2024-03-01',
            'budgeted_amount' => 1200,
        ]);

        $this->get($url)
            ->assertOk()
            ->assertSee('data-error-summary', false)
            ->assertSee('month-error', false)
            ->assertSee('must be created first')
            ->assertSee('value="1200"', false);
    }

    public function test_profile_password_error_is_in_the_summary_and_next_to_the_field(): void
    {
        $this->from(route('profile'))->post(route('profile.password'), [
            'current_password' => 'wrong',
            'new_password' => 'new-password-123',
            'new_password_confirmation' => 'new-password-123',
        ]);

        $this->get(route('profile'))
            ->assertOk()
            ->assertSeeInOrder([
                'data-error-summary',
                'id="current_password"',
                'id="current_password-error"',
                'The current password is incorrect.',
                'Bank accounts',
            ], false);
    }

    public function test_budget_delete_status_is_visible_on_the_index(): void
    {
        $this->delete(route('budgets.destroy', $this->budget->id));

        $this->get(route('budgets.index'))
            ->assertOk()
            ->assertSee('role="status"', false)
            ->assertSee('Budget deleted successfully.');
    }

    public function test_budget_form_controls_have_associated_labels(): void
    {
        $response = $this->get(route('budgets.show', ['id' => $this->budget->id, 'month' => '2024-01']));
        $response->assertOk();

        $document = new DOMDocument;
        libxml_use_internal_errors(true);
        $document->loadHTML($response->getContent());
        $xpath = new DOMXPath($document);
        $controls = $xpath->query('//input[not(@type="hidden")] | //select | //textarea');

        $this->assertGreaterThan(0, $controls->length);
        foreach ($controls as $control) {
            $id = $control->getAttribute('id');
            $this->assertNotSame('', $id, 'Every form control needs an id.');
            $labels = $xpath->query('//label[@for="'.$id.'"]');
            $this->assertTrue(
                $labels->length > 0 || $control->getAttribute('aria-label') !== '' || $control->getAttribute('aria-labelledby') !== '',
                "Control #{$id} has no associated label.",
            );
        }
    }

    public function test_transaction_dialog_has_native_accessible_semantics(): void
    {
        $this->get(route('transactions.index', ['month' => '2024-01']))
            ->assertOk()
            ->assertSee('<dialog', false)
            ->assertSee('aria-labelledby="add-transaction-title"', false)
            ->assertSee('data-initial-focus', false);

        $script = file_get_contents(public_path('js/modal.js'));
        $this->assertStringContainsString('showModal()', $script);
        $this->assertStringContainsString('activeOpener.focus()', $script);
    }

    public function test_navigation_marks_the_current_page(): void
    {
        $response = $this->get(route('budgets.index'));
        $document = new DOMDocument;
        libxml_use_internal_errors(true);
        $document->loadHTML($response->getContent());
        $xpath = new DOMXPath($document);
        $current = $xpath->query('//nav//a[@aria-current="page"]');

        $this->assertSame(1, $current->length);
        $this->assertSame('Budgets', trim($current->item(0)->textContent));
    }

    public function test_dashboard_cashflow_uses_the_selected_month(): void
    {
        $this->budget->forceFill(['created_at' => now()->subMinute()])->save();
        $this->source->forceFill(['created_at' => now()])->save();
        $this->budget->months()->create(['month' => '2024-01-01', 'budgeted_amount' => 100]);
        $this->budget->months()->create(['month' => '2024-02-01', 'budgeted_amount' => 200]);

        $this->get('/?month=2024-01')->assertSee("data-budgeted='[0,100]'", false);
        $this->get('/?month=2024-02')->assertSee("data-budgeted='[0,200]'", false);
    }

    public function test_font_is_self_hosted(): void
    {
        $this->get(route('login'))->assertDontSee('fonts.bunny.net');

        $this->assertFileExists(public_path('fonts/instrument-sans.woff2'));
        $this->assertFileExists(public_path('fonts/OFL.txt'));
    }
}
