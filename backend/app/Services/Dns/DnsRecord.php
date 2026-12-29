<?php

namespace App\Services\Dns;

/**
 * One DNS record in the form customers see it, independent of provider:
 *
 * - name: relative to the zone, "@" for the apex ("www", "mail", "_dmarc").
 * - content: hostnames without a trailing dot, TXT without quotes. For MX
 *   and SRV the priority is held separately; SRV content is
 *   "weight port target".
 * - proxied: only meaningful for Cloudflare zones (null elsewhere).
 */
final class DnsRecord
{
    public function __construct(
        public readonly string $name,
        public readonly string $type,
        public readonly string $content,
        public readonly int $ttl,
        public readonly ?int $priority = null,
        public readonly ?bool $proxied = null,
    ) {}

    /** Stable id for one record, so the client area can edit or delete it. */
    public function id(): string
    {
        return substr(sha1(implode('|', [strtolower($this->name), $this->type, $this->content, (string) $this->priority])), 0, 16);
    }

    public function withTtl(int $ttl): self
    {
        return new self($this->name, $this->type, $this->content, $ttl, $this->priority, $this->proxied);
    }

    public function withProxied(?bool $proxied): self
    {
        return new self($this->name, $this->type, $this->content, $this->ttl, $this->priority, $proxied);
    }

    public function sameValueAs(self $other): bool
    {
        return strtolower($this->name) === strtolower($other->name)
            && $this->type === $other->type
            && $this->content === $other->content
            && $this->priority === $other->priority;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id(),
            'name' => $this->name,
            'type' => $this->type,
            'content' => $this->content,
            'ttl' => $this->ttl,
            'priority' => $this->priority,
            'proxied' => $this->proxied,
        ];
    }
}
