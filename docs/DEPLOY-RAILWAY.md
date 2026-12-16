# Deploy ke Railway (gratis)

Railway membangun website dari `Dockerfile` di repo ini. Satu service menjalankan
website dan antrean pembuat soal sekaligus, jadi cukup satu service untuk paket gratis.

## Sekali saja

1. Pastikan versi terbaru sudah di GitHub, termasuk hasil build game
   (`backend/public/game`, dibuat dengan `tools\export_web.cmd`).
2. Buka https://railway.com, login dengan akun GitHub.
3. **New Project → Deploy from GitHub repo**, lalu pilih repo SlideQuest.
4. Klik service-nya, lalu **Variables**, dan isi:

   | Nama | Isi |
   |---|---|
   | `GEMINI_API_KEY` | API key Gemini kamu |
   | `APP_URL` | alamat dari langkah 6, misalnya `https://slidequest-production.up.railway.app` |
   | `APP_LOCALE` | `id` |
   | `SEED_DEMO` | `true` kalau mau ada akun `demo` / `password` (hanya untuk demo, hapus setelahnya) |
   | `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` | opsional, untuk "Masuk dengan Google" (lihat [GOOGLE-LOGIN.md](GOOGLE-LOGIN.md)) |
   | `ADMIN_EMAIL` | email (atau username) akun kamu: akun itu mendapat halaman **Admin** |
   | `DEMO_PASSWORD` | kata sandi akun `demo` kalau `SEED_DEMO=true` (jangan pakai `password` di website umum) |
   | `SLIDEQUEST_DAILY_UPLOADS` | opsional, batas unggahan per orang per hari (bawaan 10) |
   | `MAIL_...` | opsional, supaya "Lupa kata sandi" benar-benar mengirim email (lihat [EMAIL.md](EMAIL.md)) |

5. **Add Volume** (klik kanan service, atau Settings), dengan mount path **`/data`**.
   Database, PPT yang diunggah, dan app key disimpan di sini, jadi tidak hilang saat deploy ulang.
6. **Settings → Networking → Generate Domain**. Salin alamatnya ke `APP_URL`, lalu deploy ulang.

Setelah status **Active**, buka alamatnya. Deploy pertama sekitar 3 sampai 5 menit.

## Setiap ada perubahan

- Ubah kode website: cukup `git push`. Railway deploy ulang sendiri.
- Ubah kode game: jalankan `tools\export_web.cmd` dulu, lalu commit dan push folder `backend/public/game`.

## Cadangan database

Database disalin otomatis tiap malam dan sebelum setiap deploy, ke folder `backups` di volume
(7 salinan terbaru disimpan). Sesekali buka **Admin → Cadangan database → Unduh** dan simpan
file-nya di laptop atau Google Drive, supaya tetap aman walau volume Railway rusak.

## Catatan paket gratis

- Kredit $5 per bulan, RAM 0,5 GB, volume 500 MB. Cukup untuk demo dan tugas kuliah.
- Website "tidur" kalau lama tidak dibuka. Buka pertama kali setelah itu butuh beberapa detik.
- Domain sendiri (misalnya `.my.id` dari DomaiNesia) bisa ditambahkan di **Settings → Networking → Custom Domain**,
  lalu ikuti petunjuk DNS yang ditampilkan Railway.
