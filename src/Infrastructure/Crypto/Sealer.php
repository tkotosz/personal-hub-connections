<?php

declare(strict_types=1);

namespace App\Infrastructure\Crypto;

use InvalidArgumentException;
use RuntimeException;
use Safe\Exceptions\SafeExceptionInterface;
use SodiumException;

use function Safe\base64_decode;
use function Safe\sodium_crypto_secretbox_open;

/**
 * Seals the secrets connections keeps (client secrets, tokens, secret field values) with
 * libsodium's secretbox and `CONNECTIONS_ENCRYPTION_KEY` (32 bytes, base64; made once by
 * personal-hub's bin/platform-services): a fresh nonce for each, stored before the box, as
 * base64 text.
 */
final readonly class Sealer
{
    private string $key;

    /** @throws InvalidArgumentException a key that is not 32 bytes in base64 */
    public function __construct(string $base64Key)
    {
        try {
            $key = base64_decode($base64Key, true);
        } catch (SafeExceptionInterface) {
            $key = '';
        }
        if (strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new InvalidArgumentException('CONNECTIONS_ENCRYPTION_KEY must be 32 bytes, base64 encoded');
        }
        $this->key = $key;
    }

    /** @throws RuntimeException */
    public function seal(string $secret): string
    {
        try {
            $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

            return base64_encode($nonce . sodium_crypto_secretbox($secret, $nonce, $this->key));
        } catch (SodiumException $exception) {
            throw new RuntimeException('A secret could not be sealed', 0, $exception);
        }
    }

    /** @throws RuntimeException a value not sealed with this key */
    public function open(string $sealed): string
    {
        try {
            $bytes = base64_decode($sealed, true);
        } catch (SafeExceptionInterface) {
            $bytes = '';
        }
        if (strlen($bytes) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new RuntimeException('A stored secret is not a sealed value');
        }
        try {
            return sodium_crypto_secretbox_open(
                substr($bytes, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
                substr($bytes, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
                $this->key,
            );
        } catch (SodiumException | SafeExceptionInterface $exception) {
            throw new RuntimeException(
                'A stored secret could not be opened: CONNECTIONS_ENCRYPTION_KEY changed?',
                0,
                $exception,
            );
        }
    }
}
