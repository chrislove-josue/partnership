<?php

namespace Tests\Feature;

use App\Filament\Widgets\MobileAppDownload;
use App\Models\User;
use App\Support\MobileAppRelease;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileAppDownloadTest extends TestCase
{
    use RefreshDatabase;

    private function seedUser(): User
    {
        $this->seed();

        return User::where('email', 'sounesatchougo@gmail.com')->firstOrFail();
    }

    public function test_dashboard_shows_the_mobile_app_download_button(): void
    {
        $this->actingAs($this->seedUser())
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Application mobile FinanceMobile')
            ->assertSee('Télécharger l’application Mobile')
            ->assertSee('downloads/FinanceMobile-', false);
    }

    public function test_dashboard_shows_the_floating_download_button(): void
    {
        $this->actingAs($this->seedUser())
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('app-download-fab', false)
            ->assertSee('app-download-fab__label', false);
    }

    public function test_floating_download_button_is_hidden_for_guests(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertDontSee('app-download-fab', false);
    }

    public function test_widget_is_rendered_immediately_on_the_dashboard(): void
    {
        $this->assertFalse(MobileAppDownload::isLazy());
    }

    public function test_release_uses_the_most_recent_published_apk(): void
    {
        $release = MobileAppRelease::latest();

        $this->assertNotNull($release);
        $this->assertMatchesRegularExpression('/^\d+(\.\d+)+$/', $release['version']);
        $this->assertStringContainsString('/downloads/FinanceMobile-'.$release['version'].'.apk', $release['url']);
        $this->assertNotSame('', $release['size']);
    }
}
