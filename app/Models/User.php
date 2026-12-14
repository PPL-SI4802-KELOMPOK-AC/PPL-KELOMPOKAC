<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    public function staffAssignment(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(StaffProfileAssignment::class, 'user_id');
    }

    public function pengajuans(): HasMany
    {
        return $this->hasMany(PengajuanPlts::class, 'user_id');
    }

    public function governmentDashboardViews(): HasMany
    {
        return $this->hasMany(GovernmentDashboardView::class);
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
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
            'deletion_eligible' => 'boolean',
        ];
    }

    /** Recheck credentials under lock before cancelling a pending deletion. */
    public function cancelDeletionOnLogin(string $password): bool
    {
        return DB::transaction(function () use ($password) {
            $current = self::query()->lockForUpdate()->find($this->id);
            if (! $current || $current->is_active === false
                || ! Hash::check($password, $current->getAuthPassword())) {
                return false;
            }
            if ($current->deletion_eligible === true) {
                $current->deletion_eligible = false;
                $current->save();
            }

            return true;
        }, 3);
    }
}
