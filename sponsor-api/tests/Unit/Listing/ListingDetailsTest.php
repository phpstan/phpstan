<?php declare(strict_types = 1);

namespace App\Tests\Unit\Listing;

use App\Listing\ListingDetails;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

#[CoversClass(ListingDetails::class)]
final class ListingDetailsTest extends TestCase
{
    #[DataProvider('details')]
    public function testValidation(string $name, ?string $url, bool $isValid): void
    {
        $violations = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator()->validate(new ListingDetails($name, $url));

        self::assertSame($isValid, count($violations) === 0);
    }

    /** @return iterable<string, array{string, ?string, bool}> */
    public static function details(): iterable
    {
        yield 'without a link' => ['Beispiel', null, true];
        yield 'https' => ['Beispiel', 'https://beispiel.example/?a=1#b', true];
        yield 'http' => ['Beispiel', 'http://beispiel.example', true];
        yield 'script' => ['Beispiel', 'javascript:alert(1)', false];
        yield 'local host' => ['Beispiel', 'https://localhost', false];
        yield 'empty link' => ['Beispiel', '', false];
        yield 'blank name' => [' ', null, false];
        yield 'long name' => [str_repeat('ß', 100), null, true];
        yield 'too long name' => [str_repeat('ß', 101), null, false];
        yield 'long link' => ['Beispiel', str_pad('https://beispiel.example/', 500, 'a'), true];
        yield 'too long link' => ['Beispiel', str_pad('https://beispiel.example/', 501, 'a'), false];
    }
}
