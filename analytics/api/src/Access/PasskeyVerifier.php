<?php declare(strict_types = 1);

namespace App\Access;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Serializer\SerializerInterface;
use Throwable;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\AuthenticatorAttestationResponseValidator;
use Webauthn\AuthenticatorResponse;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\CredentialRecord;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialRequestOptions;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;

/**
 * Checks what a browser made with a passkey. Credentials are the JSON of PublicKeyCredential,
 * passkeys are the JSON that we keep: the public key and how many times it has been used.
 */
final readonly class PasskeyVerifier
{
    /** There is only one user. */
    public const string USER = 'owner';

    /** ES256, and RS256 for Windows Hello. */
    public const array ALGORITHMS = [-7, -257];

    /** The domain that the passkey belongs to. */
    public string $domain;

    private SerializerInterface $serializer;

    private CeremonyStepManagerFactory $ceremonies;

    /** @param string $origin where the dashboard runs, such as https://analytics.example.com */
    public function __construct(#[Autowire(env: 'ORIGIN')] string $origin)
    {
        $this->domain = (string) parse_url($origin, PHP_URL_HOST);
        $this->serializer = new WebauthnSerializerFactory(new AttestationStatementSupportManager())->create();
        $this->ceremonies = new CeremonyStepManagerFactory();
        $this->ceremonies->setAllowedOrigins([$origin]);
    }

    /**
     * @return string the new passkey
     * @throws InvalidPasskey
     */
    public function register(string $credential, string $challenge): string
    {
        $options = PublicKeyCredentialCreationOptions::create(
            PublicKeyCredentialRpEntity::create($this->domain),
            PublicKeyCredentialUserEntity::create(self::USER, self::USER, self::USER),
            $challenge,
            array_map(PublicKeyCredentialParameters::createPk(...), self::ALGORITHMS),
            AuthenticatorSelectionCriteria::create(userVerification: AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED),
        );

        try {
            return $this->serializer->serialize(
                AuthenticatorAttestationResponseValidator::create($this->ceremonies->creationCeremony())
                    ->check($this->response($credential, AuthenticatorAttestationResponse::class), $options, $this->domain),
                'json',
            );
        } catch (Throwable $e) {
            throw self::invalid($e);
        }
    }

    /**
     * @return string the passkey as it is after this use
     * @throws InvalidPasskey
     */
    public function signIn(string $credential, string $challenge, string $passkey): string
    {
        $record = $this->serializer->deserialize($passkey, CredentialRecord::class, 'json');
        $options = PublicKeyCredentialRequestOptions::create(
            $challenge,
            $this->domain,
            userVerification: PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_REQUIRED,
        );

        try {
            return $this->serializer->serialize(
                AuthenticatorAssertionResponseValidator::create($this->ceremonies->requestCeremony())
                    ->check($record, $this->response($credential, AuthenticatorAssertionResponse::class), $options, $this->domain, null),
                'json',
            );
        } catch (Throwable $e) {
            throw self::invalid($e);
        }
    }

    /**
     * @template T of AuthenticatorResponse
     * @param class-string<T> $class
     * @return T
     */
    private function response(string $credential, string $class): AuthenticatorResponse
    {
        $response = $this->serializer->deserialize($credential, PublicKeyCredential::class, 'json')->response;

        return $response instanceof $class ? $response : throw new InvalidPasskey('The credential is for the other ceremony.');
    }

    /** The library throws many kinds of exceptions for malformed input, which anybody can send. */
    private static function invalid(Throwable $e): InvalidPasskey
    {
        return new InvalidPasskey('The passkey was refused: ' . $e->getMessage(), previous: $e);
    }
}
