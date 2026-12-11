<x-filament-widgets::widget>
    <x-filament::section
        icon="heroicon-o-device-phone-mobile"
        icon-color="primary"
        heading="Application mobile FinanceMobile"
        description="Installez l’application Android sur votre téléphone pour saisir les dons et consulter vos données, même sur le terrain."
    >
        @if ($available)
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-sm text-gray-600 dark:text-gray-300">
                  <h2>Dernière version : {{ $version }}</h2>
                  Taille : {{ $size }}
                  <br>
                  mise à jour le {{ $updated_at }}
                </p>
<br>
                <x-filament::button
                    tag="a"
                    href="{{ $url }}"
                    download
                    icon="heroicon-o-arrow-down-tray"
                >
                    Télécharger l’application Mobile
                </x-filament::button>
            </div> 
<br>
            
            <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">
                Sur Android, autorisez l’installation depuis votre navigateur si le téléphone le demande.
            </p>
        @else
            <p class="text-sm text-gray-600 dark:text-gray-300">
                L’application mobile sera bientôt disponible au téléchargement.
            </p>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
