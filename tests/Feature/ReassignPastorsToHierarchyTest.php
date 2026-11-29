<?php

namespace Tests\Feature;

use App\Enums\ChurchType;
use App\Enums\RoleName;
use App\Models\Church;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ReassignPastorsToHierarchyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function church(string $name, ChurchType $type, ?int $parentId = null, ?int $managerId = null): Church
    {
        return Church::query()->create([
            'name' => $name,
            'type' => $type,
            'parent_id' => $parentId,
            'manager_id' => $managerId,
        ]);
    }

    private function pastor(string $email, RoleName $role, int $churchId): User
    {
        $user = User::query()->create([
            'name' => 'Pasteur '.$role->value,
            'email' => $email,
            'password' => Hash::make('azerty123'),
            'assigned_church_id' => $churchId,
            'is_active' => true,
        ]);
        $user->syncRoles([$role->value]);

        return $user;
    }

    public function test_it_reassigns_pastors_to_their_group_or_subgroup(): void
    {
        $group = $this->church('Bénin Groupe 2', ChurchType::GROUP);
        $sub = $this->church('Sous-groupe B', ChurchType::SUB_GROUP, $group->id);
        $oldGroupLocal = $this->church('CE ABATTOIR', ChurchType::LOCAL, $group->id);
        $oldSubLocal = $this->church('CE PORTO-NOVO 1', ChurchType::LOCAL, $sub->id);
        $nicolasGroup = $this->church('Bénin Groupe 1', ChurchType::GROUP);

        $nicolas = $this->pastor('yaoadjaka@yahoo.fr', RoleName::GROUP_PASTOR, $nicolasGroup->id);
        $groupPastor = $this->pastor('psophia@gmail.com', RoleName::GROUP_PASTOR, $oldGroupLocal->id);
        $subPastor = $this->pastor('aadegolou@gmail.com', RoleName::SUBGROUP_PASTOR, $oldSubLocal->id);
        $oldGroupLocal->update(['manager_id' => $nicolas->id]);
        $oldSubLocal->update(['manager_id' => $subPastor->id]);

        $this->artisan('church:reassign-pastors --force')->assertSuccessful();

        $this->assertDatabaseHas('users', [
            'id' => $groupPastor->id,
            'assigned_church_id' => $group->id,
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $subPastor->id,
            'assigned_church_id' => $sub->id,
        ]);
        $this->assertDatabaseHas('churches', ['id' => $nicolasGroup->id, 'manager_id' => $nicolas->id]);
        $this->assertDatabaseHas('churches', ['id' => $group->id, 'manager_id' => $groupPastor->id]);
        $this->assertDatabaseHas('churches', ['id' => $sub->id, 'manager_id' => $subPastor->id]);
        $this->assertDatabaseHas('churches', ['id' => $oldGroupLocal->id, 'manager_id' => null]);
        $this->assertDatabaseHas('churches', ['id' => $oldSubLocal->id, 'manager_id' => null]);
    }

    public function test_it_is_idempotent(): void
    {
        $group = $this->church('Bénin Groupe 3', ChurchType::GROUP);
        $pastor = $this->pastor('pjohn@gmail.com', RoleName::GROUP_PASTOR, $group->id);

        $this->artisan('church:reassign-pastors --force')->assertSuccessful();
        $this->artisan('church:reassign-pastors --force')->assertSuccessful();

        $this->assertDatabaseHas('churches', ['id' => $group->id, 'manager_id' => $pastor->id]);
        $this->assertSame($group->id, $pastor->fresh()->assigned_church_id);
    }
}
