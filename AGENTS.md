# AGENTS.md — Suivi des Partenariats (Christ Embassy Bénin)

## Sources de vérité
- `composer.json` + `php artisan --version` : Laravel **12.x**, PHP **8.3.35**. Le README annonce Laravel 13 : ne pas s'y fier.
- `phpunit.xml` : tests sur SQLite `:memory:` ; ils ne touchent jamais la base MySQL de travail.
- `.env` est ignoré par Git, `.env.example` fait foi. Après un changement d'environnement/config : `php artisan optimize:clear`.
- `README.md` et `DOCUMENTATION_BUILD_ET_RESEAU.md` sont détaillés mais parfois périmés (versions, IP, liste d'APK). Vérifier dans le code.

## Commandes
```bash
composer test                      # config:clear puis php artisan test
php artisan test --filter=NomTest  # un seul test (ex. --filter=DonationAttributionTest)
./vendor/bin/pint --test <fichiers modifiés>
php artisan migrate:fresh --seed   # recrée la base locale (destructif)
php artisan legacy:import --force  # import PostgreSQL -> MySQL (destructif, idempotent)
```
- `./vendor/bin/pint --test` **sur tout le dépôt échoue déjà** (~20 fichiers suivis) : ne formater que ses propres fichiers, sinon diff parasite.
- Sur PowerShell, utiliser `npm.cmd` (`npm.ps1` bloqué) : `npm.cmd run typecheck` dans `mobile/`.
- Compte seedé : `sounesatchougo@gmail.com` / `azerty123` (`database/seeders/UserSeeder.php`), pas l'email annoncé dans le README.
- Migration des données : `php database/convert-pg-dump.php <dump.sql>` -> `storage/app/legacy-export.json` (backup `.bak`), puis `legacy:import`. Pour un dump Neon : `pg_dump --column-inserts --no-owner --no-privileges` et retirer `pool_timeout` / `connection_limit` / `connect_timeout` de `DATABASE_URL`.
- MariaDB 10.4 locale : `php artisan db:show` échoue (`performance_schema.session_status` absent). Utiliser une requête SQL directe ; ce n'est pas un bug applicatif.

## Architecture / pièges
- Hiérarchie `GROUP -> SUB_GROUP -> LOCAL` via `Church::parent_id`. `App\Services\ChurchAccessService::accessibleChurchIds()` est le point central de scopage : tout nouveau Resource Filament doit utiliser le trait `ScopesByChurch`, sinon fuite de données entre églises.
- Chaque `User` possède un `Partner` miroir (`App\Observers\UserObserver` + `App\Services\UserPartnerSync`) : ne pas le supprimer depuis l'UI Partenaires. `UserPartnerSync` recopie aussi `assigned_church_id` vers le partenaire.
- Attribution des dons (`App\Services\DonationAttributionService::churchFor`) : catégories “Partenariat du ministère” (`CategoryGroup::MINISTRY_PARTNERSHIP`) -> créditées à `partner.church` (l’église d’origine/dirigée par le partenaire) ; autres catégories (finances église / partenariat local) -> église du culte. `donations.church_id` = église créditée (référence des rapports/filtres), `donations.worship_church_id` = lieu du culte. Un `partner.church_id` mal rattaché fausse le crédit.
- Filament : `getGloballySearchableAttributes()` et `->searchable()` doivent nommer des **colonnes SQL**. `full_name` est un accesseur Eloquent de `Partner` -> utiliser `first_name` / `last_name` (bug réel déjà rencontré sur les dons).
- Thème du panneau : CSS écrit à la main et versionné dans `public/css/filament/admin/theme.css` ; aucun build Vite pour Filament. Vite ne sert que `resources/views/welcome.blade.php`.
- `bootstrap/app.php` exclut le cookie de consentement du chiffrement : ne pas tenter de le déchiffrer.
- `ReportCache` est invalidé automatiquement sur écriture de dons, partenaires, églises, catégories ou cellules (`AppServiceProvider`).
- API `/api` (Sanctum Bearer) et back-office Filament (sessions DB) partagent les mêmes règles d'accès ; origines CORS = `MOBILE_APP_ORIGINS`.
- Modèles Excel d’import : générés à la volée (pas de `.xlsx` versionné) par `App\Services\Import\ImportTemplateGenerator` / actions “Télécharger le modèle” et endpoints `GET /api/*/template`. L’import (`PartnerImportService`/`DonationImportService`) n’écrase les nouveaux champs partenaire que s’ils sont renseignés dans le fichier.

## Serveur / réseau local
- `php artisan serve` seul écoute sur `127.0.0.1` : injoignable depuis un téléphone. Pour le LAN : `--host=0.0.0.0 --port=8000`. Si `127.0.0.1:8000` est occupé par un autre projet, lier l’IP LAN courante : `php artisan serve --host=<IP> --port=8000` (vérifier avec `Get-NetTCPConnection -State Listen -LocalPort 8000`). Règle firewall « Laravel 8000 » déjà présente.
- Un serveur lancé en tâche de fond OpenCode est interrompu au bout de 120 s : le détacher avec `Start-Process` s'il doit persister.
- Depuis le téléphone : `http://<IP_PC>:8000/api`. `/api` seul renvoie 404 (normal). L'IP Wi-Fi doit être revérifiée après chaque changement de réseau.
- Expo : `cd mobile && npm.cmd start -- --host lan --port 19000`. L'adresse de l'API est fixe (`https://st.tdscloud.cloud/api` dans `mobile/src/api/client.ts`), plus de champ de configuration ni de variable `.env`.

## Mobile (si modifié)
- La release Gradle exige `ANDROID_KEYSTORE_FILE`, `ANDROID_KEYSTORE_PASSWORD`, `ANDROID_KEYALIAS`, `ANDROID_KEYPASSWORD` : aucun repli silencieux sur la signature debug.
- Version à synchroniser dans `mobile/app.json`, `mobile/package.json` et `mobile/android/app/build.gradle` ; `expo prebuild` remet `versionCode` à 1.
- Publication sur le site : copier `mobile/FinanceMobile-<version>.apk` dans `public/downloads/`. `App\Support\MobileAppRelease::latest()` choisit la version la plus récente (`version_compare`). Elle alimente le widget `App\Filament\Widgets\MobileAppDownload` (tableau de bord) et le bouton flottant `filament.components.mobile-app-fab` monté via `PanelsRenderHook::BODY_END` (masqué pour les invités, positionné au milieu à droite dans `public/css/filament/admin/theme.css`), sans modification de code.
- Vérification back-end : `php artisan test --filter=MobileApiTest`, `--filter=MobileImportApiTest`, `--filter=LoginHistoryTest`, puis `npm.cmd run typecheck`.
