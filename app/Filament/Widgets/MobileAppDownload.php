<?php

namespace App\Filament\Widgets;

use App\Support\MobileAppRelease;
use Filament\Widgets\Widget;

/**
 * Bouton de téléchargement de l'application mobile, affiché sur le tableau de bord.
 *
 * L'APK est déposé dans public/downloads. Le widget sélectionne automatiquement
 * la version la plus récente (FinanceMobile-<version>.apk) : aucun code à
 * modifier lors d'une nouvelle livraison.
 */
class MobileAppDownload extends Widget
{
    protected static ?int $sort = 0;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.mobile-app-download';

    protected function getViewData(): array
    {
        $release = MobileAppRelease::latest();

        if ($release === null) {
            return ['available' => false];
        }

        return [
            'available' => true,
            ...$release,
        ];
    }
}
