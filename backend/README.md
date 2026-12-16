# SlideQuest website

Cara setup dan menjalankan ada di [README utama](../README.md).
Penjelasan lengkap (topik Laravel, database, API, tes) ada di [docs/DETAILS.md](../docs/DETAILS.md).

Ringkasnya, dari folder ini:

```
composer install
copy .env.example .env
php artisan key:generate
type nul > database\database.sqlite
php artisan migrate --seed
php artisan serve        # terminal 1
php artisan queue:work   # terminal 2
```

Tes: `php artisan test`
