<?php

namespace Tests\Feature;

use App\Enums\ChurchType;
use App\Enums\RoleName;
use App\Filament\Resources\Partners\Pages\EditPartner;
use App\Filament\Resources\Partners\RelationManagers\DonationsRelationManager;
use App\Models\CategoryDon;
use App\Models\Church;
use App\Models\Donation;
use App\Models\Partner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PartnerDonationsRelationManagerTest extends TestCase
{
    use RefreshDatabase;

    private Church $church;

    private Partner $partner;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();

        $group = Church::where('name', 'CE SIKECODJI')->firstOrFail();
        $this->church = Church::create([
            'name' => 'EGLISE DON RELATION TEST',
            'type' => ChurchType::LOCAL,
            'parent_id' => $group->id,
        ]);

        $this->partner = Partner::create([
            'first_name' => 'Partenaire',
            'last_name' => 'DONS',
            'church_id' => $this->church->id,
        ]);

        $this->admin = User::role(RoleName::SUPER_ADMIN->value)->firstOrFail();
    }

    public function test_the_partner_edit_page_renders_the_donations_tab(): void
    {
        Livewire::actingAs($this->admin)
            ->test(EditPartner::class, ['record' => $this->partner->getKey()])
            ->assertSuccessful()
            ->assertSee('donations-relation-manager', false);
    }

    public function test_a_donation_can_be_created_from_the_partner_page(): void
    {
        $category = CategoryDon::query()->firstOrFail();

        Livewire::actingAs($this->admin)
            ->test(DonationsRelationManager::class, [
                'ownerRecord' => $this->partner,
                'pageClass' => EditPartner::class,
            ])
            ->callTableAction('create', data: [
                'amount' => 1500,
                'date' => now()->toDateTimeString(),
                'worship_church_id' => $this->church->id,
                'category_id' => $category->id,
            ])
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('donations', [
            'partner_id' => $this->partner->id,
            'church_id' => $this->church->id,
            'amount' => 1500,
        ]);

        $donation = Donation::query()->where('partner_id', $this->partner->id)->firstOrFail();
        $this->assertSame($this->church->id, $donation->worship_church_id);
    }
}
