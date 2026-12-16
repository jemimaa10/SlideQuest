# Email untuk "Lupa kata sandi"

Tanpa pengaturan email, link untuk membuat kata sandi baru hanya ditulis ke log
(`MAIL_MAILER=log`), tidak benar-benar terkirim. Supaya terkirim, pakai Gmail:

1. Akun Google kamu harus memakai **verifikasi 2 langkah**.
2. Buka https://myaccount.google.com/apppasswords, buat **App password** (misalnya nama `SlideQuest`),
   lalu salin 16 hurufnya.
3. Isi di `backend\.env` (laptop) atau **Variables** di Railway:

```
MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_SCHEME=null
MAIL_USERNAME=emailkamu@gmail.com
MAIL_PASSWORD=16-huruf-app-password
MAIL_FROM_ADDRESS=emailkamu@gmail.com
MAIL_FROM_NAME=SlideQuest
```

Gmail gratis dibatasi sekitar 500 email per hari, cukup untuk tugas kuliah.
Untuk website yang lebih ramai, pakai layanan email seperti Resend atau Brevo (ada paket gratis).
