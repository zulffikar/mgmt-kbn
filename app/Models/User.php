<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\ShiftPreference;
use App\Notifications\BackupNeeded;
use App\Services\Changelog;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'second_email', 'password', 'is_active', 'on_schedule', 'shift_preference', 'away_from', 'away_until', 'away_note', 'email_notifications', 'onboarded_at', 'changelog_seen_until'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasLocalePreference, HasName
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, LogsActivity, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'on_schedule' => 'boolean',
            'email_notifications' => 'boolean',
            'onboarded_at' => 'datetime',
            'changelog_seen_until' => 'datetime',
            'shift_preference' => ShiftPreference::class,
            'away_from' => 'date',
            'away_until' => 'date',
        ];
    }

    protected static function booted(): void
    {
        // Setting or moving an Away period tells everyone which of the member's shifts now need a backup.
        // "updated" fires only when something changed ("saved" also fires for a save without changes).
        static::updated(function (User $user) {
            if ($user->wasChanged(['away_from', 'away_until']) && $user->isAway()) {
                $user->announceAway(auth()->user() ?? $user);
            }
        });
    }

    /** Whether the member is away today or has an Away period coming up. */
    public function isAway(): bool
    {
        return $this->away_until !== null && $this->away_until->gte(today());
    }

    public function isAwayOn(Carbon $date): bool
    {
        return $this->isAway()
            && $date->copy()->startOfDay()->lte($this->away_until)
            && ($this->away_from === null || $date->copy()->startOfDay()->gte($this->away_from));
    }

    /** For example "Away until 21 Dec" or "Away 24–31 Dec". */
    public function awayLabel(): ?string
    {
        if (! $this->isAway()) {
            return null;
        }

        return $this->away_from?->isFuture()
            ? 'Away '.$this->away_from->format('j M').'–'.$this->away_until->format('j M')
            : 'Away until '.$this->away_until->format('j M');
    }

    /** Tells every other active member which of this member's shifts in the Away period need a backup. */
    public function announceAway(User $by): void
    {
        $shifts = Shift::needingBackup()->where('assigned_user_id', $this->id)->get();

        if ($shifts->isNotEmpty()) {
            BackupNeeded::sendToEveryone($this, $shifts, $this->away_note, $by);
        }
    }

    public function getFilamentName(): string
    {
        return $this->display_name;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active;
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(config('filament-shield.super_admin.name'));
    }

    /** Whether the first-login pop-up (real email, own password, email choice) is finished. */
    public function isOnboarded(): bool
    {
        return $this->onboarded_at !== null;
    }

    /** Notifications and emails to members are written in Indonesian, whatever language the screens use. */
    public function preferredLocale(): string
    {
        return 'id';
    }

    /** Whether an address only stands in for a real one (the seeded @kebunkomunal.com members). Nothing is ever mailed to it. */
    public static function isPlaceholderEmail(string $email): bool
    {
        $domain = strtolower(trim((string) config('kebun.placeholder_email_domain')));

        return $domain !== '' && str_ends_with(strtolower(trim($email)), '@'.$domain);
    }

    public function hasPlaceholderEmail(): bool
    {
        return static::isPlaceholderEmail((string) $this->email);
    }

    /** The real addresses emails go to: the login email and the optional second one. A placeholder is never included. */
    public function mailAddresses(): array
    {
        return collect([$this->email, $this->second_email])
            ->filter(fn ($address) => filled($address) && ! static::isPlaceholderEmail($address))
            ->unique(fn (string $address) => strtolower($address))
            ->values()
            ->all();
    }

    /** Where the mail channel delivers: every real address of the member. */
    public function routeNotificationForMail(): array
    {
        return $this->mailAddresses();
    }

    /**
     * Channels for a notification: email only when the member left it on and has a real address
     * (a placeholder address would only bounce); the in-app bell always.
     */
    public function notificationChannels(): array
    {
        return $this->email_notifications && $this->mailAddresses() !== [] ? ['mail', 'database'] : ['database'];
    }

    /** App updates (What's new) this user has not read yet. Only admins are shown them. */
    public function unreadUpdates(): Collection
    {
        return Changelog::entries()->filter(fn (array $entry) => $this->changelog_seen_until === null || $entry['at']->gt($this->changelog_seen_until))->values();
    }

    /** Marks every update as read. The moment is never before the newest entry, so one dated ahead of the clock is read too. */
    public function markUpdatesRead(): void
    {
        $latest = Changelog::entries()->max(fn (array $entry) => $entry['at']->timestamp);

        $this->forceFill(['changelog_seen_until' => Carbon::createFromTimestamp(max(now()->timestamp, (int) $latest), config('app.timezone'))])->saveQuietly();
    }

    /** Gives or takes the admin role; every member keeps the member role. */
    public function setAdmin(bool $admin): void
    {
        // A new admin starts from today: the history before they became admin is not news to them.
        if ($admin && $this->changelog_seen_until === null && ! $this->isAdmin()) {
            $this->markUpdatesRead();
        }

        $this->syncRoles(array_filter([
            $admin ? config('filament-shield.super_admin.name') : null,
            config('filament-shield.panel_user.name'),
        ]));
    }

    /** Active members who get daily shifts. Members with on_schedule off (for example an admin who only manages) are left out. */
    public function scopeOnSchedule(Builder $query): void
    {
        $query->where('is_active', true)->where('on_schedule', true);
    }

    public function shifts(): HasMany
    {
        return $this->hasMany(Shift::class, 'assigned_user_id');
    }

    public function eggDistributions(): HasMany
    {
        return $this->hasMany(EggDistribution::class);
    }

    /** The name with the configured title, for example "Pak Zul". Use it wherever a name is shown. */
    protected function displayName(): Attribute
    {
        return Attribute::get(function () {
            $title = trim((string) config('kebun.member_title'));

            return $title === '' || str_starts_with(mb_strtolower($this->name), mb_strtolower($title.' '))
                ? $this->name
                : $title.' '.$this->name;
        });
    }

    /** @return Collection<int, string> display names by id, for dropdowns */
    public static function options(): Collection
    {
        return static::orderBy('name')->get()->pluck('display_name', 'id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['name', 'email', 'second_email', 'is_active', 'on_schedule', 'shift_preference', 'away_from', 'away_until', 'away_note', 'email_notifications'])->logOnlyDirty();
    }
}
