<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    public const ROLE_CUSTOMER = 'customer';

    public const ROLE_STAFF = 'staff';

    public const ROLE_CINEMA_MANAGER = 'cinema_manager';

    public const ROLE_ADMIN = 'admin';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    public const STATUS_SUSPENDED = 'suspended';

    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $primaryKey = 'user_id';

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
        'role',
        'status',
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
        ];
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'user_id', 'user_id');
    }

    public function favoriteMovies(): HasMany
    {
        return $this->hasMany(FavoriteMovie::class, 'user_id', 'user_id');
    }

    public function wallet(): HasOne
    {
        return $this->hasOne(Wallet::class, 'user_id', 'user_id');
    }

    public function loyaltyAccount(): HasOne
    {
        return $this->hasOne(LoyaltyAccount::class, 'user_id', 'user_id');
    }

    public function loyaltyTransactions(): HasMany
    {
        return $this->hasMany(LoyaltyTransaction::class, 'user_id', 'user_id');
    }

    public function promotionUsages(): HasMany
    {
        return $this->hasMany(PromotionUsage::class, 'user_id', 'user_id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class, 'user_id', 'user_id');
    }

    public function feedback(): HasMany
    {
        return $this->hasMany(Feedback::class, 'user_id', 'user_id');
    }

    public function fraudFlags(): HasMany
    {
        return $this->hasMany(FraudFlag::class, 'user_id', 'user_id');
    }

    public function fraudFlagsReviewed(): HasMany
    {
        return $this->hasMany(FraudFlag::class, 'reviewed_by', 'user_id');
    }

    public function cancellationsRequested(): HasMany
    {
        return $this->hasMany(Cancellation::class, 'requested_by', 'user_id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'user_id', 'user_id');
    }

    public function showStatusChanges(): HasMany
    {
        return $this->hasMany(ShowStatusHistory::class, 'changed_by', 'user_id');
    }

    public function bookingStatusChanges(): HasMany
    {
        return $this->hasMany(BookingStatusHistory::class, 'changed_by', 'user_id');
    }

    public function ticketCheckinsAsStaff(): HasMany
    {
        return $this->hasMany(TicketCheckin::class, 'staff_id', 'user_id');
    }
}
