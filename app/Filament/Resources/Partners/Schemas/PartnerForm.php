<?php

namespace App\Filament\Resources\Partners\Schemas;

use App\Models\Partner;
use App\Services\ChurchAccessService;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

class PartnerForm
{
    public static function configure(Schema $schema): Schema
    {
        $access = app(ChurchAccessService::class);
        $actor = Auth::user();
        $churchIds = $actor ? $access->accessibleChurchIds($actor) : [];

        return $schema
            ->components([
                Section::make('Identité')
                    ->columns(2)
                    ->schema([
                        Select::make('title')
                            ->label('Titre')
                            ->options(Partner::TITLES)
                            ->placeholder('Sélectionner un titre')
                            ->searchable()
                            ->preload(),
                        TextInput::make('last_name')
                            ->label('Nom')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('first_name')
                            ->label('Prénom')
                            ->required()
                            ->maxLength(255),
                        Select::make('gender')
                            ->label('Genre')
                            ->options(Partner::GENDERS)
                            ->placeholder('Non renseigné'),
                        DatePicker::make('birthdate')
                            ->label('Date d’anniversaire'),
                        DatePicker::make('marriage_anniversary')
                            ->label('Anniversaire de mariage'),
                    ]),
                Section::make('Contact')
                    ->columns(2)
                    ->schema([
                        TextInput::make('phone')
                            ->label('Téléphone')
                            ->tel()
                            ->maxLength(255)
                            ->helperText('Plusieurs personnes peuvent partager le même numéro.'),
                        TextInput::make('email')
                            ->label('Adresse email')
                            ->email()
                            ->maxLength(255)
                            ->helperText('Plusieurs personnes peuvent partager la même adresse email.'),
                        TextInput::make('handle_kc')
                            ->label('Identifiant KingsChat (handle KC)')
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),
                        TextInput::make('address')
                            ->label('Localité ou quartier')
                            ->maxLength(255)
                            ->columnSpanFull(),
                    ]),
                Section::make('Vie dans l’église')
                    ->columns(2)
                    ->schema([
                        Select::make('church_id')->selectablePlaceholder(false)
                            ->label('Église')
                            ->relationship('church', 'name', fn ($query) => $query->whereIn('id', $churchIds))
                            ->default(fn (): ?int => $access->defaultChurchId($actor))
                            ->searchable()
                            ->preload()
                            ->required()
                            ->live(),
                        Select::make('cellule_id')->selectablePlaceholder(false)
                            ->label('Cellule')
                            ->relationship('cellule', 'name', fn ($query, $get) => $query
                                ->when($get('church_id'), fn ($q, $churchId) => $q->where('church_id', $churchId)))
                            ->searchable()
                            ->preload(),
                        Toggle::make('baptized')
                            ->label('Baptisé ?')
                            ->default(false)
                            ->live(),
                        DatePicker::make('baptism_date')
                            ->label('Date de baptême')
                            ->visible(fn (Get $get): bool => (bool) $get('baptized'))
                            ->required(fn (Get $get): bool => (bool) $get('baptized')),
                    ]),
                Section::make('Formation')
                    ->schema([
                        Select::make('basic_school_status')
                            ->label('École de base')
                            ->options(Partner::BASIC_SCHOOL_STATUSES)
                            ->placeholder('Non renseigné'),
                    ]),
            ]);
    }
}
