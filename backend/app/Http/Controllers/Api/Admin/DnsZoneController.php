<?php

namespace App\Http\Controllers\Api\Admin;

use App\Exceptions\DnsProviderException;
use App\Http\Controllers\Controller;
use App\Models\DnsZone;
use App\Services\Dns\DelegationChecker;
use App\Services\Dns\DnsRecord;
use App\Services\Dns\DnsZoneService;
use Illuminate\Http\Request;

/** Staff view of every self-service DNS zone. */
class DnsZoneController extends Controller
{
    public function index(Request $request)
    {
        return DnsZone::query()
            ->with(['client:id,client_code,company_name', 'domain:id,domain_name,provider,status'])
            ->when($request->filled('search'), fn ($query) => $query->where('zone_name', 'like', '%'.$request->string('search')->trim().'%'))
            ->when($request->filled('delegation_status'), fn ($query) => $query->where('delegation_status', $request->string('delegation_status')))
            ->latest()
            ->paginate(20)
            ->withQueryString();
    }

    public function show(DnsZone $zone, DnsZoneService $zones)
    {
        try {
            $records = array_map(fn (DnsRecord $record) => $record->toArray(), $zones->records($zone));
        } catch (DnsProviderException $exception) {
            return response()->json(['message' => $exception->getMessage()], 502);
        }

        return ['zone' => $zone->load(['client:id,client_code,company_name', 'domain:id,domain_name,provider,status']), 'records' => $records];
    }

    public function checkDelegation(DnsZone $zone, DelegationChecker $delegation)
    {
        return $delegation->check($zone);
    }
}
