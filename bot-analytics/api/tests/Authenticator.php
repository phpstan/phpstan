<?php declare(strict_types = 1);

namespace App\Tests;

use LogicException;
use OpenSSLAsymmetricKey;

/** Does what a browser with a passkey does. Its properties can be changed to do it wrong. */
final class Authenticator
{
    private const int PRESENT = 0x01;
    private const int VERIFIED = 0x04;
    private const int WITH_KEY = 0x40;
    private const string ID = 'id of the passkey';

    public bool $verifiesUser = true;

    /** Synced passkeys do not count their uses. */
    public int $counter = 0;

    public ?string $user = 'owner';

    private OpenSSLAsymmetricKey $key;

    public function __construct(
        public string $origin = 'https://analytics.example.com',
        public string $domain = 'analytics.example.com',
        int $type = OPENSSL_KEYTYPE_EC,
    ) {
        $key = openssl_pkey_new(['private_key_type' => $type, 'curve_name' => 'prime256v1', 'private_key_bits' => 2048]);
        $this->key = $key !== false ? $key : throw new LogicException('No key.');
    }

    /** navigator.credentials.create() */
    public function create(string $challenge): string
    {
        $data = $this->authenticatorData(self::WITH_KEY)
            . str_repeat("\0", 16)
            . pack('n', strlen(self::ID)) . self::ID
            . $this->publicKey();

        return $this->credential([
            'clientDataJSON' => self::encode($this->clientData('webauthn.create', $challenge)),
            // CBOR of {fmt: 'none', attStmt: {}, authData: …}
            'attestationObject' => self::encode("\xA3\x63fmt\x64none\x67attStmt\xA0\x68authData\x59" . pack('n', strlen($data)) . $data),
            'transports' => ['internal'],
        ]);
    }

    /** navigator.credentials.get() */
    public function get(string $challenge): string
    {
        $data = $this->authenticatorData(0);
        $clientData = $this->clientData('webauthn.get', $challenge);
        if (!openssl_sign($data . hash('sha256', $clientData, true), $signature, $this->key, OPENSSL_ALGO_SHA256) || !is_string($signature)) {
            throw new LogicException('No signature.');
        }

        return $this->credential([
            'clientDataJSON' => self::encode($clientData),
            'authenticatorData' => self::encode($data),
            'signature' => self::encode($signature),
            'userHandle' => $this->user === null ? null : self::encode($this->user),
        ]);
    }

    private function authenticatorData(int $flags): string
    {
        $flags |= self::PRESENT | ($this->verifiesUser ? self::VERIFIED : 0);

        return hash('sha256', $this->domain, true) . pack('CN', $flags, $this->counter);
    }

    private function clientData(string $type, string $challenge): string
    {
        return json_encode(['type' => $type, 'challenge' => self::encode($challenge), 'origin' => $this->origin], JSON_THROW_ON_ERROR);
    }

    /** The key in CBOR, as COSE numbers its parts. */
    private function publicKey(): string
    {
        /** @var array{ec?: array{x: string, y: string}, rsa?: array{n: string, e: string}} $details */
        $details = openssl_pkey_get_details($this->key);

        return isset($details['ec'])
            ? "\xA5\x01\x02\x03\x26\x20\x01\x21\x58\x20" . str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT)
                . "\x22\x58\x20" . str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT)
            : "\xA4\x01\x03\x03\x39\x01\x00\x20\x59\x01\x00" . ($details['rsa']['n'] ?? '') . "\x21\x43" . ($details['rsa']['e'] ?? '');
    }

    /** @param array<string, mixed> $response */
    private function credential(array $response): string
    {
        $id = self::encode(self::ID);

        return json_encode(['id' => $id, 'rawId' => $id, 'type' => 'public-key', 'response' => $response], JSON_THROW_ON_ERROR);
    }

    private static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
