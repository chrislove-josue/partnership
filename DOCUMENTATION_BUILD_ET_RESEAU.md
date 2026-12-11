# Documentation — build, démarrage réseau et APK FinanceMobile

Ce document regroupe **toutes les commandes utiles** pour le projet Laravel (back-office + API) et l’application mobile Expo `FinanceMobile`.

- Racine Laravel : `C:\Project\partnership`
- Application mobile : `C:\Project\partnership\mobile`
- PHP utilisé : **8.3** (`C:\php\php.bat` → `C:\php-8.3\php.exe`)
- PHP 8.5 conservé : `C:\php\php85.bat`
- Port API : **8000**
- Port Metro/Expo : **19000**

---

## 1. Vérifier l’environnement

Dans PowerShell, depuis la racine du projet :

```powershell
cd C:\Project\partnership
php -v
composer --version
node --version
npm --version
java -version
```

Résultat attendu pour `php -v` :

```text
PHP 8.3.35 ...
```

Si `php -v` affiche 8.5, utiliser :

```powershell
C:\php-8.3\php.exe -v
```

Le wrapper `C:\php\php.bat` pointe déjà vers PHP 8.3. Le wrapper pour l’ancien PHP est `C:\php\php85.bat`.

---

## 2. Installer le projet Laravel

```powershell
cd C:\Project\partnership
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate --force
```

Base de données déjà configurée dans `.env` :

```dotenv
DB_HOST=127.0.0.1
DB_DATABASE=partnership
```

Si la base est vide et que les données de départ sont nécessaires :

```powershell
php artisan db:seed --force
```

Pour nettoyer les caches après modification de `.env` :

```powershell
php artisan optimize:clear
```

---

## 3. Configurer l’accès depuis tous les appareils du réseau

### 3.1 Trouver l’IP de la machine

```powershell
Get-NetIPAddress -AddressFamily IPv4 |
  Where-Object { $_.IPAddress -notlike '127.*' -and $_.IPAddress -notlike '169.254.*' } |
  Select-Object IPAddress, InterfaceAlias
```

Sur cette machine, l’IP Wi-Fi actuelle est par exemple :

```text
172.16.206.66
```

Cette IP peut changer selon le réseau. La vérifier avant chaque test sur téléphone.

### 3.2 Autoriser le port 8000 dans le pare-feu Windows

À exécuter dans un **PowerShell administrateur** :

```powershell
netsh advfirewall firewall add rule name="Laravel 8000" dir=in action=allow protocol=TCP localport=8000
```

Pour supprimer la règle plus tard :

```powershell
netsh advfirewall firewall delete rule name="Laravel 8000"
```

### 3.3 Autoriser les origines mobiles dans Laravel

Dans `C:\Project\partnership\.env`, ajouter ou modifier :

```dotenv
MOBILE_APP_ORIGINS=*
APP_URL=http://0.0.0.0:8000
```

Puis :

```powershell
php artisan optimize:clear
```

`*` est pratique pour un réseau local. En production, remplacer par les domaines/IP autorisés.

### 3.4 Démarrer l’API Laravel sur toutes les interfaces

```powershell
cd C:\Project\partnership
php artisan serve --host=0.0.0.0 --port=8000
```

Laisser ce terminal ouvert.

Depuis un autre appareil du même réseau, tester dans un navigateur :

```text
http://172.16.206.66:8000
```

Remplacer `172.16.206.66` par l’IP réelle de la machine.

---

## 4. Adresse de l’API dans l’application mobile

L’adresse de l’API est **fixée dans le code** de l’application :

```text
https://st.tdscloud.cloud/api
```

Elle n’est plus configurable depuis l’APK : l’écran de connexion ne demande que l’email et le mot de passe, et le profil ne contient plus de section « Connexion au serveur ». Pour utiliser un autre serveur, il faut modifier `mobile/src/api/client.ts` puis recompiler l’APK.

Le serveur doit être accessible depuis le téléphone en HTTPS : `https://st.tdscloud.cloud/api/login` (POST) et `https://st.tdscloud.cloud/api/me` (GET, avec jeton).

---

## 5. Démarrer Expo pour développement sur le réseau

Terminal 1 — API Laravel :

```powershell
cd C:\Project\partnership
php artisan serve --host=0.0.0.0 --port=8000
```

Terminal 2 — Expo/Metro :

```powershell
cd C:\Project\partnership\mobile
npm.cmd install
npm.cmd start -- --host lan --port 19000
```

Le QR code affiché peut être scanné avec Expo Go sur un téléphone du même Wi-Fi.

Si le QR code ne s’affiche pas ou si le téléphone ne joint pas le PC :

```powershell
npm.cmd start -- --host lan --port 19000 --clear
```

---

## 6. Vérifications avant build

### Back-end

```powershell
cd C:\Project\partnership
php artisan test --filter=MobileApiTest
php artisan test --filter=MobileImportApiTest
php artisan test
```

Dernier résultat connu : **159 tests réussis (864 assertions)**.

### Mobile

```powershell
cd C:\Project\partnership\mobile
npm.cmd run typecheck
```

---

## 6 bis. Import / export Excel dans l’APK

Les écrans **Dons** et **Partenaires** proposent les mêmes actions que le back-office Filament :

- **Importer depuis Excel** : choisir un fichier `.xlsx` depuis le téléphone ;
- **Télécharger le modèle** : obtenir et partager `modele_dons.xlsx` ou `modele_partenaires.xlsx`.

Endpoints utilisés par l’application (tous protégés par `auth:sanctum`) :

```text
POST   /api/donations/import
GET    /api/donations/template
POST   /api/partners/import
GET    /api/partners/template
```

Les règles sont exactement celles du site web :

- première feuille uniquement, en-têtes normalisés ;
- église et catégorie créées automatiquement si absentes ;
- dédup des dons (`partenaire + église + catégorie + montant + date`) ;
- partenaire retrouvé par email / téléphone / handle KC, ou créé avec `firstName + lastName` ;
- import partenaires avec cellule, adresse, date de naissance et don optionnel ;
- contrôle hiérarchique des droits sur l’église, erreurs affichées par ligne.

Le site ne propose pas d’export brut des listes de dons ou de partenaires : le téléchargement disponible est celui des **modèles d’import**. L’export du rapport de partenariat reste dans **Rapports**.

### Destinataires des rapports de partenariat

- Rapport d’un **membre d’une église locale** : pasteur responsable de cette locale (`pasteur de votre église`), avec copies du pasteur du sous-groupe, du pasteur du groupe et des super administrateurs.
- Rapport du **pasteur d’une église locale sous un sous-groupe** (ex. CE PARAKOU sous CE CALAVI) : envoi au **pasteur du sous-groupe**, avec copies du pasteur du groupe et des super administrateurs.
- Rapport du **pasteur d’une église locale rattachée directement au groupe** : pasteur du groupe, avec copies des super administrateurs.
- Rapport du **personnel d’une église locale** : pasteur de cette locale, avec copies du pasteur du sous-groupe, du pasteur du groupe et des super administrateurs.
- Rapport du **personnel d’un sous-groupe** : pasteur du sous-groupe, avec copies du pasteur du groupe et des super administrateurs.
- Rapport du **personnel de l’église groupe** : pasteur du groupe, avec copies des super administrateurs.
- Rapport du **pasteur d’un sous-groupe** : pasteur du groupe, avec copies des pasteurs de sous-groupe et des super administrateurs.
- Rapport du **pasteur de l’église groupe** : hiérarchie nationale (super administrateurs).
- L’expéditeur est exclu des destinataires. Aucun envoi n’est effectué sans `confirm: true`.

---

## 6 ter. Historique des connexions et déconnexions

Chaque connexion et déconnexion est enregistrée dans la table `login_histories`, quel que soit le canal :

| Canal | Enregistrement |
| --- | --- |
| Site web (Filament, y compris lien magique) | Événements Laravel `Login` / `Logout` captés par `App\Listeners\RecordLoginHistory` |
| Application mobile | `AuthController::login()` / `logout()` via `LoginHistoryService` (`source = mobile`) |

Chaque ligne contient l’utilisateur, l’événement, la source (site web ou application mobile), l’adresse IP, l’appareil et la date/heure.

Consultation par l’utilisateur :

- **Site web** : menu **Mon compte → Historique de connexion** (`/dashboard/login-history`), paginé et limité à ses propres lignes.
- **Application mobile** : **Profil → Sécurité → Historique de connexion** (`GET /api/auth/history`), limité à ses propres lignes.

Aucun historique n’est envoyé par e-mail et aucune donnée d’un autre utilisateur n’est exposée.

```bash
php artisan test --filter=LoginHistoryTest
```

---

## 6 quater. Sessions, cache et cookies

### Sessions

- **Site web** : sessions Laravel stockées en base (`SESSION_DRIVER=database`), cookie de session `suivi-des-partenariats-session`, régénéré à la connexion. `SESSION_HTTP_ONLY=true` et `SESSION_SAME_SITE=lax` par défaut ; activer `SESSION_SECURE_COOKIE=true` en HTTPS.
- **Application mobile** : pas de cookies. Le jeton Sanctum, le compte et les détails de la session (`connectedAt`, `lastSyncAt`) sont conservés dans `expo-secure-store`. Une réponse `401` ferme la session automatiquement ; une panne réseau conserve le jeton et autorise la consultation hors-ligne. Les dates sont visibles dans **Profil → Sécurité**.

### Cache

- **Mobile** : réponses GET en cache local 5 minutes (`mobile/src/api/cache.ts`), avec données périmées en secours hors-ligne et invalidation après écriture.
- **Serveur** : `App\Services\ReportCache` met en cache les rapports de partenariat (`REPORT_CACHE_TTL`, 300 s par défaut) via `config('cache.report_ttl')`. La clé inclut une version globale incrémentée par `AppServiceProvider` dès qu’un don, partenaire, église, catégorie ou cellule est créé, modifié ou supprimé : aucune donnée périmée après une modification.

### Cookies

Une bannière Filament (`resources/views/filament/components/cookie-consent.blade.php`) explique les trois cookies utilisés : session, `XSRF-TOKEN` et `churchmanager_cookie_consent`. Le choix est mémorisé 6 mois dans ce dernier cookie, écrit par le navigateur et exclu du chiffrement via `bootstrap/app.php`. Aucun cookie publicitaire ou de suivi n’est déposé.

```bash
php artisan test --filter=ReportCacheTest
php artisan test --filter=CookieConsentTest
```

---

## 6 quinquies. Personnel par église (comptes STAFF)

Chaque église possède un compte de personnel (`STAFF`) actif, créé et maintenu par la commande idempotente :

```bash
php artisan church:ensure-staff
```

Options utiles :

```bash
php artisan church:ensure-staff --church="CE PARAKOU"   # une seule église (id ou nom)
php artisan church:ensure-staff --domain=exemple.org     # domaine des adresses email
php artisan church:ensure-staff --password=...           # mot de passe initial
```

La commande ne crée que les comptes manquants, réactive les comptes désactivés et ne modifie jamais un mot de passe existant. Elle peut être relancée après l’ajout d’une église. Le domaine et le mot de passe par défaut sont configurables dans `.env` (`STAFF_EMAIL_DOMAIN`, `STAFF_DEFAULT_PASSWORD`) ; valeurs par défaut : `churchmanager.test` et `azerty123`.

Les 11 comptes générés (mot de passe initial `azerty123`, à changer après première connexion) :

| Église | Adresse email |
| --- | --- |
| CE SIKECODJI (groupe) | staff.ce-sikecodji@churchmanager.test |
| CE CALAVI (sous-groupe) | staff.ce-calavi@churchmanager.test |
| CE FIDJROSSE | staff.ce-fidjrosse@churchmanager.test |
| CE PARAKOU | staff.ce-parakou@churchmanager.test |
| CE BOHICON | staff.ce-bohicon@churchmanager.test |
| CE HEVIE | staff.ce-hevie@churchmanager.test |
| CE PAHOU | staff.ce-pahou@churchmanager.test |
| CE COME 2 | staff.ce-come-2@churchmanager.test |
| CE SEME | staff.ce-seme@churchmanager.test |
| CE LOKOSSA | staff.ce-lokossa@churchmanager.test |
| CE POBE | staff.ce-pobe@churchmanager.test |

Un personnel peut saisir, modifier et importer les dons et partenaires de **sa propre église** uniquement. Il reçoit les notifications de dons de son église. Il peut consulter et envoyer le rapport de son église au **pasteur de cette même église** (locale, sous-groupe ou groupe), avec le niveau suivant en copie. Il ne peut pas gérer les utilisateurs, les églises, les catégories ni lire les églises filles.

### Attribution des rôles depuis l’écran « Créer un utilisateur »

Le champ **Rôles** est filtré selon le niveau du créateur, et chaque attribution est revérifiée côté serveur (formulaire Filament et API) :

| Créateur | Rôles attribuables |
| --- | --- |
| Pasteur local | Personnel (`STAFF`) |
| Pasteur de sous-groupe | Pasteur local, Personnel |
| Pasteur de groupe | Pasteur de sous-groupe, Pasteur local, Personnel |
| Super administrateur | Tous les rôles |

L’église assignée doit toujours appartenir au périmètre du créateur. Tenter d’envoyer un rôle ou une église non autorisés est refusé avec un message en français.

```bash
php artisan test --filter=ChurchStaffCommandTest
php artisan test --filter=UserRoleAssignmentTest
```

---

## 7. Générer les assets (logo et icônes)

Les sources sont dans `mobile/assets/` :

- `icon.png` — icône Android classique ;
- `adaptive-icon.png` — icône adaptive Android ;
- `logo.png` — logo affiché sur l’écran de connexion ;
- `generate-assets.ps1` — script de génération.

Pour régénérer les images après modification du script :

```powershell
cd C:\Project\partnership\mobile
powershell -NoProfile -ExecutionPolicy Bypass -File .\assets\generate-assets.ps1
```

Le logo doit porter la mention **« Gestion financière »**.

---

## 8. Build local de l’APK (méthode recommandée)

### 8.1 Prérequis

Java 17 et Android SDK sont déjà installés :

```text
JAVA_HOME      C:\Program Files\Eclipse Adoptium\jdk-17.0.21.9-hotspot
ANDROID_HOME   C:\Users\HP\AppData\Local\Android\Sdk
```

Dans chaque nouveau terminal PowerShell, positionner les variables :

```powershell
$env:JAVA_HOME='C:\Program Files\Eclipse Adoptium\jdk-17.0.21.9-hotspot'
$env:ANDROID_HOME='C:\Users\HP\AppData\Local\Android\Sdk'
$env:ANDROID_SDK_ROOT=$env:ANDROID_HOME
$env:PATH="$env:JAVA_HOME\bin;$env:ANDROID_HOME\platform-tools;$env:ANDROID_HOME\cmdline-tools\latest\bin;$env:PATH"
```

### 8.2 Commands complètes

```powershell
cd C:\Project\partnership\mobile
npm.cmd install
npm.cmd run typecheck
npx.cmd expo prebuild --platform android
```

Si le dossier `android/` est corrompu ou après un changement de dépendances natives :

```powershell
npx.cmd expo prebuild --platform android --clean
```

Puis compiler :

```powershell
cd C:\Project\partnership\mobile\android
.\gradlew.bat assembleRelease --no-daemon
```

Copier l’APK final :

```powershell
cd C:\Project\partnership
copy .\mobile\android\app\build\outputs\apk\release\app-release.apk .\mobile\FinanceMobile-1.6.5.apk /Y
```

Le numéro de version est aligné dans `mobile/app.json`, `mobile/package.json` et `mobile/android/app/build.gradle` (`versionCode` / `versionName`). Pour une nouvelle version, incrémenter ces trois fichiers avant le build. Attention : `expo prebuild` réécrit `build.gradle` et remet `versionCode 1` — le remettre à la valeur voulue **après** le prebuild, avant Gradle.

APK prêts à installer :

```text
C:\Project\partnership\mobile\FinanceMobile-1.0.0.apk   (ancienne version)
C:\Project\partnership\mobile\FinanceMobile-1.1.0.apk   (ancienne version)
C:\Project\partnership\mobile\FinanceMobile-1.2.0.apk   (ancienne version, historique de connexion)
C:\Project\partnership\mobile\FinanceMobile-1.3.0.apk   (ancienne version, tableau de bord enrichi)
C:\Project\partnership\mobile\FinanceMobile-1.3.1.apk   (ancienne version, comptage des églises corrigé)
C:\Project\partnership\mobile\FinanceMobile-1.3.2.apk   (ancienne version, session/cache/cookies)
C:\Project\partnership\mobile\FinanceMobile-1.6.4.apk   (ancienne version, adresse API configurable)
C:\Project\partnership\mobile\FinanceMobile-1.6.5.apk   (version actuelle, adresse API fixe)
```

### 8.3 Installer sur un téléphone branché en USB

```powershell
cd C:\Project\partnership\mobile
adb install -r FinanceMobile-1.6.5.apk
```

Ou copier simplement le fichier `.apk` sur le téléphone et l’ouvrir.

### 8.4 Publier l’APK sur le site (bouton de téléchargement)

Le tableau de bord Filament affiche une carte **Application mobile FinanceMobile** avec le bouton **Télécharger l’application Mobile**. Un **bouton flottant au milieu à droite** (même style que le bouton d’assistance) reste visible sur toutes les pages du panneau, une fois connecté. Les deux utilisent la dernière version publiée.

Déposer l’APK dans le dossier public du site :

```powershell
cd C:\Project\partnership
New-Item -ItemType Directory -Force public\downloads
Copy-Item .\mobile\FinanceMobile-1.6.5.apk .\public\downloads\FinanceMobile-1.6.5.apk -Force
```

Le widget `app/Filament/Widgets/MobileAppDownload.php` sélectionne automatiquement la **version la plus récente** (`FinanceMobile-<version>.apk`) présente dans `public/downloads` : lors d’une nouvelle livraison, il suffit d’y déposer le nouvel APK, sans modifier le code. La version, la taille et la date de mise à jour sont affichées sous le bouton.

Le fichier reste accessible par son URL directe : `https://st.tdscloud.cloud/downloads/FinanceMobile-1.6.5.apk`. Pour réserver le téléchargement aux utilisateurs connectés, il faudrait déplacer l’APK hors de `public/` et le servir par une route authentifiée.

Après un déploiement, vider les caches si le bouton n’apparaît pas :

```powershell
C:\php\php.bat artisan optimize:clear
```

---

## 9. Build EAS (alternative cloud)

```powershell
cd C:\Project\partnership\mobile
npm.cmd install -g eas-cli
eas login
eas build -p android --profile apk
```

Le profil `apk` est défini dans `mobile/eas.json`.

Le build local reste la méthode de référence sur cette machine.

---

## 10. Problèmes fréquents

### Le téléphone ne se connecte pas à l’API

Vérifier dans cet ordre :

1. Le serveur `https://st.tdscloud.cloud` répond (HTTPS valide, API déployée).
2. Le téléphone a accès à Internet (Wi-Fi ou données mobiles).
3. `https://st.tdscloud.cloud/up` renvoie `200`.
4. `https://st.tdscloud.cloud/api/login` en POST répond en JSON (422 sans identifiants).
5. L’APK utilisé est bien la version 1.6.5 ou plus récente : l’adresse de l’API y est fixe.
6. `MOBILE_APP_ORIGINS` autorise l’origine de l’application côté Laravel.

### `https://st.tdscloud.cloud/api` renvoie une page web

C’est normal : il n’existe pas de route `/api` racine. Utiliser plutôt :

```text
https://st.tdscloud.cloud/api/login   (POST)
https://st.tdscloud.cloud/api/me      (GET, avec token)
```

Une réponse `405` sur `/api/login` en GET est également normale : cette route attend un POST.

### `php` affiche encore 8.5

Utiliser explicitement :

```powershell
C:\php-8.3\php.exe -v
```

Ou vérifier que `C:\php\php.bat` contient :

```bat
@echo off
"C:\php-8.3\php.exe" %*
```

### Erreur Gradle / Java

Vérifier :

```powershell
java -version
```

Doit afficher Java 17. Repositionner `JAVA_HOME`, `ANDROID_HOME` et `PATH` comme au paragraphe 8.1.

### L’APK est plus ancien que les modifications

Recompiler puis recopier :

```powershell
cd C:\Project\partnership\mobile\android
.\gradlew.bat assembleRelease --no-daemon
cd ..
copy .\android\app\build\outputs\apk\release\app-release.apk .\FinanceMobile-1.3.2.apk /Y
```

---

## 10 bis. Base de données locale et synchronisation (APK 1.4.0)

L’APK embarque une base SQLite (`mobile/src/db/database.ts`, `expo-sqlite`) créée au premier lancement. Elle contient les églises, cellules, catégories, partenaires et dons, ainsi qu’une file d’attente (`outbox`) des modifications effectuées hors-ligne.

- **Travail hors-ligne** : les lectures `/churches`, `/cellules`, `/categories`, `/partners` et `/donations` utilisent la base locale lorsque le réseau est indisponible. Les créations, modifications et suppressions sont enregistrées dans l’outbox et rejouées automatiquement dès que le serveur répond.
- **Synchronisation incrémentale** : au démarrage, toutes les 5 minutes et au retour de l’application au premier plan. Les endpoints `/sync/deletions` et les filtres `updated_after` (églises, cellules, catégories, partenaires, dons) ne renvoient que les changements depuis la dernière synchronisation.
- **Conflits** : le serveur est prioritaire. Une modification locale non encore transmise n’est jamais écrasée ; si le serveur la refuse (droits, validation, donnée supprimée), l’outbox est purgée et le conflit est affiché dans **Profil → Données hors-ligne**.
- **Persistance après désinstallation** : une copie de la base est conservée dans `Documents/FinanceMobile/finance.sqlite` et restaurée après réinstallation. Les fichiers exportés (XLSX) sont enregistrés dans `Documents/FinanceMobile/files/`. Android exige l’autorisation spéciale **« Tous les fichiers »** : l’application propose d’ouvrir les paramètres lors du premier lancement, et l’état est visible dans **Profil → Données hors-ligne**. Sans cette autorisation, l’application fonctionne avec la base privée mais ne conserve rien après désinstallation.
- Les suppressions serveur sont tracées par `sync_deletions` (migration `2026_11_20_140000`) via `App\Observers\SyncDeletionObserver`, afin que les enregistrements supprimés disparaissent aussi du téléphone.

Le bouton **Synchroniser maintenant** de l’écran Profil force une synchronisation et affiche un récapitulatif. Les tests Laravel et le typage mobile doivent être relancés après toute modification de ce mécanisme :

```powershell
cd C:\Project\partnership
php artisan test
cd mobile
npm.cmd run typecheck
```

---

## 11. Résumé rapide

```powershell
# API accessible sur le réseau
cd C:\Project\partnership
php artisan serve --host=0.0.0.0 --port=8000

# Expo en réseau
cd C:\Project\partnership\mobile
npm.cmd start -- --host lan --port 19000

# Build APK
npm.cmd run typecheck
npx.cmd expo prebuild --platform android
cd android
.\gradlew.bat assembleRelease --no-daemon
cd ..
copy .\android\app\build\outputs\apk\release\app-release.apk .\FinanceMobile-1.6.5.apk /Y
```

Adresse de l’API utilisée par l’application (fixe, non modifiable) :

```text
https://st.tdscloud.cloud/api
```
