<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A user's profile (one-to-one with User).
 *
 * @property int $id
 * @property int $user_id
 * @property string|null $institution
 * @property string|null $major
 * @property string|null $bio
 * @property string $locale
 */
class Profile extends Model
{
    protected $fillable = ['institution', 'major', 'bio', 'locale'];

    protected $attributes = ['locale' => 'id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
