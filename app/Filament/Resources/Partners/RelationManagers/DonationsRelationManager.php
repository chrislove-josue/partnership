<?php

namespace App\Filament\Resources\Partners\RelationManagers;

use App\Models\CategoryDon;
use App\Models\Church;
use App\Models\Donation;
use App\Models\Partner;
use App\Services\ChurchAccessService;
use App\Services\DonationAttributionService;
use App\Services\DonationNotifier;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Onglet « Dons » de la fiche partenaire : historique complet et saisie
 * d'un don directement pour le partenaire ouvert.
 */
class DonationsRelationManager extends RelationManager
{
    protected static string $relationship = 'donations';

    protected static ?string $title = 'Dons';

    public function form(Schema $schema): Schema
    {
        $access = app(ChurchAccessService::class);
        $actor = Auth::user();
        $churchIds = $actor ? $access->accessibleChurchIds($actor) : [];

        /** @var Partner $partner */
        $partner = $this->getOwnerRecord();

        return $schema
            ->components([
                TextInput::make('amount')
                    ->label('Montant')
                    ->required()
                    ->numeric()
                    ->prefix('FCFA'),
                DateTimePicker::make('date')
                    ->label('Date')
                    ->required()
                    ->default(now()),
                Select::make('worship_church_id')->selectablePlaceholder(false)
                    ->label('Église du culte')
                    ->relationship('worshipChurch', 'name', fn ($query) => $query->whereIn('id', $churchIds))
                    ->default(fn (): ?int => $access->defaultChurchId($actor))
                    ->searchable()
                    ->preload()
                    ->required()
                    ->live(),
                Select::make('category_id')->selectablePlaceholder(false)
                    ->label('Catégorie')
                    ->relationship('category', 'name')
                    ->searchable()
                    ->preload()
                    ->required()
                    ->live()
                    ->helperText(function (Get $get) use ($partner): string {
                        $worship = Church::find($get('worship_church_id'));
                        $category = CategoryDon::find($get('category_id'));

                        if (! $worship || ! $category) {
                            return 'L’église créditée sera déterminée selon la famille de la catégorie.';
                        }

                        $attribution = app(DonationAttributionService::class)
                            ->churchFor($partner, $category, $worship);

                        return 'Ce don sera crédité à : '.$attribution->name;
                    }),
            ]);
    }

    public function table(Table $table): Table
    {
        $access = app(ChurchAccessService::class);
        $actor = Auth::user();
        $churchIds = $actor ? $access->accessibleChurchIds($actor) : [];

        return $table
            ->heading('Dons du partenaire')
            ->defaultSort('date', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('church_id', $churchIds))
            ->columns([
                TextColumn::make('date')
                    ->label('Date')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('amount')
                    ->label('Montant')
                    ->money('XOF', divideBy: 1)
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('category.name')
                    ->label('Catégorie')
                    ->badge()
                    ->color(fn (Donation $record): ?string => $record->category?->color),
                TextColumn::make('church.name')
                    ->label('Église créditée'),
                IconColumn::make('is_active')
                    ->label('Actif')
                    ->boolean(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Ajouter un don')
                    ->using(function (array $data, DonationsRelationManager $livewire): Model {
                        /** @var Partner $partner */
                        $partner = $livewire->getOwnerRecord();
                        $service = app(DonationAttributionService::class);
                        $actor = Auth::user();

                        $worship = Church::findOrFail($data['worship_church_id']);
                        $category = CategoryDon::findOrFail($data['category_id']);
                        $attribution = $service->churchFor($partner, $category, $worship);

                        if (! $actor || ! $service->canRecord($actor, $worship, $attribution, $partner)) {
                            throw ValidationException::withMessages([
                                'worship_church_id' => 'Vous ne pouvez pas enregistrer ce don pour cette église.',
                            ]);
                        }

                        $data['partner_id'] = $partner->id;
                        $data['worship_church_id'] = $worship->id;
                        $data['church_id'] = $attribution->id;

                        $donation = $livewire->getRelationship()->create($data);

                        app(DonationNotifier::class)->handle($donation);

                        return $donation;
                    }),
            ])
            ->recordActions([
                EditAction::make()
                    ->using(function (array $data, Donation $record, DonationsRelationManager $livewire): void {
                        /** @var Partner $partner */
                        $partner = $livewire->getOwnerRecord();
                        $service = app(DonationAttributionService::class);
                        $actor = Auth::user();

                        $worship = Church::findOrFail($data['worship_church_id']);
                        $category = CategoryDon::findOrFail($data['category_id']);
                        $attribution = $service->churchFor($partner, $category, $worship);

                        if (! $actor || ! $service->canRecord($actor, $worship, $attribution, $partner)) {
                            throw ValidationException::withMessages([
                                'worship_church_id' => 'Vous ne pouvez pas enregistrer ce don pour cette église.',
                            ]);
                        }

                        $data['worship_church_id'] = $worship->id;
                        $data['church_id'] = $attribution->id;

                        $record->update($data);
                    }),
                Action::make('toggleActive')
                    ->label(fn (Donation $record): string => $record->is_active ? 'Désactiver' : 'Réactiver')
                    ->icon(fn (Donation $record): string => $record->is_active ? 'heroicon-o-x-circle' : 'heroicon-o-check-circle')
                    ->color(fn (Donation $record): string => $record->is_active ? 'danger' : 'success')
                    ->requiresConfirmation()
                    ->modalHeading(fn (Donation $record): string => $record->is_active ? 'Désactiver ce don ?' : 'Réactiver ce don ?')
                    ->modalDescription(fn (Donation $record): string => $record->is_active
                        ? 'Le don sera conservé mais exclu des rapports et des totaux.'
                        : 'Le don sera de nouveau pris en compte dans les rapports.')
                    ->visible(fn (Donation $record): bool => Auth::user()?->can('toggleActive', $record) ?? false)
                    ->action(fn (Donation $record) => $record->update(['is_active' => ! $record->is_active])),
                DeleteAction::make(),
            ]);
    }
}
