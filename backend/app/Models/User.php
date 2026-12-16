<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * @property int $id
 * @property string $username
 * @property string $name
 * @property string $email
 * @property string|null $google_id
 * @property string|null $avatar
 * @property string|null $password  null for accounts that only log in with Google
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = ['username', 'name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
        ];
    }

    /** One-to-one: study details and the preferred language. */
    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class);
    }

    /** One-to-many: the decks this user uploaded. */
    public function decks(): HasMany
    {
        return $this->hasMany(Deck::class);
    }

    /** Many-to-many: decks other people shared that this user joined. */
    public function sharedDecks(): BelongsToMany
    {
        return $this->belongsToMany(Deck::class)->withTimestamps();
    }

    /** One-to-many: the classes this user teaches. */
    public function teaching(): HasMany
    {
        return $this->hasMany(Classroom::class);
    }

    /** Many-to-many: the classes this user joined as a student. */
    public function classrooms(): BelongsToMany
    {
        return $this->belongsToMany(Classroom::class)->withTimestamps();
    }

    /** One-to-many: every game this user started. */
    public function plays(): HasMany
    {
        return $this->hasMany(Play::class);
    }

    /** The profile, made on first use for accounts that have none yet. */
    public function hasPassword(): bool
    {
        return filled($this->password);
    }

    public function profileOrNew(): Profile
    {
        return $this->profile ?? $this->profile()->create();
    }
}
