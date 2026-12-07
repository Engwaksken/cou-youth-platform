<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\PasskeyAuthenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, PasskeyAuthenticatable;

    public const CMS_ROLES = [
        'super_admin',
        'provincial_admin',
        'diocesan_admin',
        'archdeaconry_admin',
        'parish_admin',
        'local_church_admin',
        'content_manager',
        'events_manager',
        'mission_coordinator',
        'safeguarding_officer',
        'finance_admin',
        'donations_manager',
        // Manages only the courses they are assigned to (see CourseAccess).
        'tutor',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'location',
        'diocese_id',
        'profile_photo',
        'password',
    ];

    /** Public URL of the profile photo, or null when none is set. */
    public function photoUrl(): ?string
    {
        return \App\Support\PublicFile::url($this->profile_photo);
    }

    public function initials(): string
    {
        return mb_strtoupper(mb_substr((string) $this->name, 0, 1));
    }

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function organisationRoles(): HasMany
    {
        return $this->hasMany(UserOrganisationRole::class);
    }

    public function diocese(): BelongsTo
    {
        return $this->belongsTo(OrganisationUnit::class, 'diocese_id');
    }

    public function youthProfile(): HasOne
    {
        return $this->hasOne(YouthProfile::class);
    }

    public function deviceCredentials(): HasMany
    {
        return $this->hasMany(DeviceCredential::class);
    }

    public function guardianConsent(): HasOne
    {
        return $this->hasOne(GuardianConsent::class)->latestOfMany();
    }

    public function hasVerifiedPhone(): bool
    {
        return $this->phone_verified_at !== null && filled($this->phone);
    }

    public function hasVerifiedEmailAddress(): bool
    {
        return $this->email_verified_at !== null && filled($this->email);
    }

    /** A member is verified once they confirm either their email address or their mobile number. */
    public function hasVerifiedContact(): bool
    {
        return $this->hasVerifiedEmailAddress() || $this->hasVerifiedPhone();
    }

    /**
     * Teens (13-17) need an approved guardian consent before they can join
     * groups, register for events, post prayer requests or make payments.
     */
    public function needsGuardianConsent(): bool
    {
        if ($this->youthProfile?->age_category !== 'teen') {
            return false;
        }

        return $this->guardianConsent?->status !== 'approved';
    }

    public function hasCmsAccess(): bool
    {
        return $this->organisationRoles()
            ->where('is_active', true)
            ->whereIn('role', self::CMS_ROLES)
            ->exists();
    }

    /**
     * Check whether the user has an active CMS role in the requested scope.
     * A null organisation scope checks for any active CMS assignment.
     */
    public function hasCmsAccessIn(?int $organisationUnitId = null): bool
    {
        return $this->organisationRoles()
            ->where('is_active', true)
            ->whereIn('role', self::CMS_ROLES)
            ->when($organisationUnitId !== null, function ($query) use ($organisationUnitId): void {
                $query->where(function ($scope) use ($organisationUnitId): void {
                    $scope->whereNull('organisation_unit_id')
                        ->orWhere('organisation_unit_id', $organisationUnitId);
                });
            })
            ->exists();
    }

    /**
     * Check a permission on an active assignment. Global assignments also
     * apply when a specific organisation is supplied.
     */
    public function hasOrganisationPermission(string $permission, ?int $organisationUnitId = null): bool
    {
        return $this->organisationRoles()
            ->where('is_active', true)
            ->when($organisationUnitId !== null, function ($query) use ($organisationUnitId): void {
                $query->where(function ($scope) use ($organisationUnitId): void {
                    $scope->whereNull('organisation_unit_id')
                        ->orWhere('organisation_unit_id', $organisationUnitId);
                });
            })
            ->get()
            ->contains(fn (UserOrganisationRole $assignment): bool => $assignment->hasPermission($permission));
    }
}
