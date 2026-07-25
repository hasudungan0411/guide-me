# GuideMe: Navigasi Cerdas Dengan AI

Aplikasi web informasi pariwisata Kota Batam yang menyajikan data destinasi wisata secara terstruktur, interaktif, dan menarik. GuideMe dikembangkan sebagai kontribusi Politeknik Negeri Batam untuk mendukung pemulihan dan pertumbuhan sektor pariwisata Kota Batam.

## Deskripsi Umum

Sebagian besar informasi destinasi wisata di Kota Batam masih tersebar di berbagai platform (media sosial, blog pribadi, situs perjalanan) yang tidak selalu akurat, lengkap, dan terkini, sehingga wisatawan kesulitan merencanakan perjalanan secara optimal. GuideMe hadir sebagai platform digital dua arah yang mengumpulkan informasi wisata Batam dalam satu tempat, dilengkapi dengan:

- Pencarian destinasi wisata terdekat
- Peta rute perjalanan
- Galeri gambar destinasi
- Blog wisata
- Chatbot berbasis AI (OpenAI) untuk informasi real-time
- Ulasan/rating destinasi dari pengguna
- Sistem rekomendasi destinasi (Top-K untuk pengguna baru & Collaborative Filtering untuk rekomendasi personal)

## Tech Stack

**Backend**
- PHP 8.1+ dengan Laravel Framework 10.x
- MySQL (database)
- Laravel Sanctum — autentikasi API
- Laravel Socialite — login sosial media
- OpenAI PHP Client/Laravel — integrasi chatbot AI
- Midtrans PHP — payment gateway
- Intervention Image — pengolahan gambar
- Barryvdh Laravel DomPDF — generate dokumen PDF

**Frontend**
- Vite — build tool
- Tailwind CSS + Bootstrap 5 — styling
- Alpine.js — interaktivitas ringan
- Axios — HTTP request

## Installation & Setup Guide

### Prasyarat
- PHP >= 8.1
- Composer
- Node.js & npm
- MySQL

### Langkah instalasi

1. **Clone repository**
   ```bash
   git clone https://github.com/hasudungan0411/guide-me.git
   cd guide-me
   ```

2. **Install dependency PHP**
   ```bash
   composer install
   ```

3. **Install dependency JavaScript**
   ```bash
   npm install
   ```

4. **Konfigurasi environment**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
   Lalu sesuaikan variabel berikut di file `.env`:
   - `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` — koneksi MySQL
   - `OPENAI_API_KEY` — untuk fitur chatbot AI
   - Kredensial Midtrans — untuk fitur pembayaran

5. **Buat database & jalankan migrasi**
   ```bash
   php artisan migrate --seed
   ```

6. **Jalankan aplikasi**

   Buka dua terminal secara bersamaan:
   ```bash
   php artisan serve
   ```
   ```bash
   npm run dev
   ```

7. Akses aplikasi melalui `http://localhost:8000`

## Kontributor / Pengembang Project

**Manajer Proyek**
- Dwi Amalia Purnamasari, S.T., M.Cs.

**Ketua Tim**
- Rian Hasudungan Tambunan (3312311127)

**Anggota Tim**
- Rendy Wahyu Pratama (3312311006)
- Jeremiah Nelwan Sumampouw (3312301071) (NagaSoil)
- Naufal Bagas Prasetyo (3312301063)

Dikembangkan oleh Program Studi D3 Teknik Informatika, Jurusan Teknik Informatika, Politeknik Negeri Batam — 2025.

URL/link video Demo 

https://www.youtube.com/watch?v=fKswFMFShVA
