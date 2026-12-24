<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name', 'email', 'mobile', 'password', 'role_id', 'is_admin', 'is_active',
        'mobile_verified_at', 'email_verified_at', 'two_factor_secret',
        'two_factor_confirmed_at', 'two_factor_recovery_codes',
    ];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'mobile_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'is_active' => 'boolean',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function profile()
    {
        return $this->hasOne(CustomerProfile::class);
    }

    public function addresses()
    {
        return $this->hasMany(Address::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function loyaltyAccount()
    {
        return $this->hasOne(LoyaltyAccount::class);
    }

    public function wishlist()
    {
        return $this->belongsToMany(Product::class, 'wishlists')->withTimestamps();
    }

    public function cart()
    {
        return $this->hasOne(Cart::class)->where('status', 'active');
    }

    public function isAdmin(): bool
    {
        return (bool) $this->is_admin;
    }

    public function hasPermission(string $permission): bool
    {
        if (! $this->isAdmin() || ! $this->is_active) {
            return false;
        }
        if (! $this->role) {
            return false;
        }

        if ($this->role->slug === 'super-admin') {
            return true;
        }

        return $this->role->permissions()->where('slug', $permission)->exists();
    }

    public function displayName(): string
    {
        $name = trim(($this->profile?->first_name ?? '').' '.($this->profile?->last_name ?? ''));

        return $this->name ?: ($name !== '' ? $name : 'کاربر الی گالری');
    }

    public function ensureProfile(): CustomerProfile
    {
        return $this->profile ?? $this->profile()->create([
            'first_name' => $this->name,
            'referral_code' => strtoupper('ELI'.random_int(10000, 99999)),
        ]);
    }
}
