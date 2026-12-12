<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Enums\RoleName;
use App\Models\Church;
use App\Models\Partner;
use App\Models\Role;
use App\Services\ChurchAccessService;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        $access = app(ChurchAccessService::class);
        $actor = Auth::user();

        $churchOptions = $actor
            ? $access->accessibleChurches($actor)->pluck('name', 'id')->all()
            : Church::query()->pluck('name', 'id')->all();

        $roleOptions = collect(RoleName::cases())
            ->filter(fn (RoleName $role) => $actor && $access->canManageUser($actor, $role->value))
            ->mapWithKeys(fn (RoleName $role) => [$role->value => $role->label()])
            ->all();

        return $schema
            ->components([
                Select::make('partner_id')
                    ->label('Sélectionner depuis un partenaire')
                    ->helperText('Choisir un partenaire existant pour préremplir les informations du compte.')
                    ->options(function () use ($access, $actor): array {
                        $query = Partner::query()
                            ->whereNull('user_id')
                            ->orderBy('last_name')
                            ->orderBy('first_name');

                        if ($actor && ! $actor->isSuperAdmin()) {
                            $query->whereIn('church_id', $access->accessibleChurchIds($actor));
                        }

                        return $query
                            ->get()
                            ->mapWithKeys(fn (Partner $partner): array => [
                                $partner->id => trim(($partner->title ? $partner->title.' ' : '').$partner->full_name.' ('.($partner->church?->name ?? 'Sans église').')'),
                            ])
                            ->all();
                    })
                    ->searchable()
                    ->preload()
                    ->live()
                    ->afterStateUpdated(function ($state, Set $set): void {
                        if (blank($state)) {
                            return;
                        }

                        $partner = Partner::query()->find($state);

                        if (! $partner) {
                            return;
                        }

                        $set('name', trim($partner->first_name.' '.$partner->last_name));
                        $set('email', $partner->email);
                        $set('phone', $partner->phone);
                        $set('handle_kc', $partner->handle_kc);
                        $set('assigned_church_id', $partner->church_id);
                    })
                    ->dehydrated(fn (string $operation): bool => $operation === 'create')
                    ->visible(fn (string $operation): bool => $operation === 'create')
                    ->columnSpanFull(),
                TextInput::make('name')
                    ->label('Nom complet')
                    ->required()
                    ->maxLength(255),
                TextInput::make('email')
                    ->label('Adresse email')
                    ->email()
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->maxLength(255),
                TextInput::make('phone')
                    ->label('Téléphone')
                    ->tel()
                    ->unique(ignoreRecord: true),
                TextInput::make('handle_kc')
                    ->label('Identifiant KingsChat (handle KC)')
                    ->unique(ignoreRecord: true),
                TextInput::make('password')
                    ->label('Mot de passe')
                    ->password()
                    ->revealable()
                    ->required(fn (string $operation) => $operation === 'create')
                    ->dehydrated(fn (?string $state) => filled($state))
                    ->maxLength(255),
                Select::make('roles')->selectablePlaceholder(false)
                    ->label('Rôles')
                    ->options($roleOptions)
                    ->multiple()
                    ->live()
                    ->required()
                    ->rules([
                        fn (Get $get): \Closure => function (string $attribute, mixed $value, callable $fail) use ($actor, $get): void {
                            $roles = collect((array) $value)
                                ->map(fn (mixed $role): ?string => is_numeric($role)
                                    ? Role::find($role)?->name
                                    : (is_string($role) && $role !== '' ? $role : null))
                                ->filter()
                                ->values()
                                ->all();

                            if (! $actor || ! app(ChurchAccessService::class)->canAssignRoles(
                                $actor,
                                $roles,
                                (int) $get('assigned_church_id'),
                            )) {
                                $fail('Vous ne pouvez pas attribuer ce rôle dans cette église.');
                            }
                        },
                    ]),
                Select::make('assigned_church_id')->selectablePlaceholder(false)
                    ->label('Église assignée')
                    ->options(function (Get $get) use ($access, $actor, $churchOptions): array {
                        $roles = collect((array) $get('roles'))
                            ->map(fn (mixed $role): ?string => is_numeric($role)
                                ? Role::find((int) $role)?->name
                                : (is_string($role) && $role !== '' ? $role : null))
                            ->filter()
                            ->values()
                            ->all();
                        $requiredType = $access->requiredChurchTypeForRoles($roles);

                        if (! $actor || $requiredType === null) {
                            return $churchOptions;
                        }

                        return $access->accessibleChurches($actor)
                            ->filter(fn (Church $church): bool => $church->type === $requiredType)
                            ->pluck('name', 'id')
                            ->all();
                    })
                    ->default(fn (): ?int => $access->defaultChurchId($actor))
                    ->searchable()
                    ->required(),
                Toggle::make('is_active')
                    ->label('Compte actif')
                    ->default(true),
                DateTimePicker::make('email_verified_at')
                    ->label('Email vérifié le')
                    ->disabled()
                    ->dehydrated(false),
            ]);
    }
}
