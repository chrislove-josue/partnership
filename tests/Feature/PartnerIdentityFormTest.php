<?php

namespace Tests\Feature;

use App\Enums\ChurchType;
use App\Enums\RoleName;
use App\Models\Church;
use App\Models\Partner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PartnerIdentityFormTest extends TestCase
{
    use RefreshDatabase;

    private Church $church;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $group = Church::where('name', 'CE SIKECODJI')->firstOrFail();
        $this->church = Church::create([
            'name' => 'EGLISE IDENTITE TEST',
            'type' => ChurchType::LOCAL,
            'parent_id' => $group->id,
        ]);

        $this->staff = User::create([
            'name' => 'Staff Identité',
            'email' => 'staff-identite@example.test',
            'password' => Hash::make('azerty123'),
            'assigned_church_id' => $this->church->id,
            'is_active' => true,
        ]);
        $this->staff->syncRoles([RoleName::STAFF->value]);
    }

    public function test_two_partners_can_share_the_same_email_and_phone(): void
    {
        $payload = [
            'first_name' => 'Alice',
            'last_name' => 'FAMILLE',
            'email' => 'famille@example.test',
            'phone' => '+22961000011',
            'church_id' => $this->church->id,
        ];

        $this->actingAs($this->staff, 'sanctum')->postJson('/api/partners', $payload)->assertCreated();

        $this->actingAs($this->staff, 'sanctum')
            ->postJson('/api/partners', [...$payload, 'first_name' => 'Bob'])
            ->assertCreated();

        $this->assertSame(2, Partner::query()
            ->where('email', 'famille@example.test')
            ->where('phone', '+22961000011')
            ->where('church_id', $this->church->id)
            ->count());
    }

    public function test_identity_fields_are_saved_and_returned_by_the_api(): void
    {
        $this->actingAs($this->staff, 'sanctum')->postJson('/api/partners', [
            'first_name' => 'Clarisse',
            'last_name' => 'IDENTITE',
            'church_id' => $this->church->id,
            'gender' => 'F',
            'marriage_anniversary' => '2015-06-20',
            'baptized' => true,
            'baptism_date' => '2018-09-02',
            'basic_school_status' => 'diplome',
        ])->assertCreated();

        $partner = Partner::query()->where('last_name', 'IDENTITE')->firstOrFail();
        $this->assertSame('F', $partner->gender);
        $this->assertSame('2015-06-20', $partner->marriage_anniversary?->toDateString());
        $this->assertTrue($partner->baptized);
        $this->assertSame('2018-09-02', $partner->baptism_date?->toDateString());
        $this->assertSame('diplome', $partner->basic_school_status);

        $this->actingAs($this->staff, 'sanctum')
            ->getJson('/api/partners?search=IDENTITE')
            ->assertOk()
            ->assertJsonFragment([
                'first_name' => 'Clarisse',
                'gender' => 'F',
                'gender_label' => 'Féminin',
                'marriage_anniversary' => '2015-06-20',
                'baptized' => true,
                'baptism_date' => '2018-09-02',
                'basic_school_status' => 'diplome',
                'basic_school_status_label' => 'Diplômé',
            ]);
    }

    public function test_baptism_date_is_required_when_the_partner_is_baptized(): void
    {
        $this->actingAs($this->staff, 'sanctum')->postJson('/api/partners', [
            'first_name' => 'David',
            'last_name' => 'BAPTEME',
            'church_id' => $this->church->id,
            'baptized' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('baptism_date');
    }
}
