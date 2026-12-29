<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A DNS server (PowerDNS or Cloudflare) refused or failed a request. The
 * message is safe to show a customer: it never carries API keys or raw
 * provider responses.
 */
class DnsProviderException extends RuntimeException {}
