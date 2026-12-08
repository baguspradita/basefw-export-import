# Penjelasan Teknis: Fatal Error Saat Membuka Project di Browser

Dokumen ini menjelaskan secara rinci penyebab teknis, alur eksekusi, serta solusi dari error yang muncul saat pertama kali mengakses aplikasi **BaseFW** melalui browser.

---

## 1. Pesan Error yang Muncul

```text
Fatal error: Uncaught Error: Call to undefined method SettingsHelper::isPublicFrontEnabled() 
in C:\xampp\htdocs\magang5\basefw-og\index.php:9 
Stack trace: #0 {main} thrown in C:\xampp\htdocs\magang5\basefw-og\index.php on line 9
```

---

## 2. Alur Eksekusi Program (Execution Flow)

Saat URL `http://localhost/magang5/basefw-og/` diakses di browser, alur pemrosesan skrip PHP berjalan sebagai berikut:

```mermaid
flowchart TD
    A["Browser Request: http://localhost/.../"] --> B["Web Server memanggil index.php"]
    B --> C["index.php: require_once 'lib/SettingsHelper.php'"]
    C --> D["index.php: Baris 9 memanggil SettingsHelper::isPublicFrontEnabled()"]
    D --> E{"Apakah method isPublicFrontEnabled() ada?"}
    E -- Tidak --> F["FATAL ERROR: Call to undefined method<br/>(Eksekusi PHP Terhenti Seketika)"]
    E -- Ada --> G["Evaluasi nilai: Apakah halaman publik aktif?"]
    G -- Ya --> H["Tampilkan Halaman Depan Publik (template.php)"]
    G -- Tidak --> I["Redirect ke Halaman Login (login.php)"]
```

---

## 3. Akar Masalah (Root Cause)

### A. Definisi Fungsi yang Tertinggal (*Missing Method*)
Pada file [`index.php` baris 9](file:///C:/xampp/htdocs/magang5/basefw-og/index.php#L9), kode program memanggil:
```php
if (!SettingsHelper::isPublicFrontEnabled()) {
    require dirname(__FILE__) . '/login.php';
    exit();
}
```
Maksud kode ini adalah memeriksa pengaturan apakah situs publik diaktifkan atau langsung dilempar ke login admin.

Namun, di dalam file [`lib/SettingsHelper.php`](file:///C:/xampp/htdocs/magang5/basefw-og/lib/SettingsHelper.php), method `isPublicFrontEnabled()` **belum pernah didefinisikan**. Di PHP, memanggil static method yang tidak terdaftar akan memicu tingkat kesalahan fatal (**`Fatal Error`**), bukan sekadar warning. Akibatnya, server langsung berhenti dan memunculkan error stack trace ke layar.

### B. Konteks Riwayat Pengembangan (*Git History*)
Berdasarkan riwayat commit sebelumnya (`cb8ae5b`):
1. Pengembang menambahkan fitur pengaturan landing page publik dan mendaftarkan nilai default-nya (`public_front_enabled = '1'`) ke tabel database `settings`.
2. Pengembang menambahkan pengecekan kondisi di `index.php`.
3. **Kelalaian:** Pengembang lupa menambahkan definisi fungsi `isPublicFrontEnabled()` ke dalam class [`SettingsHelper`](file:///C:/xampp/htdocs/magang5/basefw-og/lib/SettingsHelper.php).
4. Masalah yang sama juga terjadi pada fungsi `SettingsHelper::isDeveloperModeEnabled()` dan `$os->isDeveloperModule()`.

---

## 4. Solusi & Implementasi Perbaikan

Method helper yang hilang telah ditambahkan ke dalam file [`lib/SettingsHelper.php`](file:///C:/xampp/htdocs/magang5/basefw-og/lib/SettingsHelper.php):

```php
/**
 * Memeriksa apakah halaman publik depan (landing page) aktif.
 * Default: true ('1')
 *
 * @return bool
 */
public static function isPublicFrontEnabled()
{
    $val = self::get('public_front_enabled', '1');
    return in_array((string)$val, array('1', 'true', 'on', 'yes'), true);
}
```

### Cara Kerja Solusi:
1. `self::get('public_front_enabled', '1')` membaca nilai konfigurasi dari tabel `settings` di database, dengan nilai cadangan (*fallback*) `'1'` jika database belum siap.
2. Fungsi `in_array(...)` memvalidasi apakah nilainya merepresentasikan status aktif (`'1'`, `'true'`, `'on'`, atau `'yes'`).
3. Mengembalikan nilai boolean `true` atau `false` secara aman.

---

## 5. Hasil Akhir

Setelah perbaikan diterapkan:
* Pemanggilan `SettingsHelper::isPublicFrontEnabled()` di [`index.php`](file:///C:/xampp/htdocs/magang5/basefw-og/index.php) berhasil dieksekusi tanpa error.
* Nilai yang dikembalikan adalah `true`.
* Halaman utama publik aplikasi langsung dapat dimuat dan tampil sempurna di browser.
