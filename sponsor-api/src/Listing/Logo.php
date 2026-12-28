<?php declare(strict_types = 1);

namespace App\Listing;

use App\Sponsor\SponsorRefused;

/** The file goes to us by email and is never shown by the website before we look at it. */
final readonly class Logo
{
    private const string PNG_SIGNATURE = "\x89PNG\r\n\x1a\n";

    private function __construct(public string $content, public string $extension)
    {
    }

    public static function fromBase64(string $base64): self
    {
        $content = base64_decode($base64, true);

        return match (true) {
            $content === false => throw new SponsorRefused('The logo is not in Base64.'),
            str_starts_with($content, self::PNG_SIGNATURE) => new self($content, 'png'),
            preg_match('~<svg[\s>]~', $content) === 1 => new self($content, 'svg'),
            default => throw new SponsorRefused('The logo has to be an SVG or a PNG file.'),
        };
    }

    public function hash(): string
    {
        return hash('sha256', $this->content);
    }
}
