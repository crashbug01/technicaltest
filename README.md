<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

# Aplikasi Pemesanan dan Persetujuan Kendaraan Operasional

Aplikasi web untuk mengelola pemakaian kendaraan operasional perusahaan. Admin mencatat pemesanan beserta kendaraan dan pengemudinya, lalu pengajuan tersebut diperiksa oleh dua approver secara berurutan sebelum dinyatakan disetujui. Seluruh status dapat dipantau dari dashboard dan diunduh sebagai laporan Excel.

## Daftar Isi

- [Fitur](#fitur)
- [Teknologi](#teknologi)
- [Kemampuan yang Diterapkan](#kemampuan-yang-diterapkan)
- [Instalasi](#instalasi)
- [Akun Demo](#akun-demo)
- [Cara Penggunaan](#cara-penggunaan)
- [Struktur Data](#struktur-data)
- [Struktur Proyek](#struktur-proyek)
- [Batasan Saat Ini](#batasan-saat-ini)

## Fitur

**Persetujuan bertingkat**
- Setiap pemesanan memiliki dua approver yang berbeda, dipilih oleh admin.
- Approver 2 baru dapat bertindak setelah Approver 1 menyetujui.
- Penolakan di tahap mana pun langsung mengakhiri pengajuan.
- Persetujuan dapat dibatalkan selama tahap berikutnya belum berubah.

**Pengelolaan data (admin)**
- Kendaraan: jenis angkutan orang atau barang, status milik sendiri atau sewa, nomor plat, dan konsumsi BBM.
- Pengemudi: nama, nomor telepon, dan jumlah penugasan.
- Akun approver: tambah, ubah, nonaktifkan, dan aktifkan kembali.
- Pemesanan: buat pengajuan baru dan hapus pengajuan yang masih `pending`.

**Pemantauan dan laporan**
- Dashboard admin dengan grafik jumlah pemesanan per status.
- Dashboard approver berisi antrean yang menunggu keputusan dan grafik status.
- Ekspor Excel untuk seluruh data, atau data tahun berjalan lengkap dengan kolom bulan.
- Pencarian, pengurutan, dan paginasi pada daftar data.

**Keamanan dan integritas data**
- Hak akses dipisahkan antara admin dan approver melalui middleware.
- Proses setuju, tolak, dan batal berjalan dalam transaksi database dengan penguncian baris, sehingga klik ganda tidak menghasilkan data ganda.
- Kendaraan dan pengemudi yang memiliki riwayat pemesanan tidak dapat dihapus.
- Akun approver dinonaktifkan dengan soft delete agar riwayat tetap utuh.
- Parameter pengurutan pada daftar data divalidasi sebelum dipakai dalam query.

## Teknologi

| Bagian | Teknologi |
| :--- | :--- |
| Bahasa | PHP 8.3+, JavaScript |
| Framework | Laravel 13 |
| Database | MySQL 8.0+ |
| ORM | Eloquent |
| Tampilan | Blade, AdminLTE, Bootstrap 5, Bootstrap Icons |
| Grafik | Chart.js |
| Laporan | Laravel Excel (`maatwebsite/excel`) |
| Dependensi | Composer |

## Kemampuan yang Diterapkan

- **Pengembangan backend:** arsitektur MVC, resource routing, validasi request, dan pesan kesalahan berbahasa Indonesia.
- **Pemodelan database:** migration, seeder, relasi antartabel, foreign key, dan soft delete.
- **Logika bisnis:** alur status berjenjang dengan aturan transisi per peran.
- **Konsistensi data:** `DB::transaction` dan `lockForUpdate`.
- **Autentikasi dan otorisasi:** login berbasis session dan middleware peran.
- **Optimasi query:** eager loading, `withCount`, dan paginasi.
- **Antarmuka dan pelaporan:** integrasi template admin, visualisasi data, dan ekspor spreadsheet.

## Instalasi

### Prasyarat

- PHP 8.3 atau lebih baru
- Composer
- MySQL 8.0 atau lebih baru
- Koneksi internet, karena sebagian aset tampilan dimuat dari CDN

### Langkah

1. Unduh proyek dan pasang dependensi.

```bash
git clone https://github.com/crashbug01/technicaltest.git
cd technicaltest
composer install
```

2. Salin file konfigurasi (pada Command Prompt Windows, gunakan `copy` sebagai pengganti `cp`), lalu buat application key.

```bash
cp .env.example .env
php artisan key:generate
```

3. Buat database kosong bernama `technicaltest`, kemudian sesuaikan bagian berikut di `.env`. Nilai bawaan pada `.env.example` adalah SQLite, sedangkan dashboard admin memakai fungsi khusus MySQL.

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=technicaltest
DB_USERNAME=root
DB_PASSWORD=your_password
```

4. Buat tabel beserta data awal.

```bash
php artisan migrate --seed
```

5. Jalankan aplikasi, lalu buka `http://localhost:8000`.

```bash
php artisan serve
```

## Akun Demo

Akun berikut dibuat oleh seeder dan hanya ditujukan untuk lingkungan lokal.

| Nama | Email | Password | Peran |
| :--- | :--- | :--- | :--- |
| Admin Nickel | `admin@nikel.com` | `password` | Admin |
| Manager Operasional | `approver1@nikel.com` | `password` | Approver (tahap 1) |
| General Manager | `approver2@nikel.com` | `password` | Approver (tahap 2) |

Seeder juga menyediakan 10 kendaraan, 10 pengemudi, dan 10 pemesanan berstatus `pending`.

## Cara Penggunaan

### Alur status

```mermaid
stateDiagram-v2
    [*] --> pending: Admin membuat pemesanan
    pending --> approved_lvl_1: Approver 1 setuju
    pending --> rejected: Approver 1 tolak
    approved_lvl_1 --> approved_final: Approver 2 setuju
    approved_lvl_1 --> rejected: Approver 2 tolak
    approved_lvl_1 --> pending: Approver 1 batal
    approved_final --> approved_lvl_1: Approver 2 batal
```

### Mencoba alur lengkap

1. Masuk sebagai **admin**, buka menu pemesanan, lalu buat pengajuan baru. Pilih kendaraan, pengemudi, Approver 1, Approver 2, serta tanggal mulai dan selesai.
2. Keluar, lalu masuk sebagai **Approver 1**. Setujui atau tolak pengajuan tersebut.
3. Masuk sebagai **Approver 2** untuk memberikan keputusan akhir.
4. Kembali ke akun **admin** untuk melihat perubahan status di dashboard dan mengunduh laporan Excel.

## Struktur Data

| Tabel | Isi |
| :--- | :--- |
| `users` | Akun admin dan approver |
| `vehicles` | Data kendaraan |
| `drivers` | Data pengemudi |
| `bookings` | Pemesanan, approver yang ditunjuk, jadwal, dan status |
| `approvals` | Catatan keputusan per tahap |

## Struktur Proyek

```text
app/
  Exports/            Laporan Excel
  Http/Controllers/   Logika pemesanan, dashboard, dan data master
  Http/Middleware/    Pembatasan akses berdasarkan peran
  Models/             Model dan relasi Eloquent
database/
  migrations/         Struktur tabel
  seeders/            Data awal
resources/views/      Halaman admin, approver, dan login
routes/web.php        Daftar route
```

## Batasan Saat Ini

- Belum ada pengecekan bentrok jadwal untuk kendaraan atau pengemudi.
- Catatan persetujuan yang dibatalkan akan dihapus, sehingga belum menjadi jejak audit penuh.
- Belum tersedia pengujian otomatis untuk alur persetujuan.
