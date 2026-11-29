<?php

namespace Tests\Feature;

use App\Enums\ChurchType;
use App\Enums\RoleName;
use App\Filament\Resources\Churches\Pages\EditChurch;
use App\Models\Church;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

class ChurchEditingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function makeUser(string $role, int $churchId): User
    {
        $user = User::create([
            'name' => 'Pasteur '.$role,
            'email' => strtolower($role).'-'.uniqid().'@example.test',
            'password' => Hash::make('password'),
            'assigned_church_id' => $churchId,
            'is_active' => true,
        ]);
        $user->syncRoles([$role]);

        return $user;
    }

    /** @return array{group: Church, sub: Church, local: Church, sibling: Church} */
    private function hierarchy(): array
    {
        $group = Church::create(['name' => 'Groupe édition', 'type' => ChurchType::GROUP]);
        $sub = Church::create([
            'name' => 'Sous-groupe édition',
            'type' => ChurchType::SUB_GROUP,
            'parent_id' => $group->id,
        ]);
        $local = Church::create([
            'name' => 'Locale édition',
            'type' => ChurchType::LOCAL,
            'parent_id' => $sub->id,
        ]);
        $sibling = Church::create([
            'name' => 'Locale voisine',
            'type' => ChurchType::LOCAL,
            'parent_id' => $sub->id,
        ]);

        return compact('group', 'sub', 'local', 'sibling');
    }

    /** @param array<string, mixed> $changes */
    private function patchChurch(User $actor, Church $church, array $changes = []): TestResponse
    {
        return $this->actingAs($actor, 'sanctum')->patchJson("/api/churches/{$church->id}", array_merge([
            'name' => $church->name,
            'type' => $church->type->value,
            'parent_id' => $church->parent_id,
            'manager_id' => null,
        ], $changes));
    }

    public function test_admin_can_rename_a_church_without_changing_its_type(): void
    {
        $group = Church::where('name', 'CE SIKECODJI')->firstOrFail();
        $local = Church::create([
            'name' => 'Locale admin',
            'type' => ChurchType::LOCAL,
            'parent_id' => $group->id,
        ]);
        $admin = User::role(RoleName::SUPER_ADMIN->value)->firstOrFail();

        $this->patchChurch($admin, $local, ['name' => 'Locale admin renommée'])
            ->assertOk()
            ->assertJsonPath('church.name', 'Locale admin renommée');

        $this->assertDatabaseHas('churches', [
            'id' => $local->id,
            'name' => 'Locale admin renommée',
            'type' => ChurchType::LOCAL,
            'parent_id' => $group->id,
        ]);
    }

    public function test_group_pastor_can_rename_his_group_and_his_children(): void
    {
        ['group' => $group, 'sub' => $sub, 'local' => $local] = $this->hierarchy();
        $pastor = $this->makeUser(RoleName::GROUP_PASTOR->value, $group->id);

        $this->patchChurch($pastor, $group, ['name' => 'Groupe renommé'])->assertOk();
        $this->patchChurch($pastor, $sub, ['name' => 'Sous-groupe renommé'])->assertOk();
        $this->patchChurch($pastor, $local, ['name' => 'Locale renommée'])->assertOk();

        $this->assertDatabaseHas('churches', ['id' => $group->id, 'name' => 'Groupe renommé']);
        $this->assertDatabaseHas('churches', ['id' => $sub->id, 'name' => 'Sous-groupe renommé']);
        $this->assertDatabaseHas('churches', ['id' => $local->id, 'name' => 'Locale renommée']);
    }

    public function test_subgroup_pastor_can_rename_his_subgroup_whose_parent_is_outside_his_scope(): void
    {
        ['group' => $group, 'sub' => $sub, 'local' => $local] = $this->hierarchy();
        $pastor = $this->makeUser(RoleName::SUBGROUP_PASTOR->value, $sub->id);

        $this->patchChurch($pastor, $sub, ['name' => 'Sous-groupe renommé'])->assertOk();
        $this->patchChurch($pastor, $local, ['name' => 'Locale renommée'])->assertOk();

        $this->assertDatabaseHas('churches', [
            'id' => $sub->id,
            'name' => 'Sous-groupe renommé',
            'parent_id' => $group->id,
        ]);
        $this->assertDatabaseHas('churches', ['id' => $local->id, 'name' => 'Locale renommée']);
    }

    public function test_local_pastor_can_rename_his_church_whose_parent_is_outside_his_scope(): void
    {
        ['group' => $group, 'sub' => $sub, 'local' => $local] = $this->hierarchy();
        $pastor = $this->makeUser(RoleName::LOCAL_PASTOR->value, $local->id);

        $this->patchChurch($pastor, $local, ['name' => 'Locale renommée'])
            ->assertOk()
            ->assertJsonPath('church.name', 'Locale renommée');

        $this->assertDatabaseHas('churches', [
            'id' => $local->id,
            'name' => 'Locale renommée',
            'type' => ChurchType::LOCAL,
            'parent_id' => $sub->id,
        ]);
    }

    public function test_a_pastor_cannot_promote_his_church_to_a_type_he_cannot_create(): void
    {
        ['local' => $local] = $this->hierarchy();
        $pastor = $this->makeUser(RoleName::LOCAL_PASTOR->value, $local->id);

        $this->patchChurch($pastor, $local, ['type' => 'SUB_GROUP'])->assertForbidden();

        $this->assertDatabaseHas('churches', ['id' => $local->id, 'type' => ChurchType::LOCAL]);
    }

    public function test_a_pastor_cannot_move_a_church_outside_his_scope(): void
    {
        ['group' => $group, 'local' => $local] = $this->hierarchy();
        $otherGroup = Church::create(['name' => 'Groupe étranger', 'type' => ChurchType::GROUP]);
        $pastor = $this->makeUser(RoleName::GROUP_PASTOR->value, $group->id);

        $this->patchChurch($pastor, $local, ['parent_id' => $otherGroup->id])->assertStatus(422);

        $this->assertDatabaseHas('churches', ['id' => $local->id, 'parent_id' => $local->parent_id]);
    }

    public function test_hierarchy_is_still_validated_when_the_parent_really_changes(): void
    {
        ['group' => $group, 'local' => $local, 'sibling' => $sibling] = $this->hierarchy();
        $pastor = $this->makeUser(RoleName::GROUP_PASTOR->value, $group->id);

        $this->patchChurch($pastor, $local, ['parent_id' => $sibling->id])->assertStatus(422);

        $this->assertDatabaseHas('churches', ['id' => $local->id, 'parent_id' => $local->parent_id]);
    }

    public function test_filament_can_edit_churches_at_every_level(): void
    {
        ['group' => $group, 'sub' => $sub, 'local' => $local] = $this->hierarchy();
        $admin = User::role(RoleName::SUPER_ADMIN->value)->firstOrFail();

        foreach ([
            [$this->makeUser(RoleName::GROUP_PASTOR->value, $group->id), $group, 'Groupe Filament'],
            [$this->makeUser(RoleName::SUBGROUP_PASTOR->value, $sub->id), $sub, 'Sous-groupe Filament'],
            [$this->makeUser(RoleName::LOCAL_PASTOR->value, $local->id), $local, 'Locale Filament'],
            [$admin, $local, 'Locale Filament admin'],
        ] as [$actor, $church, $newName]) {
            Livewire::actingAs($actor)
                ->test(EditChurch::class, ['record' => $church->id])
                ->assertSet('data.type', $church->type->value)
                ->fillForm(['name' => $newName])
                ->call('save')
                ->assertHasNoFormErrors();

            $this->assertDatabaseHas('churches', ['id' => $church->id, 'name' => $newName]);
        }
    }
}
