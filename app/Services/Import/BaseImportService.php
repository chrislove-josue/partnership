<?php

namespace App\Services\Import;

use App\Enums\ChurchType;
use App\Models\CategoryDon;
use App\Models\Church;
use App\Models\Partner;
use App\Models\User;
use App\Services\ChurchAccessService;
use App\Support\DonationCategoryNames;
use Illuminate\Support\Collection;
use RuntimeException;

/** Références partagées par les imports partenaires et dons. */
abstract class BaseImportService
{
    public function __construct(
        protected readonly ImportHelpers $helpers,
        protected readonly ChurchAccessService $access,
    ) {}

    /**
     * Recherche insensible à la casse, avec auto-création d'une église locale.
     * L'auto-création reste limitée à une église du périmètre de l'acteur.
     */
    protected function resolveChurch(string $name, User $actor): Church
    {
        $name = trim($name);
        $church = Church::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();

        if ($church) {
            return $church;
        }

        if (! $this->access->canCreateChurch($actor, ChurchType::LOCAL)) {
            throw new RuntimeException('Création automatique d’église non autorisée.');
        }

        $parent = $this->access->accessibleChurches($actor)->first(
            fn (Church $candidate): bool => in_array($candidate->type, [ChurchType::GROUP, ChurchType::SUB_GROUP], true),
        );

        if (! $parent) {
            throw new RuntimeException('Aucune église parente accessible pour la création automatique.');
        }

        return Church::create([
            'name' => $name,
            'type' => ChurchType::LOCAL,
            'parent_id' => $parent->id,
        ]);
    }

    /** Recherche insensible à la casse, avec auto-création (couleur #1F4E78). */
    protected function resolveCategory(string $name): CategoryDon
    {
        $name = DonationCategoryNames::normalize($name);
        $category = CategoryDon::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();

        return $category ?? CategoryDon::create([
            'name' => $name,
            'color' => '#1F4E78',
        ]);
    }

    /**
     * Partenaire existant reconnu par handle KingsChat (unique), puis par email
     * et téléphone. Ces deux derniers pouvant être partagés par plusieurs
     * personnes, un candidat n'est retenu que s'il est identifiable sans
     * ambiguïté (sinon l'import ne devine pas et laisse la ligne en erreur).
     *
     * @param  array<string, mixed>  $row
     */
    protected function findPartner(User $actor, array $row, ?string $phone = null, ?string $handleKC = null, bool $global = false): ?Partner
    {
        $query = Partner::query();

        if (! $global) {
            $query->whereIn('church_id', $this->access->accessibleChurchIds($actor));
        }

        // Le handle KingsChat reste unique : il identifie une personne de façon
        // sûre, même quand son email ou son téléphone est partagé par sa famille.
        if ($handleKC) {
            $partner = (clone $query)
                ->whereRaw('LOWER(handle_kc) = ?', [mb_strtolower($handleKC)])
                ->first();

            if ($partner) {
                return $partner;
            }
        }

        $email = ! empty($row['email']) ? mb_strtolower(trim((string) $row['email'])) : null;
        $phone = $phone !== null ? mb_strtolower($phone) : null;

        if ($email === null && $phone === null) {
            return null;
        }

        $candidates = (clone $query)
            ->where(function ($query) use ($email, $phone): void {
                if ($email !== null) {
                    $query->orWhereRaw('LOWER(email) = ?', [$email]);
                }
                if ($phone !== null) {
                    $query->orWhereRaw('LOWER(phone) = ?', [$phone]);
                }
            })
            ->limit(50)
            ->get();

        $matches = static fn (Partner $partner, string $column, string $value): bool => mb_strtolower((string) $partner->{$column}) === $value;

        // Email + téléphone ensemble : le couple reste très discriminant.
        if ($email !== null && $phone !== null) {
            $both = $candidates->filter(
                fn (Partner $partner): bool => $matches($partner, 'email', $email)
                    && $matches($partner, 'phone', $phone)
            );

            if ($both->count() === 1) {
                return $both->first();
            }
        }

        foreach ([[$email, 'email'], [$phone, 'phone']] as [$value, $column]) {
            if ($value === null) {
                continue;
            }

            $exact = $candidates->filter(fn (Partner $partner): bool => $matches($partner, $column, $value));

            if ($exact->count() === 1) {
                return $exact->first();
            }

            // Coordonnée partagée : le nom du partenaire peut lever le doute.
            if ($exact->count() > 1) {
                $sameName = $this->filterByRowName($exact, $row);

                if ($sameName->count() === 1) {
                    return $sameName->first();
                }
            }
        }

        return null;
    }

    /**
     * @param  Collection<int, Partner>  $partners
     * @param  array<string, mixed>  $row
     * @return Collection<int, Partner>
     */
    protected function filterByRowName(Collection $partners, array $row): Collection
    {
        $firstName = mb_strtolower(trim((string) ($row['firstname'] ?? '')));
        $lastName = mb_strtolower(trim((string) ($row['lastname'] ?? '')));

        if ($firstName === '' || $lastName === '') {
            return $partners->take(0);
        }

        return $partners->filter(
            fn (Partner $partner): bool => mb_strtolower((string) $partner->first_name) === $firstName
                && mb_strtolower((string) $partner->last_name) === $lastName
        );
    }

    protected function assertCanModify(User $actor, Church $church): void
    {
        if (! $this->access->canModifyChurchData($actor, $church->id)) {
            throw new RuntimeException('Permission refusée pour l\'église '.$church->name);
        }
    }

    protected function assertCanModifyPartner(User $actor, Partner $partner): void
    {
        if (! $this->access->canModifyChurchData($actor, $partner->church_id)) {
            throw new RuntimeException('Permission refusée pour modifier ce partenaire.');
        }
    }

    /**
     * @param  array<string, mixed>  $row
     */
    /**
     * @param  array<string, mixed>  $row
     */
    protected function resolveTitle(array $row): ?string
    {
        $value = $this->text($row, 'title');
        if ($value === null) {
            return null;
        }

        $map = [];
        foreach (Partner::TITLES as $title) {
            $map[mb_strtolower($title)] = $title;
        }
        // Alias courants.
        $map['soeur'] = 'Soeur';
        $map['s?ur'] = 'Soeur';
        $map['frere'] = 'Fr?re';
        $map['fr?re'] = 'Fr?re';
        $map['monsieur'] = 'Mr';
        $map['madame'] = 'Mme';

        $resolved = $map[mb_strtolower($value)] ?? null;

        if ($resolved === null) {
            throw new RuntimeException('Titre invalide : '.$value.'. Valeurs accept?es : '.implode(', ', array_keys(Partner::TITLES)).'.');
        }

        return $resolved;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected function resolveGender(array $row): ?string
    {
        $value = $this->text($row, 'gender');
        if ($value === null) {
            return null;
        }

        $normalized = mb_strtoupper(trim($value));

        return match ($normalized) {
            'M', 'MASCULIN', 'H', 'HOMME', 'MALE' => 'M',
            'F', 'FEMININ', 'F?MININ', 'FEMME', 'FEMALE' => 'F',
            default => throw new RuntimeException('Genre invalide : '.$value.'. Valeurs accept?es : M, F.'),
        };
    }

    /**
     * @param  array<string, mixed>  $row
     */
    protected function resolveBasicSchoolStatus(array $row): ?string
    {
        $value = $this->text($row, 'basicschoolstatus');
        if ($value === null) {
            return null;
        }

        $normalized = mb_strtolower(trim($value));

        return match ($normalized) {
            'en_cours', 'en cours', 'encours' => 'en_cours',
            'diplome', 'dipl?m?', 'dipl?m?e', 'diplomee' => 'diplome',
            default => throw new RuntimeException('Statut ?cole de base invalide : '.$value.'. Valeurs accept?es : en_cours, diplome.'),
        };
    }

    protected function text(array $row, string $key): ?string
    {
        $value = $row[$key] ?? null;

        return ($value === null || $value === '') ? null : trim((string) $value);
    }
}
