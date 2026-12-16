# SlideQuest

Website tempat mahasiswa mengunggah slide kuliah (.pptx), AI membuat soalnya,
lalu soal itu dimainkan dalam game di browser. Penjelasan lengkap ada di
[docs/DETAILS.md](docs/DETAILS.md).

## Yang perlu diinstall

- PHP 8.2+ dengan ekstensi `zip`, `pdo_sqlite`, `dom` dan `fileinfo`
  (di XAMPP, `zip` mati secara bawaan: hapus `;` di depan `extension=zip` di `C:\xampp\php\php.ini`)
- [Composer](https://getcomposer.org)
- [Godot 4.8](https://godotengine.org) (versi standard, bukan .NET), beserta export templates-nya
  (Godot: Editor > Manage Export Templates > Download and Install). Hanya untuk build game.
- API key Gemini, gratis dari https://aistudio.google.com/apikey

## Setup (sekali saja)

```
cd backend
composer install
copy .env.example .env
php artisan key:generate
type nul > database\database.sqlite
php artisan migrate --seed
```

Buka `backend\.env` dan isi API key-nya:

```
GEMINI_API_KEY=key-kamu
```

Build game versi web (dari folder project, bukan `backend`). Kalau Godot tidak ada
di `C:\Godot`, isi dulu `set GODOT=lokasi\Godot_v4.8-stable_win64_console.exe`.

```
tools\export_web.cmd
```

## Menjalankan

Dua terminal di folder `backend`, biarkan keduanya terbuka:

```
php artisan serve
php artisan queue:work
```

Buka http://127.0.0.1:8000 dan login dengan `demo` / `password` (atau daftar akun baru).

## Kalau ada yang diubah

- Kode game diubah: jalankan lagi `tools\export_web.cmd` (hasilnya di `backend/public/game` ikut di-commit, supaya ikut ter-deploy).
- `.env` diubah: matikan `queue:work` (Ctrl + C) lalu jalankan lagi.
- Ambil versi terbaru dari GitHub: `git pull`, lalu `php artisan migrate` di `backend`
  dan `tools\export_web.cmd`.

## Admin

Supaya akunmu bisa membuka halaman Admin: `php artisan slidequest:admin emailkamu@gmail.com` di folder `backend`
(di Railway cukup isi `ADMIN_EMAIL`).

## Email (opsional)

Supaya "Lupa kata sandi" mengirim email sungguhan, lihat [docs/EMAIL.md](docs/EMAIL.md).

## Login dengan Google (opsional)

Cara membuat kunci Google dan mengisinya ada di [docs/GOOGLE-LOGIN.md](docs/GOOGLE-LOGIN.md).

## Online (Railway)

Langkah deploy gratis ke Railway ada di [docs/DEPLOY-RAILWAY.md](docs/DEPLOY-RAILWAY.md).
