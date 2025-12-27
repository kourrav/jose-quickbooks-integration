<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class QuickBooksToken extends Model
{
    use HasFactory;

    protected $table = 'quickbooks_tokens';

    protected $fillable = [
        'realm_id',
        'access_token',
        'refresh_token',
        'access_token_expires_at',
        'refresh_token_expires_at',
        'client_id',
        'client_secret',
        'environment',
        'is_connected',
    ];

    protected $casts = [
        'access_token_expires_at' => 'datetime',
        'refresh_token_expires_at' => 'datetime',
        'is_connected' => 'boolean',
    ];

    /**
     * Get the active QuickBooks connection
     */
    public static function getActiveConnection()
    {
        return self::where('is_connected', true)->first();
    }
}

