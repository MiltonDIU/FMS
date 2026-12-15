<?php

namespace Tests\Feature;

use App\Helpers\Branding;
use App\Helpers\ErrorPage;
use App\Helpers\Theme;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Theme::forget();
    }

    protected function tearDown(): void
    {
        Theme::forget();

        parent::tearDown();
    }

    protected function useTheme(string $slug): void
    {
        Cache::put('setting.active_theme', new Setting([
            'key' => 'active_theme',
            'value' => $slug,
            'type' => 'string',
        ]), 600);

        Theme::forget();
    }

    public function test_every_installed_theme_renders_a_branded_404_page(): void
    {
        $siteName = Branding::get('site_name');

        foreach (Theme::slugs() as $slug) {
            $this->useTheme($slug);

            $response = $this->get('/no-such-faculty-page-' . $slug);

            $response->assertStatus(404);
            $response->assertSee('noindex', false);
            $response->assertSee('HTTP 404');
            $response->assertSee("We couldn't find that page");
            $response->assertSee($siteName);
            $response->assertSee('Back to Directory');
        }
    }

    public function test_every_standard_error_code_renders_across_all_themes(): void
    {
        $statuses = [401, 403, 404, 419, 429, 500, 503];

        foreach (Theme::slugs() as $slug) {
            $this->useTheme($slug);

            foreach ($statuses as $status) {
                $html = ErrorPage::render($status);

                $this->assertStringContainsString("HTTP {$status}", $html, "{$slug} failed for {$status}");
                $this->assertStringContainsString(e(ErrorPage::CATALOG[$status]['title']), $html, "{$slug} missing title for {$status}");
                $this->assertStringContainsString('noindex', $html, "{$slug} missing noindex for {$status}");
            }
        }
    }

    public function test_internal_exception_messages_are_never_leaked(): void
    {
        $this->useTheme(Theme::slugs()[0]);

        $sqlLeak = ErrorPage::render(403, new HttpException(403, 'SQLSTATE[42S02]: Base table not found'));
        $this->assertStringNotContainsString('SQLSTATE', $sqlLeak);

        $modelLeak = ErrorPage::render(404, new HttpException(404, 'No query results for model [App\\Models\\Teacher]'));
        $this->assertStringNotContainsString('App\\Models\\Teacher', $modelLeak);

        $safeCustom = ErrorPage::render(403, new HttpException(403, 'This section is restricted to department heads.'));
        $this->assertStringContainsString('This section is restricted to department heads.', $safeCustom);
    }

    public function test_fallback_error_view_renders_cleanly_without_a_theme(): void
    {
        $html = view(ErrorPage::FALLBACK_VIEW, ErrorPage::payload(500))->render();

        $this->assertStringContainsString('HTTP 500', $html);
        $this->assertStringContainsString(Branding::get('site_name'), $html);
        $this->assertStringContainsString('Back to Directory', $html);
    }

    public function test_api_errors_still_return_json(): void
    {
        $this->get('/api/v1/definitely-not-a-real-endpoint')
            ->assertStatus(404)
            ->assertHeader('Content-Type', 'application/json');
    }
}
