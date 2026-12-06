<?php

namespace App\Services\Sso;

/**
 * The IdP's RSA signing key: kept in a 0600 file outside the web root,
 * published as a JWKS so clients can check ID tokens.
 */
class SigningKey
{
    private ?\OpenSSLAsymmetricKey $private = null;

    public function __construct(private readonly string $path)
    {
    }

    public function exists(): bool
    {
        return is_file($this->path);
    }

    public function create(): void
    {
        if ($this->exists()) {
            throw new \RuntimeException('A signing key already exists at '.$this->path.'.');
        }

        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);

        if (! is_dir(dirname($this->path))) {
            mkdir(dirname($this->path), 0700, true);
        }

        $old = umask(0077);
        file_put_contents($this->path, $pem);
        umask($old);
        chmod($this->path, 0600);
        $this->private = null;
    }

    public function private(): \OpenSSLAsymmetricKey
    {
        if ($this->private) {
            return $this->private;
        }

        if (! $this->exists()) {
            throw new \RuntimeException('No SSO signing key. Run `php artisan sso:install`.');
        }

        $key = openssl_pkey_get_private((string) file_get_contents($this->path));

        if (! $key) {
            throw new \RuntimeException('The SSO signing key cannot be read.');
        }

        return $this->private = $key;
    }

    public function jwk(): array
    {
        $details = openssl_pkey_get_details($this->private());

        return [
            'kty' => 'RSA',
            'use' => 'sig',
            'alg' => 'RS256',
            'kid' => $this->kid(),
            'n' => Jwt::b64($details['rsa']['n']),
            'e' => Jwt::b64($details['rsa']['e']),
        ];
    }

    public function kid(): string
    {
        $details = openssl_pkey_get_details($this->private());

        return substr(Jwt::b64(hash('sha256', $details['key'], true)), 0, 16);
    }
}
