# Resume Troubleshooting: Import Database & Fatal Error BaseFW

Dokumen ini merangkum analisis teknis mengenai kendala yang terjadi saat melakukan import database di phpMyAdmin dan saat pertama kali menjalankan project **BaseFW** di browser, beserta perbaikan yang telah diterapkan.

---

## 1. Kendala Import Database di phpMyAdmin

### Gejala Error
```text
Unrecognized statement type. (near "DEFAULT" at position 169)
SQL query:
CREATE DATABASE /*!32312 IF NOT EXISTS*/ `basefw` /*!40100 DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci */ /*!80016 DEFAULT ENCRYPTION='N' */;
```

### Penyebab Teknis
1. **Inkompatibilitas Server Database (MySQL 8.0 vs MariaDB XAMPP):**
   - File dump `basefw.sql` di-generate menggunakan `mysqldump` dari **MySQL versi 8.0.30**.
   - XAMPP secara default menggunakan **MariaDB** sebagai server database. MariaDB adalah *fork* dari MySQL yang tidak mengadopsi seluruh fitur atau sintaks spesifik MySQL 8.
2. **Klausa `DEFAULT ENCRYPTION='N'`:**
   - Sintaks `/*!80016 DEFAULT ENCRYPTION='N' */` adalah fitur enkripsi skema database yang baru diperkenalkan di MySQL 8.0.16.
   - Parser phpMyAdmin / MariaDB tidak mengenali sintaks `DEFAULT ENCRYPTION` di dalam perintah `CREATE DATABASE`, sehingga proses import langsung dibatalkan di baris pertama.
3. **Collation `utf8mb4_0900_ai_ci`:**
   - MySQL 8 menggunakan collation bawaan berbasis Unicode 9.0 (`utf8mb4_0900_ai_ci`).
   - MariaDB tidak mendukung collation ini (akan memicu error `#1273 - Unknown collation` jika enkripsi dilewati). MariaDB menggunakan collation standar `utf8mb4_general_ci` atau `utf8mb4_unicode_ci`.
4. **Nama Database Terkunci (*Hardcoded*):**
   - Baris `CREATE DATABASE `basefw`` dan `USE `basefw`` memaksa server menggunakan nama `basefw`, bertentangan dengan nama database yang dituju oleh pengguna (`basefw-og`).

### Tindakan Perbaikan
- Menghapus klausa `/*!80016 DEFAULT ENCRYPTION='N' */`.
- Mengganti seluruh collation `utf8mb4_0900_ai_ci` menjadi `utf8mb4_general_ci`.
- Mengubah target database menjadi `` `basefw-og` `` pada [`basefw.sql`](file:///C:/xampp/htdocs/magang5/basefw-og/basefw.sql).
- Menyesuaikan konfigurasi koneksi di [`lib/server/config.localhost.php`](file:///C:/xampp/htdocs/magang5/basefw-og/lib/server/config.localhost.php) (`DB_FW_NAME = 'basefw-og'`).

---

## 2. Kendala Fatal Error Saat Membuka Project di Browser

### Gejala Error
```text
Fatal error: Uncaught Error: Call to undefined method SettingsHelper::isPublicFrontEnabled() 
in C:\xampp\htdocs\magang5\basefw-og\index.php:9
```

### Penyebab Teknis
1. **Implementasi Method Tertinggal (*Missing Method Implementation*):**
   - Pada pembaruan kode sebelumnya, baris berikut ditambahkan pada `index.php`:
     ```php
     if (!SettingsHelper::isPublicFrontEnabled()) {
         require_once('login.php');
         exit;
     }
     ```
   - Pengaturan `public_front_enabled` sudah ada di database tabel `settings` (default `'1'`), namun fungsi `SettingsHelper::isPublicFrontEnabled()` **belum pernah dibuat** di file [`lib/SettingsHelper.php`](file:///C:/xampp/htdocs/magang5/basefw-og/lib/SettingsHelper.php).
2. **Potensi Error Serupa (*Latent Bugs*):**
   - Ditemukan pemanggilan method `SettingsHelper::isDeveloperModeEnabled()` di `service.php:106` dan `modules/UserOtoritas/UserOtoritas.php:61` yang juga belum diimplementasikan di `SettingsHelper.php`.
   - Ditemukan pemanggilan `$os->isDeveloperModule($mod)` di `service.php:106` yang belum didefinisikan di [`lib/server/class.os.php`](file:///C:/xampp/htdocs/magang5/basefw-og/lib/server/class.os.php).

### Tindakan Perbaikan
1. **[`lib/SettingsHelper.php`](file:///C:/xampp/htdocs/magang5/basefw-og/lib/SettingsHelper.php):**
   - Menambahkan method static `isPublicFrontEnabled()` dengan fallback default `'1'`.
   - Menambahkan method static `isDeveloperModeEnabled()` dengan fallback default `'1'`.
2. **[`lib/server/class.os.php`](file:///C:/xampp/htdocs/magang5/basefw-og/lib/server/class.os.php):**
   - Menambahkan method `isDeveloperModule($module)` yang mengecek apakah menu modul mengandung path `Developer/`. Query menggunakan parameter terpisah untuk memastikan kompatibilitas penuh dengan mode native PDO prepared statement.

---

## 3. Matriks Status File yang Dimodifikasi

| File | Status | Keterangan Perubahan |
|---|---|---|
| [`basefw.sql`](file:///C:/xampp/htdocs/magang5/basefw-og/basefw.sql) | Selesai | Hapus enkripsi MySQL 8, ubah collation ke `utf8mb4_general_ci`, sesuaikan nama database ke `basefw-og`. |
| [`lib/server/config.localhost.php`](file:///C:/xampp/htdocs/magang5/basefw-og/lib/server/config.localhost.php) | Selesai | Update `DB_FW_NAME` menjadi `'basefw-og'`. |
| [`lib/SettingsHelper.php`](file:///C:/xampp/htdocs/magang5/basefw-og/lib/SettingsHelper.php) | Selesai | Tambah method `isPublicFrontEnabled()` dan `isDeveloperModeEnabled()`. |
| [`lib/server/class.os.php`](file:///C:/xampp/htdocs/magang5/basefw-og/lib/server/class.os.php) | Selesai | Tambah method `isDeveloperModule($module)`. |
