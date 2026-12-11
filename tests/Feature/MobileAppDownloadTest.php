<?php

namespace Tests\Feature;

use App\Filament\Widgets\MobileAppDownload;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MobileAppDownloadTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_shows_the_mobile_app_download_button(): void
    {
        $this->seed();

        $user = User::where('email', 'sounesatchougo@gmail.com')->firstOrFail();

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Application mobile FinanceMobile')
            ->assertSee('Télécharger l’application')
            ->assertSee('downloads/FinanceMobile-', false);
    }

    public function test_widget_is_rendered_immediately_on_the_dashboard(): void
    {
        $this->assertFalse(MobileAppDownload::isLazy());
    }
}
