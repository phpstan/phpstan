<?php declare(strict_types = 1);

namespace App\Tests\Unit\Listing;

use App\Listing\Logo;
use App\Sponsor\SponsorId;
use App\Sponsor\SponsorRefused;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Logo::class)]
#[UsesClass(SponsorId::class)]
final class LogoTest extends TestCase
{
    #[DataProvider('files')]
    public function testFormat(string $content, string $extension): void
    {
        $logo = Logo::fromBase64(base64_encode($content));

        self::assertSame([$content, $extension], [$logo->content, $logo->extension]);
        self::assertSame(hash('sha256', $content), $logo->hash());
        $sponsorId = '01941f29-7c00-7000-8000-000000000002';
        self::assertSame($sponsorId . '/' . hash('sha256', $content) . '.' . $extension, $logo->path(SponsorId::fromString($sponsorId)));
    }

    /** @return iterable<string, array{string, string}> */
    public static function files(): iterable
    {
        yield 'PNG' => ["\x89PNG\r\n\x1a\nrest", 'png'];
        yield 'PNG that mentions SVG' => ["\x89PNG\r\n\x1a\n<svg>", 'png'];
        yield 'SVG' => ['<svg></svg>', 'svg'];
        yield 'SVG with a declaration' => ["<?xml version=\"1.0\"?>\n<svg\nxmlns=\"http://www.w3.org/2000/svg\"/>", 'svg'];
    }

    #[DataProvider('otherFiles')]
    public function testRefusesOtherFiles(string $base64): void
    {
        $this->expectException(SponsorRefused::class);

        Logo::fromBase64($base64);
    }

    /** @return iterable<string, array{string}> */
    public static function otherFiles(): iterable
    {
        yield 'nothing' => [''];
        yield 'JPEG' => [base64_encode("\xff\xd8\xff\xe0")];
        yield 'signature elsewhere' => [base64_encode("GIF\x89PNG\r\n\x1a\n")];
        yield 'another tag' => [base64_encode('<svgs>')];
        yield 'not Base64' => ['<svg></svg>'];
    }
}
