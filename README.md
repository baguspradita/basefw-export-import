# BASEFW (Base Framework)

Kerangka kerja aplikasi web modular berbasis **PHP 8+**, **MySQL/MariaDB (PDO)**, **jQuery AJAX Single-Page Application (SPA)**, dan **Sneat Bootstrap 5** yang dirancang sebagai fondasi sistem terintegrasi instansi pemerintah, lengkap dengan **Self-Contained Plugin Export-Import Engine**, **RBAC granular**, **Runtime Self-Healing**, **CMS ringan**, dan **REST API Gateway**.

---

## Daftar Isi

- [Ringkasan dan Evolusi Sistem](#ringkasan-dan-evolusi-sistem)
- [Arsitektur dan Stack Teknologi](#arsitektur-dan-stack-teknologi)
  - [Alur Eksekusi Sistem](#alur-eksekusi-sistem)
  - [Stack Teknologi](#stack-teknologi)
- [Daftar Modul Inti](#daftar-modul-inti)
- [Sistem Export dan Import Modul (Plugin Ecosystem)](#sistem-export-dan-import-modul-plugin-ecosystem)
  - [1. Export Plugin (`ExportPlugin`)](#1-export-plugin-exportplugin)
  - [2. Manajemen dan Import Plugin (`Plugin`)](#2-manajemen-dan-import-plugin-plugin)
  - [3. Runtime Self-Healing (`service.php`)](#3-runtime-self-healing-servicephp)
  - [4. Struktur Paket ZIP dan Manifes `plugin.json`](#4-struktur-paket-zip-dan-manifes-pluginjson)
- [Peningkatan Core, Database, dan Stabilitas UI](#peningkatan-core-database-dan-stabilitas-ui)
- [Struktur Direktori Proyek](#struktur-direktori-proyek)
- [Instalasi dan Setup Lokal](#instalasi-dan-setup-lokal)
  - [Prasyarat Sistem](#prasyarat-sistem)
  - [Langkah Setup Laragon atau XAMPP](#langkah-setup-laragon-atau-xampp)
  - [URL Akses dan Keamanan Awal](#url-akses-dan-keamanan-awal)
- [Migrasi Database](#migrasi-database)
- [Kontrol Keamanan Sistem](#kontrol-keamanan-sistem)
- [API Gateway dan Portal Publik](#api-gateway-dan-portal-publik)
- [Panduan Pengembangan BaseFW](#panduan-pengembangan-basefw)
- [Pengujian Otomatis dan Dokumentasi Teknis](#pengujian-otomatis-dan-dokumentasi-teknis)

---

## Ringkasan dan Evolusi Sistem

`basefw-og` diturunkan dari kerangka kerja modular internal `subdomain` lalu disempurnakan dengan standar keamanan modern, kompatibilitas PHP 8.2-8.4 dan MySQL/MariaDB, serta sistem distribusi modul mandiri antar-aplikasi:

1. **Portabilitas Modul Tanpa Salin Manual**: Modul atau satu grup menu utuh dapat dikemas menjadi arsip `.zip` mandiri melalui `ExportPlugin` dan dipasang ke instance BaseFW lain melalui modul `Plugin` tanpa menyalin berkas maupun mengeksekusi SQL manual di phpMyAdmin.
2. **Keamanan dan Isolasi Data Bawaan**: Ekspor paket modul dikunci pada mode skema **DDL-Only** agar data operasional lokal tidak bocor, sementara proses impor menerapkan validasi *magic bytes*, anti-*Zip Slip*, isolasi tabel referensi (`ref_*`), dan toleransi tabrakan kunci (MySQL Error `1062`).
3. **Sinkronisasi Lifecycle Migrasi dan Git**: Pembuatan dan pencopotan paket modul otomatis menyinkronkan atau membersihkan berkas SQL di `migrations/` dengan pengecekan hash idempoten serta daftar hitam pelindung migrasi inti framework.
4. **Kesiapan Produksi**: Dilengkapi *lazy rehashing* MD5 ke bcrypt, proteksi CSRF global, *brute-force lockout* (`LoginLock`), audit trail (`LogActivity`), backup database `.sql.gz`, `CrudGenerator` *private-by-default*, serta gateway REST API (`DataInteropApi`).

---

## Arsitektur dan Stack Teknologi

### Alur Eksekusi Sistem

```text
+-------------------------------------------------------------------------+
|                              Client Browser                             |
+---------+---------------------------+-------------------------+---------+
          |                           |                         |
          | Portal Publik             | Admin SPA               | REST API
          v                           v                         v
+-------------------+       +-------------------+     +-------------------+
|     index.php     |       |     login.php     |     |      api.php      |
|  public/routes    |       |   loginout.php    |     |  DataInteropApi   |
|  public-service   |       +---------+---------+     |  (Bearer SHA-256) |
+---------+---------+                 |               +---------+---------+
          |                           v                         |
          |                 +-------------------+               |
          |                 |     main.php      |               |
          |                 | Sneat BS5 +       |               |
          |                 | Mustache Shell    |               |
          |                 +---+-----------+---+               |
          |                     |           |                   |
          |               AJAX  |           | Stream Export     |
          |          X-CSRF-Tok |           | (?id_export=...)  |
          |                     v           v                   |
          |              +-----------+ +----------+             |
          |              |service.php| |export.php|             |
          |              |Self-Heal  | +----+-----+             |
          |              +-----+-----+      |                   |
          |                    |            |                   |
          +--------------------+------------+-------------------+
                               |
                               v
           +----------------------------------------+
           | lib/server/class.os.php (Session,      |
           |   RBAC, Audit Log, SettingsHelper)     |
           | lib/server/class.database.php (PDO)    |
           +-------------------+--------------------+
                               |
          +--------------------+--------------------+
          v                                         v
+-------------------+                     +-------------------+
|    DB_FW_NAME     |                     |   DB_DATA_NAME    |
| MySQL / MariaDB   |                     | MySQL / MariaDB   |
| RBAC, Sessions,   |                     | atau Oracle DB    |
| CMS, Plugins, API |                     | (DBORA / OCI8)    |
+-------------------+                     +-------------------+
```

### Stack Teknologi

| Lapisan | Teknologi | Detail Implementasi |
| :--- | :--- | :--- |
| **Backend Runtime** | PHP 8+ (kompatibel 8.2-8.4) | Arsitektur OOP modular tanpa Composer, `ZipArchive` native PHP, `PDO` (`ATTR_EMULATE_PREPARES => false`) |
| **Database** | MySQL 8.0+ / MariaDB (InnoDB) | Dukungan dual-database (`DB_FW_NAME` & `DB_DATA_NAME`) serta opsi koneksi Oracle (`lib/server/class.dbora.php`) |
| **Frontend Admin** | Sneat Bootstrap 5 + jQuery | SPA loader di `app/main.js` & `app/module.js`, Mustache.js, DataTables, jsGrid, Select2, Boxicons |
| **Portal Publik** | Bootstrap 5.3 + PHP Views | Routing bersih di `public/routes.php` dan `template/public/template.php` |
| **Dokumen & Media** | TCPDF, mPDF (5.7 & 7.0), PHPExcel, PDFMerger | Engine ekspor PDF/Excel via `export.php`, ditambah `lib/Captcha.php` (GD) dan `lib/QrHelper.php` |

---

## Daftar Modul Inti

Seluruh modul inti berada di direktori `modules/`:

| Kategori | Modul | Fungsi Utama |
| :--- | :--- | :--- |
| **Distribusi & Plugin** | `ExportPlugin`, `Plugin` | Pengemasan modul/bundle menjadi paket `.zip` DDL-only (`Developer > Export Plugin`) serta instalasi, inspeksi, toggle status, dan uninstall paket modul (`Administrator > Plugin`) |
| **Dashboard & Generator** | `Dashboard`, `CrudGenerator`, `CodeModule` | Ringkasan dashboard admin, generator CRUD Sneat *private-by-default*, serta registrasi metadata `modules` & `actions` |
| **Pengguna & Akses (RBAC)** | `UserManagement`, `UserOtoritas`, `UserInfo` | Manajemen akun, grup, matriks otorisasi per modul/action, profil user, serta pembatasan unit kerja (`user_unit_enabled`) |
| **Keamanan, Audit & Backup** | `LoginLock`, `LogActivity`, `DatabaseBackup` | Manajemen blokir brute-force (`log_login_failed`), monitoring sesi & aktivitas (`sessions`, `log_activity`), dan backup database `.sql.gz` |
| **Konfigurasi Sistem** | `settingsAplikasi`, `Setting` | Pengelolaan parameter dinamis di tabel `settings` (captcha, lockout, idle timeout, public front, developer mode, upload limits) |
| **CMS & Layanan Publik** | `Post`, `PublicTamu` | Artikel berita portal + moderasi komentar (`posts`, `post_comments`) dan buku tamu publik (`tamu`, `kunjungan`) |
| **API Gateway** | `DataInteropApi`, `ApiClient`, `ApiLog`, `ApiRegistry` | Endpoint API terautentikasi Bearer SHA-256 (`api.php`), manajemen token client, daftar rute terdaftar, dan log akses API |
| **Referensi Developer** | `SampleModule`, `SampleWindow`, `SampleUpload` | Contoh modul dasar, modal window, dan contoh upload tervalidasi `finfo_file()` |

---

## Sistem Export dan Import Modul (Plugin Ecosystem)

### 1. Export Plugin (`ExportPlugin`)

Tersedia pada menu **Developer > Export Plugin** (`modules/ExportPlugin/`):

- **Dua Mode Ekspor (`admin_buildPackage`)**:
  - **Single Module (`buildSinglePackage`)**: Mengemas satu modul terpilih ke dalam paket `.zip` mandiri.
  - **Bundle Menu Group (`buildBundlePackage`)**: Mengemas beberapa modul pilihan atau seluruh modul aktif dalam satu grup menu ke struktur `files/{ModuleName}/...`.
- **Proteksi Modul Inti (`isCoreModule`)**: Menolak ekspor terhadap modul inti framework (`Dashboard`, `UserManagement`, `Plugin`, `ExportPlugin`, `CrudGenerator`, `DataInteropApi`, dll.).
- **Pemindaian Dependensi Otomatis**:
  - **External Dependency Scanner (`scanExternalDependencies`)**: Memindai pernyataan `require`/`require_once`/`include`/`include_once` secara rekursif untuk menyertakan berkas pendukung di luar folder modul ke subdirektori `extra_files/`.
  - **Table & Stored Function Scanner (`scanDetectedTables`, `scanStoredFunctions`)**: Mendeteksi tabel bisnis pada kode modul (mengecualikan tabel inti framework `isFrameworkTable()`), mengekstrak *MySQL Stored Functions* aktif dari `SHOW FUNCTION STATUS`, serta menghapus klausa `DEFINER` agar portabel lintas server.
  - **Required Directories Scanner (`scanRequiredDirectories`)**: Mencatat kebutuhan direktori upload/aset ke manifes `plugin.json`.
- **Skema DDL-Only Non-Destruktif**:
  - Ekspor dikunci ke struktur tabel murni (`$params['include_data'] = 0`) menggunakan `SHOW CREATE TABLE`, diubah ke `CREATE TABLE IF NOT EXISTS`, dan menghapus counter `AUTO_INCREMENT`, sehingga data operasional sensitif tidak pernah ikut terbawa dalam paket ekspor.
  - Tetap menyertakan registrasi metadata terfilter (`modules`, `actions`, `group_has_modules`, `group_has_actions`) serta menghasilkan `uninstall.sql`.
- **Sinkronisasi Migrasi & Download Aman**:
  - `syncMigrationFile()` menyimpan skrip instalasi ke `migrations/YYYY_MM_DD_NN_{plugin_id}_install.sql` (dan menyertakan salinannya di dalam `migrations/` pada ZIP) dengan pengecekan hash MD5 SQL ternormalisasi agar idempoten di Git.
  - `admin_download()` memvalidasi nama file `.zip` dan batas direktori `realpath()` sebelum mengirim arsip.

### 2. Manajemen dan Import Plugin (`Plugin`)

Tersedia pada menu **Administrator > Plugin** (`modules/Plugin/`):

- **Pra-Inspeksi Paket (`admin_inspect`)**:
  - Memvalidasi ekstensi `.zip`, ukuran maksimal 25 MB, dan *magic bytes* ZIP (`PK\x03\x04`, `PK\x05\x06`, `PK\x07\x08`).
  - Memeriksa ancaman *Zip Slip* (path traversal `..`, null byte `\0`, dan path absolut) serta membaca manifes `plugin.json` dan `install.sql` sebelum menampilkan kartu pratinjau paket di antarmuka modal.
- **Smart Auto-Detect ZIP Manual (`detectManualModuleInZip`)**:
  - Mendukung pengunggahan arsip ZIP modul manual tanpa `plugin.json` dengan mendeteksi class `NamaModul extends Database`, pasangan file `.js`, tabel yang dirujuk (`detectTablesInZip`), serta auto-registrasi modul & aksi controller `admin_*`.
- **Ekstraksi Terisolasi & Auto-Provisioning**:
  - Menerapkan *Secondary Boundary Confinement* saat mengekstrak berkas ke `modules/` dan `extra_files/`, serta membuat direktori upload wajib melalui `autoProvisionDirectories()`.
- **Smart SQL Execution & Collision Tolerance (`executeSqlScript`)**:
  - Memisahkan query multi-delimiter (`DELIMITER $$`) untuk *stored functions* dan DDL/DML standar.
  - Mengubah `INSERT INTO` biasa menjadi `INSERT IGNORE INTO` dan menangani Error MySQL `1062` / SQLSTATE `23000` (*Duplicate entry*) sebagai peringatan log tanpa membatalkan proses instalasi.
  - Mendukung sakelar data bawaan (`include_data` / `skip_data`): bila mode struktur bersih dipilih, `emptyBusinessTables()` mengosongkan tabel bisnis modul sambil melindungi tabel sistem inti serta tabel referensi (`ref_*` / `reff_*`) yang tidak dideklarasikan eksplisit oleh plugin.
- **Manajemen Status & Clean Uninstall (`admin_toggleStatus`, `admin_uninstall`)**:
  - Mengaktifkan atau menonaktifkan modul melalui tabel `installed_plugins` dan `modules` tanpa menghapus berkas.
  - Menghapus modul secara bersih saat uninstall: mencabut hak akses RBAC, menghapus direktori modul, men-drop tabel bisnis (opsional), serta membersihkan berkas migrasi milik plugin lewat `cleanMigrationFiles()` dengan daftar hitam pelindung 25 berkas migrasi inti framework (`isCoreMigration()`).

### 3. Runtime Self-Healing (`service.php`)

- Pada `service.php`, jika pengguna dengan peran Administrator (`admin` / `isadmin = 1`) memanggil method aksi controller (`admin_*`) yang sudah ada di kelas PHP namun belum terdaftar di tabel `actions`, sistem otomatis mendaftarkan aksi tersebut ke tabel `actions` dan `group_has_actions` secara *real-time*. Pengguna non-admin tetap ditolak secara ketat.

### 4. Struktur Paket ZIP dan Manifes `plugin.json`

```text
paket_plugin.zip
+-- plugin.json          # Metadata manifes (plugin_id, type, version, modules, tables, extra_files, required_directories)
+-- install.sql          # Skrip DDL (CREATE TABLE IF NOT EXISTS, Stored Functions, registrasi modules/actions/RBAC)
+-- uninstall.sql        # Skrip pembersihan modul, aksi, dan tabel plugin
+-- migrations/          # Salinan berkas migrasi YYYY_MM_DD_NN_{plugin_id}_install.sql
+-- files/               # Berkas modul target (single: files/*; bundle: files/{ModuleName}/*)
+-- extra_files/         # Pustaka eksternal di luar folder modul (jika terdeteksi)
```

---

## Peningkatan Core, Database, dan Stabilitas UI

Selain subsistem Export/Import, repositori ini mencakup serangkaian penyempurnaan platform inti:

- **Harmonisasi SQL MySQL 8 & MariaDB (`basefw.sql`)**: Menyesuaikan collation ke `utf8mb4_general_ci` dan menghapus klausa non-portabel `DEFAULT ENCRYPTION='N'` agar berjalan mulus di MySQL maupun MariaDB lokal.
- **Penguatan `SettingsHelper.php` dan `class.os.php`**: Penambahan metode `isPublicFrontEnabled()`, `isDeveloperModeEnabled()`, `getSessionIdleTimeoutMinutes()`, `getSessionIdleTimeoutSqlInterval()`, serta `Os::isDeveloperModule()` dengan *prepared statement*.
- **Perbaikan `settingsAplikasi`**: Mengisolasi `$booleanKeys` agar opsi checkbox yang di-uncheck (seperti *captcha* atau *developer mode*) tersimpan menjadi `'0'` dan tidak tertahan nilai lama.
- **Sanitasi Judul Halaman Login (`login.php`)**: Membersihkan tag HTML dari nilai `app_title` menggunakan `strip_tags()` agar judul tab browser tampil bersih.
- **Stabilitas Frontend DataTables & Prototype Guard (`Plugin.js`)**: Menjadikan `String.prototype.setTokens` (dari `fileinput.min.js`) non-enumerable via `Object.defineProperty` guna mencegah error `a.charAt is not a function` pada DataTables dengan jQuery 3.x, serta menerapkan Toast & Modal Bootstrap 5 yang terisolasi pada root modul `MyApp.$me()`.

---

## Struktur Direktori Proyek

```text
basefw-og/
+-- .htaccess                   # Proteksi akses langsung .sql/.env, nonaktifkan directory index, batasi lib/modules/tools
+-- api.php                     # Entry point REST API Gateway (DataInteropApi)
+-- basefw.sql                  # Seed database awal BaseFW (database `basefw`, collation utf8mb4_general_ci)
+-- download.php                # Handler unduhan berkas terproteksi
+-- export.php                  # Dispatcher ekspor PDF/Excel/HTML berbasis tm_export & CSRF
+-- index.php                   # Entry point portal publik (atau redirect ke login.php jika public_front_enabled=0)
+-- login.php                   # Halaman login admin (Sneat/SmartAdmin) + captcha
+-- loginout.php                # Proses autentikasi, lazy rehash MD5->bcrypt, lockout, cookie sesi, logout
+-- main.php                    # Shell Admin SPA (Sneat Bootstrap 5 + Mustache)
+-- public-service.php          # Endpoint AJAX publik (PublicTamu)
+-- service.php                 # Router utama AJAX SPA (_init HTML modul, dispatch {option}_{action}, self-healing admin)
+-- _i.php                      # Endpoint interop API legacy
+-- app/                        # Core JS SPA (main.js, module.js, dashboard.js, util.js, login.js)
+-- assets/                     # Aset frontend dan pustaka CSS/JS lokal
+-- docs/                       # Dokumentasi arsitektur HTML/PDF/MD & panduan troubleshooting (docs/troubleshooting/)
+-- lib/                        # Helper inti (Security.php, SettingsHelper.php, Captcha.php, QrHelper.php) & library vendor
|   +-- server/                 # Konfigurasi (config.php, config.localhost.php) & engine core (class.os.php, class.database.php, dll.)
+-- migrations/                 # 25 skrip migrasi SQL kronologis (Mei 2026 - November 2026)
+-- modules/                    # 22 modul inti framework (termasuk ExportPlugin & Plugin)
+-- plugins/                    # Plugin UI frontend (select2, mustache, jquery-validate, fullcalendar, dll.)
+-- public/                     # Router dan view portal publik (routes.php, home.php, about.php, berita.php, post.php, tamu.php)
+-- reports/                    # Direktori template/output laporan
+-- storage/
|   +-- backups/database/       # Arsip backup database terkompresi (.sql.gz)
|   +-- plugins/export/         # Output arsip ZIP hasil ExportPlugin
|   +-- plugins/temp/           # Direktori kerja sementara manajemen plugin
+-- template/                   # Template UI: sneat-1.0.0/ (admin aktif), public/ (portal), smartadmin/ (arsip)
+-- tools/                      # Skrip CLI migrasi, audit fungsional, dan suite pengujian otomatis
+-- upload/                     # Direktori file unggahan (dilindungi .htaccess)
```

---

## Instalasi dan Setup Lokal

### Prasyarat Sistem

- **PHP `8.x`** (diuji pada PHP 8.2-8.4) dengan ekstensi aktif: `pdo_mysql`, `zip` (`ZipArchive`), `gd`, `fileinfo`, `mbstring`.
- **Database**: MySQL `8.0+` atau MariaDB (InnoDB).
- **Web Server**: Apache (Laragon atau XAMPP) dengan `mod_rewrite` aktif untuk aturan `.htaccess`.

### Langkah Setup Laragon atau XAMPP

1. **Letakkan kode di webroot**
   Tempatkan direktori proyek di webroot lokal (misal `C:\laragon\www\magang5\basefw-og` atau `basefw/`) dan pastikan folder `storage/plugins/`, `storage/backups/database/`, `modules/`, dan `migrations/` memiliki izin tulis PHP.

2. **Impor database awal dan jalankan migrasi**
   - Berkas `basefw.sql` secara default membuat dan menggunakan database bernama `basefw`. Anda dapat langsung mengimpor `basefw.sql` atau menyesuaikannya ke database target (default di `lib/server/config.localhost.php` adalah `basefw-og`):

   ```bash
   mysql -u root < basefw.sql
   ```

   - Pastikan `DB_FW_NAME` di `lib/server/config.localhost.php` cocok dengan nama database yang Anda gunakan, lalu jalankan skrip migrasi CLI agar seluruh 25 migrasi (termasuk tabel `installed_plugins`, modul `ExportPlugin`, `Plugin`, dan aksi `admin_inspect`) terpasang:

   ```bash
   php tools/migrate.php status
   php tools/migrate.php up
   ```

3. **Sesuaikan konfigurasi lokal (`lib/server/config.localhost.php`)**
   `lib/server/config.php` otomatis memuat `lib/server/config.localhost.php` saat berjalan dari CLI atau diakses melalui `localhost`, `127.0.0.1`, atau `::1` (lingkungan server produksi memakai `lib/server/config.online.php`). Konstanta yang perlu diperhatikan:
   - `APP_ROOT_FOLDER`: `'basefw'` (sesuaikan dengan subdirektori URL atau Virtual Host Anda).
   - `DB_FW_HOST`, `DB_FW_DRIVER` (`'mysql'`), `DB_FW_NAME` (`'basefw-og'` atau `'basefw'`), `DB_FW_USER`, `DB_FW_PASSWORD`.
   - `DB_DATA_USING_MYSQL` (`true`), `DB_DATA_USING_ORACLE` (`false`), dan `DB_DATA_NAME`.
   - Jangan pernah menyimpan kredensial produksi ke repositori atau dokumentasi.

### URL Akses dan Keamanan Awal

Sesuaikan prefix `<base-url>` dengan Virtual Host atau folder webroot Anda:

- **Portal Publik**: `<base-url>/` (berita: `<base-url>/berita`, buku tamu: `<base-url>/tamu`)
- **Login Admin**: `<base-url>/login.php`
- **API Health Check**: `GET <base-url>/api.php/data-interop/health`

Akun bawaan pada `basefw.sql`:
- **Username**: `admin`
- **Password awal**: `admin`

> **Peringatan Keamanan**: Segera ubah kata sandi bawaan `admin` setelah login pertama melalui menu `UserInfo` atau `UserManagement`, dan nonaktifkan `display_errors` pada konfigurasi server produksi (`USE_CONFIG_ONLINE = 1`).

---

## Migrasi Database

Direktori `migrations/` menyimpan **25 file migrasi SQL kronologis** yang dikelola melalui `php tools/migrate.php [status|up|mark-applied]`:

- **Mei - Juni 2026 (19 file: `2026_05_14` s.d. `2026_06_03`)**: Fondasi `UserManagement`, modul `Post` & `PublicTamu`, pembatasan action privat (`CodeModule`, `CrudGenerator`, `settingsAplikasi`), `LoginLock`, scope `id_unit_kerja`, `session_idle_timeout_minutes`, `public_front_enabled`, `developer_mode_enabled`, `SampleUpload`, skema API Gateway (`api_clients`, `api_access_logs`, `ApiRegistry`, `ApiLog`), serta `DatabaseBackup`.
- **Oktober - November 2026 (6 file: `2026_10_30` s.d. `2026_11_04`)**:
  - `2026_10_30_01_create_plugin_management.sql`: Tabel `installed_plugins` serta registrasi modul & hak akses `ExportPlugin` dan `Plugin`.
  - `2026_11_03_02` s.d. `2026_11_03_05`: Skema hasil uji impor modul/bundle (`data_pilah` stored functions, tabel referensi, matriks, dan `cms_hero`).
  - `2026_11_04_01_register_plugin_inspect_action.sql`: Registrasi action `admin_inspect` untuk fitur pra-inspeksi ZIP.

---

## Kontrol Keamanan Sistem

1. **Password Hashing & Lazy Rehash (`loginout.php`)**: Menggunakan `password_hash(..., PASSWORD_DEFAULT)` dan `password_verify()`, disertai upgrade otomatis dari hash MD5 lama saat login berhasil serta kebijakan kompleksitas password.
2. **Global CSRF Protection (`lib/Security.php`, `app/main.js`, `service.php`, `export.php`)**: Header `X-CSRF-Token` divalidasi dengan `hash_equals()` di setiap request admin SPA dan ekspor.
3. **Keamanan Cookie & Sesi**: Cookie `COOKIE_KEY`, `COOKIE_UID`, dan `COOKIE_UNIT` memakai flag `httponly`, `samesite => 'Lax'`, serta `secure` saat HTTPS; idle timeout diatur dinamis melalui `SettingsHelper`.
4. **Proteksi Brute-Force & Captcha**: `LoginLock` mengunci login berulang yang gagal pada `log_login_failed`, didukung GD Captcha (`lib/Captcha.php`) atau Google reCAPTCHA.
5. **Security Headers & Proteksi Direktori**: `Security::sendHeaders()` mengatur `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, dan `Permissions-Policy`; `.htaccess` memblokir akses HTTP ke `.sql`, `.env`, `migrations/`, `tools/`, `reports/`, `lib/*.php`, dan `modules/*.php`.
6. **Keamanan Upload & Ekstraksi Plugin**: `SettingsHelper::validateFileUpload()` memeriksa ekstensi, ukuran, dan MIME `finfo_file()`, sementara `Plugin.php` menerapkan validasi *magic bytes* ZIP, anti-*Zip Slip*, *Secondary Boundary Confinement*, serta daftar hitam modul/migrasi inti sistem.

---

## API Gateway dan Portal Publik

- **Portal Publik (`index.php`, `public/routes.php`, `template/public/template.php`)**:
  - Menampilkan halaman publik (`home`, `about`, `berita`, `berita/{slug}`, `tamu`) saat `public_front_enabled = 1`; bila dinonaktifkan (`0`), pengunjung langsung diarahkan ke `login.php`.
  - Modul `Post` mendukung moderasi komentar per artikel maupun global melalui `settings`.
- **API Gateway (`api.php`, `modules/DataInteropApi/`)**:
  - Route didaftarkan di `modules/DataInteropApi/Config/routes.php` (contoh bawaan: `GET data-interop/health` dan `POST data-interop/example-inquiry`), dengan service di `modules/DataInteropApi/Services/`.
  - Endpoint dengan `auth => true` mewajibkan `Authorization: Bearer <api_key>`, dicocokkan terhadap hash `SHA-256` di `api_clients` (dikelola di modul `ApiClient`), lengkap dengan whitelist IP, whitelist route, rate limit per menit, dan audit pada `api_access_logs`.

---

## Panduan Pengembangan BaseFW

1. **Admin Private by Default**: Modul admin harus melalui `service.php`, validasi sesi, CSRF, tabel `actions`, dan `group_has_actions`. Gunakan metode `PUBLIC_*` hanya untuk akses read-only aman yang masuk allowlist `service.php`.
2. **Pola Folder Modul**: Setiap modul berada di `modules/NamaModule/` (`NamaModule.php`, `NamaModule.js`, `NamaModule.html`, `style.css`), mewarisi `class NamaModule extends Database`, dan menamai method aksi sebagai `{option}_{action}`.
3. **Standar Antarmuka Sneat Bootstrap 5**: Gunakan komponen `card`, `row g-*`, `form-label`, `form-control`, `form-select`, `btn-sm`, toast BS5, dan ikon Boxicons (`bx-*`). Hindari komponen legacy (`jarviswidget`, `box`, `fa-*`).
4. **CrudGenerator Private Default**: Generator secara bawaan menghasilkan `option: 'admin'` (`admin_list`, `admin_add`, `admin_update`, `admin_delete`, `admin_pdf`) dan otomatis mendaftarkan izin ke grup `admin`.
5. **Kemandirian Modul untuk Export/Import**: Pastikan seluruh query memakai tabel bisnis atau referensi standar yang jelas, serta letakkan helper modul di dalam folder modul atau path relatif yang dapat dipindai oleh `ExportPlugin`.
6. **Disiplin Migrasi & API**: Catat perubahan skema atau izin baru di `migrations/` secara idempoten (tanpa `DELIMITER` pada skrip `tools/migrate.php`), dan selalu gunakan PDO prepared statement.

---

## Pengujian Otomatis dan Dokumentasi Teknis

### Skrip CLI Pengujian (`tools/`)

Jalankan dari direktori root `basefw-og/`:

```bash
# Manajemen migrasi database
php tools/migrate.php status
php tools/migrate.php up

# Uji sistem plugin cerdas (runtime self-healing, single/bundle export, extra_files, stored functions)
php tools/test_smart_plugin_system.php

# Uji pratinjau inspect ZIP, toggle include/skip data, dan toleransi duplicate entry 1062
php tools/test_action_inspect.php
php tools/verify_plugin_toggle_data.php

# Uji DataTables fase 1-3, E2E HTTP, regresi CrudGenerator, dan audit fungsional 60 item
php tools/test_datatables_fase1.php
php tools/test_datatables_fase2.php
php tools/test_datatables_fase3.php
php tools/test_http_e2e.php
php tools/regression-crudgenerator.php
php tools/comprehensive_functional_audit.php
```

### Referensi Dokumentasi di `docs/`

- `docs/ARSITEKTUR_EXPORT_IMPORT_MODULE.md`: Spesifikasi arsitektur sistem Export & Import Plugin (`plugin.json`, security gateway, SQL engine, dan runtime self-healing).
- `docs/LAPORAN_PROGRESS_HARIAN_2026-11-06.pdf` & `docs/RINGKASAN_ARSITEKTUR_DAN_TEKNOLOGI.pdf`: Laporan teknis harian dan ringkasan arsitektur.
- `docs/troubleshooting/PENJELASAN_ERROR_BROWSER.md` & `docs/troubleshooting/RESUME_TROUBLESHOOTING.md`: Panduan pemecahan masalah MySQL 8/MariaDB dan `SettingsHelper`.
