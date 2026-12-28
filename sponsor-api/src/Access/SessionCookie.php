<?php declare(strict_types = 1);

namespace App\Access;

use DateTimeImmutable;
use Symfony\Component\HttpFoundation\Cookie;

/** Only this host reads it, and browsers send it only with requests made by phpstan.org. */
final readonly class SessionCookie
{
    public const string NAME = '__Host-sponsor';

    public static function create(Token $session, DateTimeImmutable $now): Cookie
    {
        return self::cookie($session->toString(), $now->modify(Access::SESSION_LASTS));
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
