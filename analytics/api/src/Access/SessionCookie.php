<?php declare(strict_types = 1);

namespace App\Access;

use DateTimeImmutable;
use Symfony\Component\HttpFoundation\Cookie;

/** Only this host reads it, scripts cannot, and browsers do not send it with requests made by other sites. */
final readonly class SessionCookie
{
    public const string NAME = '__Host-analytics';

    public static function create(Token $session): Cookie
    {
        return self::cookie($session->secret, $session->expiresAt);
    }

    public static function delete(): Cookie
    {
        return self::cookie(null, new DateTimeImmutable('@1'));
    }

    private static function cookie(?string $value, DateTimeImmutable $expiresAt): Cookie
    {
        return Cookie::create(self::NAME, $value, $expiresAt, secure: true, sameSite: Cookie::SAMESITE_STRICT);
    }
}
