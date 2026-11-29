<?php

namespace App\Console\Commands;

use App\Models\Church;
use App\Models\User;
use App\Services\ChurchAccessService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Rattache les pasteurs de groupe/sous-groupe au niveau hiérarchique qui
 * correspond à leur rôle, et pose le manager_id sur cette église.
 *
 * Les pasteurs rattachés à une église locale ne voient que celle-ci et ses
 * enfants ; ils doivent être assignés au GROUP / SUB_GROUP qu'ils animent.
 *
 * La commande est idempotente et sauvegarde l'état avant toute écriture.
 */
class ReassignPastorsToHierarchy extends Command
{
    protected $signature = 'church:reassign-pastors {--force : Exécuter sans confirmation}';

    protected $description = 'Rattache les pasteurs de groupe/sous-groupe à leur église hiérarchique et met à jour le responsable';

    /** @var array<int, array{email: string, church: string}> */
    private const ASSIGNMENTS = [
        ['email' => 'yaoadjaka@yahoo.fr', 'church' => 'Bénin Groupe 1'],
        ['email' => 'wwashington@gmail.com', 'church' => 'Sous-groupe 2'],
        ['email' => 'psophia@gmail.com', 'church' => 'Bénin Groupe 2'],
        ['email' => 'aadegolou@gmail.com', 'church' => 'Sous-groupe B'],
        ['email' => 'pjohn@gmail.com', 'church' => 'Bénin Groupe 3'],
        ['email' => 'polayinka@gmail.com', 'church' => 'Sous-groupe 2a'],
    ];

    public function handle(): int
    {
        $this->info('=== Rattachement des pasteurs à leur niveau hiérarchique ===');
        $this->line('');

        $access = app(ChurchAccessService::class);
        $changes = [];

        foreach (self::ASSIGNMENTS as $assignment) {
            $user = User::query()->where('email', $assignment['email'])->first();
            $church = Church::query()->where('name', $assignment['church'])->first();

            if (! $user || ! $church) {
                $this->warn('Ignoré : '.$assignment['email'].' ou « '.$assignment['church'].' » introuvable.');

                continue;
            }

            $role = $user->roleName() ?? '';
            $expectedType = $access->requiredChurchTypeForRole($role);

            if ($expectedType !== null && $church->type !== $expectedType) {
                $this->error('Ignoré : '.$user->name.' ('.$role.') ne peut pas être assigné à « '.$church->name.' » ('.$church->type->value.').');

                continue;
            }

            $changes[] = [
                'user_id' => $user->id,
                'email' => $user->email,
                'role' => $role,
                'from_church_id' => $user->assigned_church_id,
                'from_church' => $user->assignedChurch?->name,
                'to_church_id' => $church->id,
                'to_church' => $church->name,
                'type' => $church->type->value,
            ];
        }

        if ($changes === []) {
            $this->info('Aucun rattachement à effectuer.');

            return self::SUCCESS;
        }

        $this->table(
            ['Pasteur', 'Rôle', 'Église actuelle', '→ Église cible'],
            array_map(fn (array $change): array => [
                $change['email'],
                $change['role'],
                $change['from_church'] ?? '—',
                $change['to_church'].' ('.$change['type'].')',
            ], $changes),
        );

        if (! $this->option('force') && ! $this->confirm('Appliquer ces rattachements ?', true)) {
            $this->comment('Opération annulée.');

            return self::SUCCESS;
        }

        $pastorIds = array_column($changes, 'user_id');
        $backupPath = storage_path('app/pastor-reassignment-backup-'.date('Ymd-His').'.json');
        File::put($backupPath, json_encode([
            'users' => array_map(fn (array $change): array => [
                'id' => $change['user_id'],
                'email' => $change['email'],
                'role' => $change['role'],
                'assigned_church_id' => $change['from_church_id'],
            ], $changes),
            'churches' => Church::query()
                ->whereIn('id', array_unique(array_filter(array_merge(
                    array_column($changes, 'from_church_id'),
                    array_column($changes, 'to_church_id'),
                ))))
                ->orWhereIn('manager_id', $pastorIds)
                ->get(['id', 'name', 'type', 'parent_id', 'manager_id'])
                ->toArray(),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $this->line('Sauvegarde : '.$backupPath);

        DB::transaction(function () use ($changes): void {
            $pastorIds = array_column($changes, 'user_id');

            // Un pasteur ne peut être manager que d'une seule église : on
            // libère d'abord toutes ses affectations, y compris celles qui
            // n'étaient pas l'église assignée (ex. Nicolas sur CE SIKECODJI).
            Church::query()
                ->whereIn('manager_id', $pastorIds)
                ->update(['manager_id' => null]);

            foreach ($changes as $change) {
                User::query()
                    ->whereKey($change['user_id'])
                    ->update(['assigned_church_id' => $change['to_church_id']]);

                Church::query()
                    ->whereKey($change['to_church_id'])
                    ->update(['manager_id' => $change['user_id']]);
            }
        });

        $this->info(count($changes).' pasteur(s) rattaché(s) à leur groupe/sous-groupe.');

        return self::SUCCESS;
    }
}
