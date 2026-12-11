<?php

namespace App\Support;

/**
 * Retrouve l'APK de l'application mobile publié dans public/downloads.
 *
 * Le nom de fichier porte la version (FinanceMobile-<version>.apk) : la plus
 * récente est retenue, sans modification de code lors d'une nouvelle livraison.
 */
class MobileAppRelease
{
    /**
     * @return array{version: string, url: string, size: string, updated_at: string}|null
     */
    public static function latest(): ?array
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
            return null;
        }

        $bytes = (int) (@filesize($latestPath) ?: 0);
        $modifiedAt = (int) (@filemtime($latestPath) ?: time());

        return [
            'version' => $latestVersion,
            'url' => asset('downloads/'.basename($latestPath)),
            'size' => self::formatSize($bytes),
            'updated_at' => date('d/m/Y', $modifiedAt),
        ];
    }

    private static function formatSize(int $bytes): string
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
