<?php

namespace App\Filament\Widgets;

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
        $files = glob(public_path('downloads/FinanceMobile-*.apk')) ?: [];

        $latestPath = null;
        $latestVersion = null;

        foreach ($files as $path) {
            if (! preg_match('/^FinanceMobile-(.+)\.apk$/i', basename($path), $matches)) {
                continue;
            }

            $version = $matches[1];

            if ($latestVersion === null || version_compare($version, $latestVersion, '>')) {
                $latestPath = $path;
                $latestVersion = $version;
            }
        }

        if ($latestPath === null) {
            return ['available' => false];
        }

        $bytes = @filesize($latestPath) ?: 0;
        $modifiedAt = @filemtime($latestPath) ?: time();

        return [
            'available' => true,
            'version' => $latestVersion,
            'url' => asset('downloads/'.basename($latestPath)),
            'size' => $this->formatSize($bytes),
            'updatedAt' => date('d/m/Y', $modifiedAt),
        ];
    }

    protected function formatSize(int $bytes): string
    {
        if ($bytes >= 1024 * 1024) {
            return number_format($bytes / (1024 * 1024), 1, ',', ' ').' Mo';
        }

        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 0, ',', ' ').' Ko';
        }

        return $bytes.' octets';
    }
}
