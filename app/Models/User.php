<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EnrolmentStatus;
use App\Enums\StudentStatus;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * Staff, admin, or learner user account with UUID keys and RBAC.
 *
 * @property string|null $phone
 * @property bool $must_change_password
 * @property CarbonInterface|null $last_login_at
 */
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, HasUuids, Notifiable, SoftDeletes;

    protected string $guard_name = 'web';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'is_active',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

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
            'must_change_password' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    /**
     * Staff = users holding at least one role other than `student` (students are managed in the People stage).
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeStaff(Builder $query): Builder
    {
        return $query->whereHas('roles', static fn (Builder $roles): Builder => $roles->where('name', '!=', 'student'));
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeStudents(Builder $query): Builder
    {
        return $query->whereHas('roles', static fn (Builder $roles): Builder => $roles->where('name', 'student'));
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeFacilitators(Builder $query): Builder
    {
        return $query->whereHas('roles', static fn (Builder $roles): Builder => $roles->where('name', 'instructor'));
    }

    /**
     * The query form of {@see StudentStatus()}.
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeWithStudentStatus(Builder $query, StudentStatus $status): Builder
    {
        if ($status === StudentStatus::Deactivated) {
            return $query->where($query->qualifyColumn('is_active'), false);
        }

        $query->where($query->qualifyColumn('is_active'), true);
        $higher = [];

        foreach (StudentStatus::precedence() as [$student, $enrolment]) {
            if ($student === $status) {
                $query->whereHas('enrolments', static fn (Builder $q) => $q->where('status', $enrolment->value));
                break;
            }

            $higher[] = $enrolment->value;
        }

        // Nothing higher may be held. For `none` that is every status that would give another answer.
        if ($higher !== []) {
            $query->whereDoesntHave('enrolments', static fn (Builder $q) => $q->whereIn('status', $higher));
        }

        return $query;
    }

    public function studentStatus(): StudentStatus
    {
        return StudentStatus::derive(
            $this->is_active,
            $this->enrolments->map(static fn (Enrolment $enrolment): EnrolmentStatus => $enrolment->status),
        );
    }

    /**
     * @return HasMany<Enrolment, $this>
     */
    public function enrolments(): HasMany
    {
        return $this->hasMany(Enrolment::class);
    }

    /**
     * @return HasMany<CohortFacilitator, $this>
     */
    public function facilitations(): HasMany
    {
        return $this->hasMany(CohortFacilitator::class);
    }
}
