# Laporan Arsitektur Teknis: Sistem Export dan Import Module BaseFW

Dokumen ini menyajikan laporan arsitektur teknis dari subsistem **Export Plugin** ([`ExportPlugin`](file:///C:/xampp/htdocs/magang5/basefw-stunting/modules/ExportPlugin)) dan **Import Plugin** ([`Plugin`](file:///C:/xampp/htdocs/magang5/basefw-og/modules/Plugin)) pada framework BaseFW (PHP native & MySQL).

---

## 1. Arsitektur Tingkat Tinggi (High-Level Architecture)

Sistem mengadopsi pola **Self-Contained Plugin Architecture** yang memungkinkan modul atau kelompok modul (bundle) diekstraksi dari satu instance BaseFW (`basefw-stunting`) dan diinjeksikan secara nir-konflik ke instance BaseFW lain (`basefw-og`) tanpa intervensi manual terhadap struktur file maupun database.

```mermaid
flowchart TB
    subgraph INSTANCE_SUMBER["BaseFW Instance Sumber (basefw-stunting)"]
        direction TB
        EXP_UI["Frontend UI (Sneat/BS5/JS)"]
        EXP_CTRL["Controller ExportPlugin.php"]
        SCANNER["Static Dependency & AST Scanner"]
        DB_INTRO["DB Introspection (DDL & DML)"]
        ZIP_PACK["ZipArchive Packager"]

        EXP_UI -->|"Request Export (Single/Bundle)"| EXP_CTRL
        EXP_CTRL --> SCANNER
        EXP_CTRL --> DB_INTRO
        SCANNER -->|"Daftar File & Tabel"| ZIP_PACK
        DB_INTRO -->|"install.sql / uninstall.sql"| ZIP_PACK
        EXP_CTRL -->|"plugin.json Manifes"| ZIP_PACK
    end

    ZIP_PACK ==>|"Transit (.zip archive)"| PKG[("Arsip Plugin (.zip)\n• plugin.json\n• install.sql / uninstall.sql\n• modules/\n• extra_files/")]

    PKG ==>|"Upload via Dropzone"| IMP_UI

    subgraph INSTANCE_SASARAN["BaseFW Instance Sasaran (basefw-og)"]
        direction TB
        IMP_UI["Frontend UI (Dropzone/Sneat/BS5)"]
        IMP_CTRL["Controller Plugin.php"]
        SEC_GATE["Security & Path Traversal Gateway"]
        INSPECT["Pre-Inspection Engine (admin_inspect)"]
        FS_PROV["Filesystem Provisioner"]
        SQL_ENG["Smart SQL Migration Engine"]
        REG_ENG["Authorization & Menu Registry"]
        HEAL_ENG["Runtime Self-Healing (service.php)"]

        IMP_UI -->|"Upload & In-Memory Inspect"| INSPECT
        INSPECT -->|"Render Preview Card"| IMP_UI
        IMP_UI -->|"Execute Install (Options: Data, Overwrite)"| IMP_CTRL
        IMP_CTRL --> SEC_GATE
        SEC_GATE --> FS_PROV
        IMP_CTRL --> SQL_ENG
        IMP_CTRL --> REG_ENG
        REG_ENG --> HEAL_ENG
    end
```

---

## 2. Pola Desain Utama (Design Patterns)

1. **Self-Contained Portable Archive**:
   Setiap berkas plugin mengemas kode aplikasi, library eksternal di luar modul, skema basis data, dan data awal dalam satu arsip mandiri.
2. **Declarative Manifest Specification**:
   Berkas `plugin.json` bertindak sebagai *single source of truth* untuk seluruh metadata paket (nama, tipe, daftar modul, keluarga tabel, dan daftar direktori wajib).
3. **Idempotent Data Migration**:
   Seluruh migrasi DML menggunakan kueri `INSERT IGNORE INTO` atau penanganan tabrakan primary key terisolasi, memastikan proses instalasi dapat diulang tanpa risiko *integrity constraint violation*.
4. **Dynamic Runtime Self-Healing**:
   Arsitektur BaseFW mengidentifikasi pemanggilan aksi controller (`admin_*`) yang belum terdaftar di tabel `actions` secara *real-time* saat request masuk dan mendaftarkannya secara otomatis bagi role `admin`.

---

## 3. Arsitektur Komponen Ekspor (`ExportPlugin`)

```mermaid
flowchart LR
    A["Input: Modul / Menu Group"] --> B["Static Dependency Scanner"]
    B --> C["Table Family & Dependency Extractor"]
    C --> D["Database Introspection (DDL & Stored Routines)"]
    D --> E["Batch Data Dumper (Chunked SELECT -> INSERT IGNORE)"]
    E --> F["Packager (ZipArchive)"]
    F --> G["Output: Standalone .zip Package"]
```

### A. Static Dependency Scanner
* **Kode Sumber**: [`ExportPlugin.php:scanExternalDependencies()`](file:///C:/xampp/htdocs/magang5/basefw-stunting/modules/ExportPlugin/ExportPlugin.php)
* **Fungsi**: Memindai file-file PHP modul secara rekursif menggunakan tokenizer dan ekspresi reguler untuk menemukan pernyataan `require_once`, `require`, `include_once`, dan `include` yang mengarah ke luar folder modul (misal: `tools/stunting/*`).
* **Hasil**: Berkas eksternal dipetakan dan dikemas ke dalam subdirektori `extra_files/` di dalam ZIP dengan path relatif terhadap root aplikasi.

### B. Table Family & Routine Extractor
* **Kode Sumber**: [`ExportPlugin.php:scanDetectedTables()`](file:///C:/xampp/htdocs/magang5/basefw-stunting/modules/ExportPlugin/ExportPlugin.php)
* **Fungsi**:
  1. **Regex SQL Scan**: Memindai string query `FROM`, `JOIN`, `INTO`, `UPDATE` dalam kode modul.
  2. **Table Family Auto-Inclusion**: Jika tabel turunan terdeteksi (seperti `data_pilah`), scanner secara otomatis menyertakan seluruh keluarga matriks terkait (`data_pilah_baris`, `data_pilah_kolom`, `data_pilah_cell`, `data_pilah_verifikasi`, `ref_*`, `stunting_*`).
  3. **Core Framework Exclusion**: Mengecualikan tabel inti aplikasi (`modules`, `actions`, `groups`, `group_has_*`, `sessions`) dari daftar tabel bisnis agar tidak merusak integritas sistem sasaran.
  4. **Stored Function Scanner**: Mendeteksi pemanggilan fungsi MySQL (seperti `genQueryDataPilah`, `getCellValue`) via `information_schema.routines` dan mengekstrak DDL lengkapnya (`CREATE FUNCTION`) dengan pembersihan klausa `DEFINER`.

### C. DML Idempotent Data Dumper
* **Kode Sumber**: [`ExportPlugin.php:dumpTableData()`](file:///C:/xampp/htdocs/magang5/basefw-stunting/modules/ExportPlugin/ExportPlugin.php)
* **Fungsi**:
  - Mengekstrak baris data dengan mekanisme chunking (buffer 500 baris per batch).
  - Menghasilkan statement `INSERT IGNORE INTO \`$table\` (...) VALUES (...);`.
  - Jika tabel sistem (seperti `actions`) perlu diekspor, sistem membatasi kueri hanya untuk baris milik modul terkait: `WHERE module_id IN (...)`.

---

## 4. Arsitektur Komponen Impor (`Plugin`)

```mermaid
flowchart TD
    Z["Arsip .zip Masuk"] --> S1["1. Security & Integrity Check (MIME & Path Screening)"]
    S1 --> S2["2. In-Memory Pre-Inspection (admin_inspect)"]
    S2 --> S3["3. User Configuration Gate (Data Toggle, Overwrite)"]
    S3 --> S4["4. Secondary Confinement Extraction (modules/ & extra_files/)"]
    S4 --> S5["5. Smart Multi-Delimiter SQL Execution"]
    S5 --> S6{"Toggle Data Aktif?"}
    S6 -->|"Ya (include_data = 1)"| S7["Eksekusi INSERT IGNORE & Toleransi Error 1062"]
    S6 -->|"Tidak (include_data = 0)"| S8["Skip DML + emptyBusinessTables() (ref_* Dilindungi)"]
    S7 --> S9["6. Authorization & Menu Registry"]
    S8 --> S9
    S9 --> S10["7. Runtime Self-Healing Synchronization"]
```

### A. Pre-Inspection Engine (`admin_inspect`)
* **Kode Sumber**: [`Plugin.php:admin_inspect()`](file:///C:/xampp/htdocs/magang5/basefw-og/modules/Plugin/Plugin.php#L764)
* **Mekanisme**: Membuka ZIP secara *in-memory* tanpa mengekstrak ke filesystem. Membaca `plugin.json`, memeriksa ketersediaan modul, menghitung baris DML di dalam `install.sql`, dan mengembalikan JSON preview kepada antarmuka pengguna sebelum proses eksekusi dimulai.

### B. Security & Secondary Boundary Confinement
* **Mitigasi Zip Slip**:
  ```php
  $normalizedTarget = realpath($targetDir);
  $normalizedFile = realpath($extractedFile);
  if (strpos($normalizedFile, $normalizedTarget) !== 0) {
      throw new Exception("Security Violation: Zip Slip Path Traversal Detected");
  }
  ```
* **Proteksi Modul Inti**: Menolak instalasi jika nama modul bertabrakan dengan daftar hitam modul core framework (seperti `auth`, `user`, `role`, `setting`).

### C. Smart SQL Migration Engine
* **Kode Sumber**: [`Plugin.php:executeSqlScript()`](file:///C:/xampp/htdocs/magang5/basefw-og/modules/Plugin/Plugin.php#L619)
* **Penanganan Multi-Delimiter**: Mampu memisahkan statement berbasis `DELIMITER $$` untuk stored procedures/functions dan delimiter biasa `;`.
* **Graceful Collision Handling (Anti-Crash Error 1062)**:
  Jika sebuah statement DML mengalami tabrakan kunci unik (`SQLSTATE[23000]: 1062 Duplicate entry`), engine menangkap exception secara lokal, mencatat peringatan ke log sistem, dan melanjutkan statement berikutnya tanpa melakukan rollback terhadap seluruh transaksi instalasi.
* **Isolasi Pembersihan Bisnis vs Master Data (`emptyBusinessTables`)**:
  Jika pengguna mematikan toggle data (`include_data = 0`), engine menjalankan `TRUNCATE TABLE` atau `DELETE FROM` hanya pada tabel bisnis spesifik modul, sementara seluruh tabel master referensi dengan awalan `ref_*` dan `reff_*` dilindungi secara absolut.

### D. Runtime Self-Healing Engine
* **Kode Sumber**: [`service.php`](file:///C:/xampp/htdocs/magang5/basefw-og/service.php#L120)
* **Mekanisme**: Ketika sebuah modul baru dipanggil melalui URL `service.php?module=X&action=Y`, sistem memeriksa apakah action `Y` sudah terdaftar di tabel `actions`. Jika belum dan pengguna memiliki role `admin`, sistem secara otomatis menyisipkan action tersebut ke tabel `actions` dan mengaitkannya ke `group_has_actions`.

---

## 5. Struktur Kontrak Manifes (`plugin.json`)

Berkas manifes `plugin.json` menjadi jembatan kontrak data antara subsistem ekspor dan impor:

```json
{
  "plugin_id": "bundle-stunting",
  "name": "Bundle Stunting",
  "version": "1.0.0",
  "type": "bundle",
  "created_at": "2026-11-04 15:30:00",
  "has_data": true,
  "data_rows_count": 8389,
  "target_menu": "035;Stunting/",
  "modules": [
    {
      "id": "DataPilah",
      "name": "Data Pilah",
      "menu": "035;Stunting/DataPilah"
    },
    {
      "id": "StuntingPublikasi",
      "name": "Publikasi Stunting",
      "menu": "035;Stunting/StuntingPublikasi"
    }
  ],
  "tables": [
    "data_pilah",
    "data_pilah_baris",
    "data_pilah_kolom",
    "data_pilah_cell",
    "stunting_determinan",
    "stunting_kalurahan_tahun",
    "ref_kalurahan",
    "ref_kapanewon"
  ],
  "extra_files": [
    "tools/stunting/StuntingPilahPublisher.php",
    "tools/stunting/StuntingDataset.php"
  ]
}
```

---

## 6. Matriks Karakteristik & Ketahanan Sistem

| Karakteristik | Implementasi Teknis | Keuntungan Operasional |
|---|---|---|
| **Portabilitas Zero-Dependency** | Menggunakan native PHP `ZipArchive` & `PDO` | Tidak membutuhkan `mysqldump`, `7zip`, atau binary server eksternal. |
| **Idempotensi Total** | Query `INSERT IGNORE INTO` + Error 1062 Catch | Impor ulang paket yang sama tidak akan merusak data atau mengalami kegagalan proses. |
| **Pemisahan Data & Struktur** | Switch UI + filter AST regex + `emptyBusinessTables()` | Fleksibilitas deploy untuk production (struktur kosong) maupun staging (replikasi data penuh). |
| **Integritas Master Wilayah** | Whitelist proteksi `ref_*` dan `reff_*` | Data master wilayah, tahun, dan instansi tidak akan pernah terhapus saat modul direset. |
| **Mitigasi Eksploitasi Arsip** | Normalisasi canonical path `realpath()` | Kebal terhadap serangan injeksi *Zip Slip* dan *Directory Traversal*. |
| **Toleransi Rutin Basis Data** | Strip `DEFINER` & parsing `DELIMITER $$` | Stored functions dapat berjalan di host MySQL mana pun tanpa kendala hak akses *SUPER/DEFINER*. |

---

## 7. Referensi Dokumen & Berkas Terkait

1. **Dokumen Ringkas Eksekutif (PDF)**: [`PENJELASAN_TEKNIS_EXPORT_IMPORT.pdf`](file:///C:/xampp/htdocs/magang5/PENJELASAN_TEKNIS_EXPORT_IMPORT.pdf) (Tepat 3 Halaman).
2. **Dokumen Laporan Lengkap (PDF)**: [`LAPORAN_PROGRESS_DAN_PANDUAN_EXPORT_IMPORT_2026-11-04.pdf`](file:///C:/xampp/htdocs/magang5/LAPORAN_PROGRESS_DAN_PANDUAN_EXPORT_IMPORT_2026-11-04.pdf) (7 Halaman).
3. **Controller Modul Ekspor**: [`ExportPlugin.php`](file:///C:/xampp/htdocs/magang5/basefw-stunting/modules/ExportPlugin/ExportPlugin.php)
4. **Controller Modul Impor**: [`Plugin.php`](file:///C:/xampp/htdocs/magang5/basefw-og/modules/Plugin/Plugin.php)
5. **Runtime Dispatcher & Self-Healing**: [`service.php`](file:///C:/xampp/htdocs/magang5/basefw-og/service.php)
