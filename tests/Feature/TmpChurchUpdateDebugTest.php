<?php

namespace Tests\Feature;

use App\Enums\ChurchType;
use App\Enums\RoleName;
use App\Filament\Resources\Churches\Pages\EditChurch;
use App\Models\Church;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TmpChurchUpdateDebugTest extends TestCase
{
    use RefreshDatabase;

    public function test_debug(): void
    {
        $this->seed();

        $group = Church::where('name', 'CE SIKECODJI')->firstOrFail();
        $local = Church::query()->create(['name' => 'CE TEST', 'type' => ChurchType::LOCAL, 'parent_id' => $group->id]);

        $admin = User::role(RoleName::SUPER_ADMIN->value)->firstOrFail();
        $response = $this->actingAs($admin, 'sanctum')->patchJson("/api/churches/{$local->id}", [
            'name' => 'CE TEST MODIFIE',
            'type' => 'LOCAL',
            'parent_id' => $group->id,
            'manager_id' => null,
        ]);
        dump('admin status='.$response->status().' body='.$response->getContent());

        $pastor = User::create([
            'name' => 'Pasteur Test',
            'email' => 'pasteur.test@example.test',
            'password' => bcrypt('password'),
            'assigned_church_id' => $local->id,
            'is_active' => true,
        ]);
        $pastor->syncRoles([RoleName::LOCAL_PASTOR->value]);

        $response = $this->actingAs($pastor, 'sanctum')->patchJson("/api/churches/{$local->id}", [
            'name' => 'CE TEST MODIFIE',
            'type' => 'LOCAL',
            'parent_id' => $group->id,
            'manager_id' => null,
        ]);
        dump('local pastor status='.$response->status().' body='.$response->getContent());

        $groupPastor = User::create([
            'name' => 'Pasteur Groupe',
            'email' => 'group.test@example.test',
            'password' => bcrypt('password'),
            'assigned_church_id' => $group->id,
            'is_active' => true,
        ]);
        $groupPastor->syncRoles([RoleName::GROUP_PASTOR->value]);

        $response = $this->actingAs($groupPastor, 'sanctum')->patchJson("/api/churches/{$group->id}", [
            'name' => 'CE SIKECODJI MODIFIE',
            'type' => 'GROUP',
            'parent_id' => null,
            'manager_id' => null,
        ]);
        dump('group pastor status='.$response->status().' body='.$response->getContent());

        Livewire::actingAs($groupPastor)
            ->test(EditChurch::class, ['record' => $group->id])
            ->fillForm(['name' => 'CE SIKECODJI FILAMENT'])
            ->call('save');
        dump('filament group pastor errors='.json_encode(Livewire::actingAs($groupPastor)
            ->test(EditChurch::class, ['record' => $group->id])
            ->fillForm(['name' => 'CE SIKECODJI FILAMENT'])
            ->call('save')
            ->errors()));

        Livewire::actingAs($pastor)
            ->test(EditChurch::class, ['record' => $local->id])
            ->fillForm(['name' => 'CE TEST FILAMENT'])
            ->call('save');
        dump('filament local pastor errors='.json_encode(Livewire::actingAs($pastor)
            ->test(EditChurch::class, ['record' => $local->id])
            ->fillForm(['name' => 'CE TEST FILAMENT'])
            ->call('save')
            ->errors()));

        $this->assertTrue(true);
    }
}
