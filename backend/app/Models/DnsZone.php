<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DnsZone extends Model
{
    public const PROVIDER_POWERDNS = 'powerdns';

    public const PROVIDER_CLOUDFLARE = 'cloudflare';

    public const DELEGATION_DELEGATED = 'delegated';

    public const DELEGATION_PENDING = 'pending';

    public const DELEGATION_ELSEWHERE = 'elsewhere';

    public const DELEGATION_UNKNOWN = 'unknown';

    protected $fillable = [
        'client_id',
        'domain_id',
        'hosting_service_id',
        'zone_name',
        'provider',
        'provider_zone_id',
        'status',
        'delegation_status',
        'observed_nameservers',
        'delegation_checked_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'observed_nameservers' => 'array',
            'delegation_checked_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function domain(): BelongsTo
    {
        return $this->belongsTo(Domain::class);
    }

    public function hostingService(): BelongsTo
    {
        return $this->belongsTo(HostingService::class);
    }
}
