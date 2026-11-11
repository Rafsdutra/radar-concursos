<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Enums\UserRole;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use NotificationChannels\WebPush\HasPushSubscriptions;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property CarbonInterface|null $email_verified_at
 * @property CarbonInterface|null $two_factor_confirmed_at
 * @property UserRole $role
 * @property string $timezone
 * @property string|null $quiet_hours_start
 * @property string|null $quiet_hours_end
 * @property string $digest_time
 * @property list<int>|null $deadline_reminder_days
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;
    use HasPushSubscriptions;
    use Notifiable;
    use TwoFactorAuthenticatable;

    public const array DEFAULT_REMINDER_DAYS = [7, 3, 1];

    /** @var list<string> */
    protected $fillable = [
        'name', 'email', 'password', 'timezone',
        'quiet_hours_start', 'quiet_hours_end', 'digest_time', 'deadline_reminder_days',
    ];

    /** @var list<string> */
    protected $hidden = [
        'password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'deadline_reminder_days' => 'array',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    /** @return list<int> */
    public function reminderDays(): array
    {
        return $this->deadline_reminder_days ?? self::DEFAULT_REMINDER_DAYS;
    }

    /** @return HasMany<FilterProfile, $this> */
    public function filterProfiles(): HasMany
    {
        return $this->hasMany(FilterProfile::class);
    }

    /** @return HasMany<NotificationPreference, $this> */
    public function notificationPreferences(): HasMany
    {
        return $this->hasMany(NotificationPreference::class);
    }

    /** @return BelongsToMany<Concurso, $this, UserConcurso, 'tracking'> */
    public function trackedConcursos(): BelongsToMany
    {
        return $this->belongsToMany(Concurso::class, 'user_concurso')
            ->using(UserConcurso::class)
            ->as('tracking')
            ->withPivot(['id', 'favorito', 'status_pessoal', 'anotacoes'])
            ->withTimestamps();
    }
}
