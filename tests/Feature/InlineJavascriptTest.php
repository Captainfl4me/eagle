<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * The Content-Security-Policy (script-src 'self', see SecurityHeaders) makes
 * browsers silently ignore inline <script> blocks and inline event handlers
 * (onsubmit, onclick, ...). Any occurrence in a view is therefore dead code
 * at best — these tests keep the codebase free of them.
 */
class InlineJavascriptTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_inline_scripts_or_event_handlers_in_views()
    {
        $finder = (new Finder)->files()->in(resource_path('views'))->name('*.blade.php');

        $this->assertTrue($finder->hasResults(), 'No blade views found to scan.');

        foreach ($finder as $file) {
            $contents = file_get_contents($file->getRealPath());

            $this->assertDoesNotMatchRegularExpression(
                '/<script(?![^>]*\bsrc=)/',
                $contents,
                "{$file->getRelativePathname()}: inline <script> blocks are blocked by the CSP — move the JS to public/js/ and load it with a src."
            );
            $this->assertDoesNotMatchRegularExpression(
                '/\bon(click|submit|load|change|error|mouseover)=/',
                $contents,
                "{$file->getRelativePathname()}: inline event handlers are blocked by the CSP — use data-* attributes + public/js/confirm.js instead."
            );
        }
    }

    public function test_external_scripts_exist_and_create_page_references_them()
    {
        $this->assertFileExists(public_path('js/bank-accounts.js'));
        $this->assertFileExists(public_path('js/confirm.js'));
        $this->assertFileExists(public_path('js/sync-status.js'));
        $this->assertFileExists(public_path('css/ui.css'));

        $response = $this->actingAs(User::factory()->create())
            ->get(route('bank-accounts.create'));

        $response->assertOk();
        $response->assertSee('src="'.asset('js/bank-accounts.js').'"', false);
    }
}
