<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Tymon\JWTAuth\Contracts\JWTSubject;

class User extends Authenticatable implements JWTSubject
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'password',
        'phone',
        'country',
        'profile_picture',
        'is_verified',
        'verification_token',
        'token_expiry',
    ];

    protected $hidden = [
        'password',
        'verification_token',
    ];

    protected $casts = [
        'is_verified' => 'boolean',
        'token_expiry' => 'datetime',
    ];

    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    public function getJWTCustomClaims()
    {
        return [];
    }

    public function software()
    {
        return $this->hasMany(Software::class);
    }
}
