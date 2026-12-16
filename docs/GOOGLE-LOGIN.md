# Login dengan Google

Tombol "Masuk dengan Google" baru muncul setelah `GOOGLE_CLIENT_ID` dan
`GOOGLE_CLIENT_SECRET` diisi. Kuncinya gratis dari Google Cloud.

## Membuat kuncinya (sekali saja)

1. Buka https://console.cloud.google.com, login dengan akun Google.
2. Buat project baru (pilih project di atas → **New Project**), misalnya `SlideQuest`.
3. **APIs & Services → OAuth consent screen** (atau **Google Auth Platform**):
   - User type: **External**
   - App name: `SlideQuest`, support email: email kamu
   - Simpan. Selama status masih **Testing**, hanya akun yang kamu tambahkan di
     **Test users** yang bisa login. Klik **Publish app** supaya semua orang bisa.
4. **APIs & Services → Credentials → Create credentials → OAuth client ID**:
   - Application type: **Web application**
   - **Authorized redirect URIs**, tambahkan dua-duanya:
     - `http://127.0.0.1:8000/auth/google/callback` (laptop)
     - `https://alamat-railway-kamu.up.railway.app/auth/google/callback` (online)
5. Salin **Client ID** dan **Client secret**.

## Mengisi kuncinya

Di laptop, `backend\.env`:

```
GOOGLE_CLIENT_ID=xxxx.apps.googleusercontent.com
GOOGLE_CLIENT_SECRET=xxxx
```

Di Railway, tab **Variables**: tambahkan `GOOGLE_CLIENT_ID` dan `GOOGLE_CLIENT_SECRET`
dengan isi yang sama. `APP_URL` harus sama persis dengan alamat yang didaftarkan di langkah 4.

## Cara kerjanya

- Email Google yang belum terdaftar: akun baru dibuat otomatis (username dari email,
  foto profil dari Google, tanpa kata sandi).
- Email yang sudah terdaftar: akun itu disambungkan ke Google, jadi bisa masuk dengan dua cara.
- Akun yang dibuat lewat Google bisa membuat kata sandi di **Profil** supaya bisa login
  juga dengan username atau email.
