<?php

namespace App\Http\Resources;

use App\Services\Billing\Money;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The generic admin table shows the first 7 keys of each row as columns, so
 * what identifies an order (who, and what for) comes before the raw fields.
 */
class AdminOrderResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'order_number' => $this->order_number,
            'client' => $this->client ? [
                'id' => $this->client->id,
                'name' => $this->client->user?->name ?: $this->client->company_name,
                'email' => $this->client->user?->email ?: $this->client->billing_email,
            ] : null,
            'domain' => $this->domainNames(),
            'ordered' => $this->items->pluck('description')->implode(', '),
            'total' => Money::naira($this->total_kobo),
            'status' => $this->status,
            'created_at' => $this->created_at?->toIso8601String(),
            'id' => $this->id,
            'client_id' => $this->client_id,
            'billing_cycle' => $this->billing_cycle,
            'subtotal_kobo' => $this->subtotal_kobo,
            'discount_kobo' => $this->discount_kobo,
            'tax_kobo' => $this->tax_kobo,
            'vat_rate' => $this->vat_rate,
            'total_kobo' => $this->total_kobo,
            'accepted_terms_at' => $this->accepted_terms_at?->toIso8601String(),
            'metadata' => $this->metadata,
            'items' => $this->items,
        ];
    }

    private function domainNames(): string
    {
        return $this->hostingServices->pluck('primary_domain')
            ->merge($this->domainOrders->pluck('domain_name'))
            ->push($this->metadata['domain'] ?? null)
            ->merge(collect($this->metadata['service_lines'] ?? [])->pluck('domain'))
            ->filter()->unique()->implode(', ');
    }
}
