<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Vendor extends Model
{
    use HasFactory;

    protected $fillable = [
        'quickbooks_id',
        'display_name',
        'company_name',
        'email',
        'phone',
        'billing_address',
        'city',
        'state',
        'postal_code',
        'country',
        'notes',
        'active',
    ];

    protected $casts = [
        'active' => 'boolean',
    ];

    /**
     * Find vendor by QuickBooks ID
     */
    public static function findByQuickBooksId($quickbooksId)
    {
        return self::where('quickbooks_id', $quickbooksId)->first();
    }

    /**
     * Find or create vendor by QuickBooks ID
     */
    public static function findOrCreateByQuickBooksId($quickbooksId, $data = [])
    {
        $vendor = self::findByQuickBooksId($quickbooksId);
        
        if (!$vendor) {
            $vendor = self::create(array_merge($data, ['quickbooks_id' => $quickbooksId]));
        } else {
            $vendor->update($data);
        }
        
        return $vendor;
    }
}

