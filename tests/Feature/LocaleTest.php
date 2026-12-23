<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_locale_is_english(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('lang="en"', false)
            ->assertSee('Take control of your money with')
            ->assertSee('Get started');
    }

    public function test_locale_switch_stores_the_session_and_redirects_back(): void
    {
        $response = $this->get('/locale/fr?redirect=/login');

        $response->assertRedirect('/login');
        $response->assertSessionHas('locale', 'fr');
    }

    public function test_supported_locales_are_en_and_fr(): void
    {
        $this->get('/locale/en')->assertSessionHas('locale', 'en');
        $this->get('/locale/fr')->assertSessionHas('locale', 'fr');
    }

    public function test_unsupported_locale_returns_404(): void
    {
        $this->get('/locale/de')->assertNotFound();
        $this->get('/locale/fr_FR')->assertNotFound();
    }

    public function test_redirect_target_is_restricted_to_local_paths(): void
    {
        $this->get('/locale/fr?redirect='.urlencode('//evil.example.com'))->assertRedirect('/');
        $this->get('/locale/fr?redirect='.urlencode('https://evil.example.com'))->assertRedirect('/');
        $this->get('/locale/fr')->assertRedirect('/');
    }

    public function test_french_session_renders_french_strings_and_html_lang(): void
    {
        $this->withSession(['locale' => 'fr'])
            ->get('/')
            ->assertOk()
            ->assertSee('lang="fr"', false)
            ->assertSee('Prenez le contrôle de votre argent avec')
            ->assertSee('Se connecter');
    }

    public function test_locale_choice_persists_across_requests(): void
    {
        $this->get('/locale/fr?redirect=/login')->assertRedirect('/login');

        $this->get('/login')
            ->assertOk()
            ->assertSee('lang="fr"', false)
            ->assertSee('Connectez-vous à');

        $this->get('/locale/en?redirect=/login')->assertRedirect('/login');

        $this->get('/login')
            ->assertOk()
            ->assertSee('lang="en"', false)
            ->assertSee('Log in to');
    }

    public function test_unknown_session_locale_falls_back_to_the_default(): void
    {
        $this->withSession(['locale' => 'de'])
            ->get('/')
            ->assertOk()
            ->assertSee('lang="en"', false)
            ->assertSee('Take control of your money with');
    }

    public function test_validation_messages_are_translated(): void
    {
        $this->withSession(['locale' => 'fr'])->post('/login', [
            'username' => '',
            'password' => '',
        ]);

        $this->get('/login')
            ->assertOk()
            ->assertSee('obligatoire');
    }

    public function test_flash_messages_are_translated(): void
    {
        $this->withSession(['locale' => 'fr'])->post('/register', [
            'username' => 'frenchuser',
            'password' => 'password-123',
            'password_confirmation' => 'password-123',
        ]);

        $this->get('/login')
            ->assertOk()
            ->assertSee('Compte créé avec succès');
    }

    public function test_dates_are_rendered_in_the_selected_language(): void
    {
        $user = User::create([
            'username' => 'dateuser',
            'password' => bcrypt('password123'),
        ]);

        $this->actingAs($user)->withSession(['locale' => 'fr'])
            ->get('/?month=2024-01')
            ->assertOk()
            ->assertSee('janvier 2024');

        $this->actingAs($user)->withSession(['locale' => 'en'])
            ->get('/?month=2024-01')
            ->assertOk()
            ->assertSee('January 2024');
    }

    public function test_language_switcher_is_rendered_with_local_redirect_targets(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('hreflang="fr"', false)
            ->assertSee('aria-current="true"', false)
            ->assertSee('/locale/fr', false);

        $this->withSession(['locale' => 'fr'])->get('/login')
            ->assertOk()
            ->assertSee('hreflang="en"', false)
            ->assertSee('aria-current="true"', false)
            ->assertSee('/locale/en', false);
    }
}
