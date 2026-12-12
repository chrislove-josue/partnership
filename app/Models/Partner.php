<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Partner extends Model
{
    /** @var array<string, string> */
    public const TITLES = [
        'Pasteur' => 'Pasteur',
        'Diacre' => 'Diacre',
        'Diaconesse' => 'Diaconesse',
        'Frère' => 'Frère',
        'Soeur' => 'Soeur',
        'Mr' => 'Mr',
        'Mme' => 'Mme',
    ];

    /** @var array<string, string> */
    public const GENDERS = [
        'M' => 'Masculin',
        'F' => 'Féminin',
    ];

    /** @var array<string, string> */
    public const BASIC_SCHOOL_STATUSES = [
        'en_cours' => 'En cours',
        'diplome' => 'Diplômé',
    ];

    protected $fillable = [
        'title',
        'user_id',
        'first_name',
        'last_name',
        'email',
        'phone',
        'handle_kc',
        'address',
        'birthdate',
        'gender',
        'marriage_anniversary',
        'baptized',
        'baptism_date',
        'basic_school_status',
        'cellule_id',
        'church_id',
    ];

    protected function casts(): array
    {
        return [
            'birthdate' => 'date',
            'marriage_anniversary' => 'date',
            'baptized' => 'boolean',
            'baptism_date' => 'date',
        ];
    }

    public function genderLabel(): ?string
    {
        return $this->gender ? (self::GENDERS[$this->gender] ?? null) : null;
    }

    public function basicSchoolStatusLabel(): ?string
    {
        return $this->basic_school_status
            ? (self::BASIC_SCHOOL_STATUSES[$this->basic_school_status] ?? null)
            : null;
    }

    public function getFullNameAttribute(): string
    {
        $name = trim("{$this->first_name} {$this->last_name}");

        return trim(($this->title ? $this->title.' ' : '').$name);
    }

    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class);
    }

    /** Compte utilisateur dont ce partenaire est le miroir, s'il existe. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isUserAccount(): bool
    {
        return $this->user_id !== null;
    }

    public function cellule(): BelongsTo
    {
        return $this->belongsTo(Cellule::class);
    }

    public function leadsCellule(): HasMany
    {
        return $this->hasMany(Cellule::class, 'leader_id');
    }

    public function donations(): HasMany
    {
        return $this->hasMany(Donation::class);
    }

    /**
     * Ajoute un attribut calculé `total_donations` = somme des dons du partenaire.
     * Si des églises sont fournies, seuls les dons crédités à ces églises
     * sont comptés (un visiteur ne doit pas révéler l'historique d'ailleurs).
     *
     * @param  array<int, int> | null  $churchIds
     */
    public function scopeWithTotalDonations(Builder $query, ?array $churchIds = null): Builder
    {
        $donations = Donation::query()
            ->selectRaw('COALESCE(SUM(donations.amount), 0)')
            ->whereColumn('donations.partner_id', 'partners.id')
            ->where('donations.is_active', true);

        if ($churchIds !== null) {
            $donations->whereIn('donations.church_id', $churchIds);
        }

        return $query->addSelect(['total_donations' => $donations]);
    }
}
