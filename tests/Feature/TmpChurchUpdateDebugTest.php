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

    private function group(): Church
    {
        return Church::where('name', 'CE SIKECODJI')->firstOrFail();
    }

    private function local(Church $group): Church
    {
        return Church::query()->create(['name' => 'CE TEST', 'type' => ChurchType::LOCAL, 'parent_id' => $group->id]);
    }

    private function pastor(string $email, RoleName $role, int $churchId): User
    {
        $user = User::create([
            'name' => 'Pasteur '.$role->value,
            'email' => $email,
            'password' => bcrypt('password'),
            'assigned_church_id' => $churchId,
            'is_active' => true,
        ]);
        $user->syncRoles([$role->value]);

        return $user;
    }

    public function test_admin_api_store(): void
    {
        $this->seed();
        $group = $this->group();
        $admin = User::role(RoleName::SUPER_ADMIN->value)->firstOrFail();

        $response = $this->actingAs($admin, 'sanctum')->postJson('/api/churches', [
            'name' => 'CE NOUVELLE', 'type' => 'LOCAL', 'parent_id' => $group->id, 'manager_id' => null,
        ]);
        dump('admin store status='.$response->status().' body='.$response->getContent());
    }

    public function test_admin_api(): void
    {
        $this->seed();
        $group = $this->group();
        $local = $this->local($group);
        $admin = User::role(RoleName::SUPER_ADMIN->value)->firstOrFail();

        $response = $this->actingAs($admin, 'sanctum')->patchJson("/api/churches/{$local->id}", [
            'name' => 'CE TEST MODIFIE', 'type' => 'LOCAL', 'parent_id' => $group->id, 'manager_id' => null,
        ]);
        dump('admin status='.$response->status());
    }

    public function test_local_pastor_api(): void
    {
        $this->seed();
        $group = $this->group();
        $local = $this->local($group);
        $pastor = $this->pastor('local@example.test', RoleName::LOCAL_PASTOR, $local->id);

        $response = $this->actingAs($pastor, 'sanctum')->patchJson("/api/churches/{$local->id}", [
            'name' => 'CE TEST MODIFIE', 'type' => 'LOCAL', 'parent_id' => $group->id, 'manager_id' => null,
        ]);
        dump('local status='.$response->status().' body='.$response->getContent());
    }

    public function test_group_pastor_api(): void
    {
        $this->seed();
        $group = $this->group();
        $pastor = $this->pastor('group@example.test', RoleName::GROUP_PASTOR, $group->id);

        $response = $this->actingAs($pastor, 'sanctum')->patchJson("/api/churches/{$group->id}", [
            'name' => 'CE SIKECODJI MODIFIE', 'type' => 'GROUP', 'parent_id' => null, 'manager_id' => null,
        ]);
        dump('group status='.$response->status().' body='.$response->getContent());
    }

    public function test_filament_group_pastor(): void
    {
        $this->seed();
        $group = $this->group();
        $pastor = $this->pastor('group.f@example.test', RoleName::GROUP_PASTOR, $group->id);

        Livewire::actingAs($pastor)
            ->test(EditChurch::class, ['record' => $group->id])
            ->fillForm(['name' => 'CE SIKECODJI FILAMENT'])
            ->call('save')
            ->assertHasNoFormErrors();
    }

    public function test_filament_local_pastor(): void
    {
        $this->seed();
        $group = $this->group();
        $local = $this->local($group);
        $pastor = $this->pastor('local.f@example.test', RoleName::LOCAL_PASTOR, $local->id);

        Livewire::actingAs($pastor)
            ->test(EditChurch::class, ['record' => $local->id])
            ->fillForm(['name' => 'CE TEST FILAMENT'])
            ->call('save')
            ->assertHasNoFormErrors();
    }
}
