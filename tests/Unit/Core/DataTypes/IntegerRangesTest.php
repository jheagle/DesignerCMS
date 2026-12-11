<?php

namespace Tests\Unit\Core\DataTypes;

use Core\DataTypes\Exceptions\ValueOutOfRangeException;
use Core\DataTypes\Numbers\Integers\BigIntDt;
use Core\DataTypes\Numbers\Integers\IntDt;
use Core\DataTypes\Numbers\Integers\MediumIntDt;
use Core\DataTypes\Numbers\Integers\SmallIntDt;
use Core\DataTypes\Numbers\Integers\TinyIntDt;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Each integer type holds MySQL's range for its size (DESI-41: they all had the 64-bit range), and rejects anything
 * past it, like MySQL strict mode.
 *
 * @package Tests\Unit\Core\DataTypes
 */
#[Group('Unit')]
#[Group('DataType')]
class IntegerRangesTest extends TestCase
{
    /**
     * Each type with its signed and unsigned limits (MySQL's), as digits: some don't fit PHP's int on a 32-bit system,
     * where a literal would become a float.
     *
     * @return array
     */
    public static function limits(): array
    {
        return [
            'TinyIntDt' => [TinyIntDt::class, '-128', '127', '255'],
            'SmallIntDt' => [SmallIntDt::class, '-32768', '32767', '65535'],
            'MediumIntDt' => [MediumIntDt::class, '-8388608', '8388607', '16777215'],
            'IntDt' => [IntDt::class, '-2147483648', '2147483647', '4294967295'],
            'BigIntDt' => [BigIntDt::class, '-9223372036854775808', '9223372036854775807', '18446744073709551615'],
        ];
    }

    /**
     * A value as a DataType holds it: an int when its magnitude fits this system's int, else text (so on a 32-bit
     * system, IntDt's lowest and the unsigned IntDt's highest are text too)
     *
     * @param string $digits
     *
     * @return int|string
     */
    private static function held(string $digits): int|string
    {
        $magnitude = ltrim($digits, '-');
        $fits = strlen($magnitude) < strlen((string)PHP_INT_MAX)
            || (strlen($magnitude) === strlen((string)PHP_INT_MAX) && strcmp($magnitude, (string)PHP_INT_MAX) <= 0);

        return $fits ? (int)$digits : $digits;
    }

    /**
     * The value one past a limit given as digits
     *
     * @param string $limit
     *
     * @return string
     */
    private static function onePast(string $limit): string
    {
        $negative = str_starts_with($limit, '-');
        $digits = ltrim($limit, '-');
        $i = strlen($digits) - 1;
        while ($i >= 0 && $digits[$i] === '9') {
            $digits[$i--] = '0';
        }
        $digits = $i < 0 ? '1' . $digits : substr_replace($digits, (string)((int)$digits[$i] + 1), $i, 1);

        return ($negative ? '-' : '') . $digits;
    }

    /**
     * Given a signed integer type
     * When it is made with its lowest and highest values
     * Then it holds them, and its min and max say so.
     */
    #[Test]
    #[DataProvider('limits')]
    final public function signedHoldsBothEdges(string $type, string $min, string $max, string $unsignedMax): void
    {
        $this->assertSame(self::held($min), (new $type($min))->getValue());
        $this->assertSame(self::held($max), (new $type($max))->getValue());
        $this->assertSame(self::held($min), (new $type())->getMin());
        $this->assertSame(self::held($max), (new $type())->getMax());
    }

    /**
     * Given a signed integer type
     * When it is given one past either edge
     * Then it throws.
     */
    #[Test]
    #[DataProvider('limits')]
    final public function signedRejectsOnePastEitherEdge(string $type, string $min, string $max, string $unsignedMax): void
    {
        foreach ([self::onePast($min), self::onePast($max)] as $value) {
            try {
                new $type($value);
                $this->fail("$type took $value");
            } catch (ValueOutOfRangeException $error) {
                $this->assertStringContainsString($value, $error->getMessage());
            }
        }
    }

    /**
     * Given an unsigned integer type
     * When it is made with 0 and its highest value
     * Then it holds them, and its min and max say so.
     */
    #[Test]
    #[DataProvider('limits')]
    final public function unsignedHoldsBothEdges(string $type, string $min, string $max, string $unsignedMax): void
    {
        $unsigned = ['isSigned' => false];
        $this->assertSame(0, (new $type(0, $unsigned))->getValue());
        $this->assertSame(self::held($unsignedMax), (new $type($unsignedMax, $unsigned))->getValue());
        $this->assertSame(0, (new $type(0, $unsigned))->getMin());
        $this->assertSame(self::held($unsignedMax), (new $type(0, $unsigned))->getMax());
    }

    /**
     * Given an unsigned integer type
     * When it is given a negative, or one past its highest value
     * Then it throws (MySQL strict mode; it used to keep the magnitude, -1 -> 1).
     */
    #[Test]
    #[DataProvider('limits')]
    final public function unsignedRejectsNegativesAndOnePastTheTop(string $type, string $min, string $max, string $unsignedMax): void
    {
        foreach (['-1', self::onePast($unsignedMax)] as $value) {
            try {
                new $type($value, ['isSigned' => false]);
                $this->fail("unsigned $type took $value");
            } catch (ValueOutOfRangeException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * Given an unsigned type
     * When it is given negative zero
     * Then it holds 0: zero has no sign.
     */
    #[Test]
    final public function negativeZeroIsZero(): void
    {
        $number = new TinyIntDt('-0', ['isSigned' => false]);
        $this->assertSame(0, $number->getValue());
        $this->assertFalse($number->getIsNegative());
    }

    /**
     * Given a value already set
     * When it is changed to one out of range
     * Then it throws and keeps the old value and sign.
     */
    #[Test]
    final public function aRejectedChangeKeepsTheOldValue(): void
    {
        $number = new TinyIntDt(-5);
        $this->expectException(ValueOutOfRangeException::class);
        try {
            $number->setValue(200);
        } finally {
            $this->assertSame(-5, $number->getValue());
        }
    }

    /**
     * Given a number with zeros inside it, longer than PHP's int
     * When an unsigned BigIntDt holds it
     * Then every digit is kept (the stored parts drop zeros at the start of a part).
     */
    #[Test]
    final public function zerosInsideALongNumberAreKept(): void
    {
        $this->assertSame('10000000000000000005', (new BigIntDt('10000000000000000005', ['isSigned' => false]))->getValue());
    }
}
