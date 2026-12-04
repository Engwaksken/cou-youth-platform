<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Payments;

use App\Services\Payments\PhoneNumberNormalizer;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PhoneNumberNormalizerTest extends TestCase
{
    #[DataProvider('ugandaNumbers')]
    public function test_it_normalises_uganda_mobile_numbers(string $input, string $expected): void
    {
        $normalizer = new PhoneNumberNormalizer();

        $this->assertSame($expected, $normalizer->normalise($input, 'UG'));
    }

    public static function ugandaNumbers(): array
    {
        return [
            'local leading zero' => ['0772123456', '256772123456'],
            'local with spaces' => ['0772 123 456', '256772123456'],
            'local with dashes' => ['0772-123-456', '256772123456'],
            'local without zero' => ['772123456', '256772123456'],
            'international digits' => ['256772123456', '256772123456'],
            'international formatted' => ['+256 772 123 456', '256772123456'],
            'international with brackets' => ['(+256) 772-123456', '256772123456'],
            'double zero prefix' => ['00256772123456', '256772123456'],
            'country code with trunk zero' => ['+256 0772 123456', '256772123456'],
            'country code with trunk zero digits' => ['2560772123456', '256772123456'],
            'airtel number' => ['0752 123456', '256752123456'],
            'surrounding spaces' => ['  0701123456 ', '256701123456'],
        ];
    }

    #[DataProvider('badNumbers')]
    public function test_it_rejects_numbers_that_are_not_ugandan_mobiles(string $input): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new PhoneNumberNormalizer())->normalise($input, 'UG');
    }

    public static function badNumbers(): array
    {
        return [
            'empty' => [''],
            'too short' => ['123'],
            'one digit missing' => ['077212345'],
            'one digit extra' => ['07721234567'],
            'landline' => ['0414 123456'],
            'letters only' => ['call me'],
        ];
    }

    public function test_it_formats_the_number_the_way_each_provider_wants(): void
    {
        $normalizer = new PhoneNumberNormalizer();

        $this->assertSame('256772123456', $normalizer->format('0772 123456', 'UG', PhoneNumberNormalizer::INTERNATIONAL));
        $this->assertSame('772123456', $normalizer->format('+256 772 123456', 'UG', PhoneNumberNormalizer::NATIONAL));
        $this->assertSame('0772123456', $normalizer->format('256772123456', 'UG', PhoneNumberNormalizer::LOCAL));
        $this->assertSame('256772123456', $normalizer->format('772123456', 'UG', 'something-else'));

        $this->assertSame('254712345678', $normalizer->normalise('0712 345678', 'KE'));
        $this->assertSame('712345678', $normalizer->format('+254712345678', 'KE', PhoneNumberNormalizer::NATIONAL));
    }

    public function test_url_gateways_get_the_standard_number_or_what_was_typed(): void
    {
        $this->assertSame('256772123456', PhoneNumberNormalizer::forProvider('0772 123456', []));
        $this->assertSame('0772123456', PhoneNumberNormalizer::forProvider('+256772123456', ['phone_format' => 'local']));
        $this->assertSame('12', PhoneNumberNormalizer::forProvider('12', []));
        $this->assertNull(PhoneNumberNormalizer::forProvider('', []));
    }
}
