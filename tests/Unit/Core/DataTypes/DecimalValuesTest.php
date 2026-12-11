<?php

namespace Tests\Unit\Core\DataTypes;

use Core\DataTypes\Exceptions\ValueOutOfRangeException;
use Core\DataTypes\Numbers\Doubles\DecimalDt;
use Core\DataTypes\Numbers\Doubles\DoubleDt;
use Core\DataTypes\Numbers\Doubles\FloatDt;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Decimals keep their fraction and follow MySQL's DECIMAL in strict mode (DESI-42): DecimalDt's constructor took an
 * int, so 12.75 became 12; zeros at the start of the fraction were dropped (12.05 became 12.5); a fraction past the
 * scale was cut, not rounded; and a whole part past precision - scale lost its top digits (123 at (2,0) became 23).
 *
 * @package Tests\Unit\Core\DataTypes
 */
#[Group('Unit')]
#[Group('DataType')]
class DecimalValuesTest extends TestCase
{
    /**
     * The decimal types: DoubleDt and FloatDt extend DecimalDt.
     *
     * @return array
     */
    public static function decimalTypes(): array
    {
        return [
            'DecimalDt' => [DecimalDt::class],
            'DoubleDt' => [DoubleDt::class],
            'FloatDt' => [FloatDt::class],
        ];
    }

    /**
     * Given a decimal type
     * When it is made with a fraction, as text or as a float
     * Then it keeps the fraction, zeros and sign included.
     */
    #[Test]
    #[DataProvider('decimalTypes')]
    final public function theFractionIsKept(string $type): void
    {
        $this->assertSame('12.75', (new $type('12.75'))->getValue());
        $this->assertSame('12.75', (new $type(12.75))->getValue());
        $this->assertSame('-2.5', (new $type('-2.5'))->getValue());
        $this->assertSame('12.05', (new $type('12.05'))->getValue());
        $this->assertSame('-0.001', (new $type('-0.001'))->getValue());
        $this->assertSame('0.5', (new $type('.5'))->getValue());
    }

    /**
     * Rounding to the scale, half away from zero: value, precision, scale, held.
     *
     * @return array
     */
    public static function rounding(): array
    {
        return [
            'up' => ['12.756', 5, 2, '12.76'],
            'down' => ['12.754', 5, 2, '12.75'],
            'half up' => ['12.755', 5, 2, '12.76'],
            'half away from zero, negative' => ['-12.755', 5, 2, '-12.76'],
            'carries into the whole part' => ['99.995', 5, 2, '100.00'],
            'to scale 0' => ['2.5', 3, 0, '3'],
            'negative to scale 0' => ['-2.5', 3, 0, '-3'],
            'a negative that rounds to zero has no sign' => ['-0.004', 5, 2, '0.00'],
            'at the scale, unchanged' => ['1.23', 5, 2, '1.23'],
        ];
    }

    /**
     * Given a fraction longer than the scale
     * When a DecimalDt holds it
     * Then it is rounded half away from zero, like MySQL.
     */
    #[Test]
    #[DataProvider('rounding')]
    final public function aLongFractionIsRounded(string $value, int $precision, int $scale, string $held): void
    {
        $this->assertSame($held, (new DecimalDt($value, ['precision' => $precision, 'scale' => $scale]))->getValue());
    }

    /**
     * Given a precision and scale
     * When a value fills every digit before the point
     * Then it is held.
     */
    #[Test]
    final public function theLongestWholePartFits(): void
    {
        $settings = ['precision' => 5, 'scale' => 2];
        $this->assertSame('999.99', (new DecimalDt('999.99', $settings))->getValue());
        $this->assertSame('-999.99', (new DecimalDt('-999.99', $settings))->getValue());
        $this->assertSame('123', (new DecimalDt(123, ['precision' => 3, 'scale' => 0]))->getValue());
    }

    /**
     * Values past the limits: value, settings.
     *
     * @return array
     */
    public static function outOfRange(): array
    {
        return [
            'whole part too long' => ['1234', ['precision' => 5, 'scale' => 2]],
            'negative whole part too long' => ['-1234', ['precision' => 5, 'scale' => 2]],
            'rounds past the limit' => ['999.995', ['precision' => 5, 'scale' => 2]],
            'no room before the point' => ['123', ['precision' => 2, 'scale' => 0]],
            'negative when unsigned' => ['-1.5', ['isSigned' => false]],
        ];
    }

    /**
     * Given a value past a decimal's limits
     * When a DecimalDt is given it
     * Then it throws (MySQL strict mode), where it used to drop the top digits.
     */
    #[Test]
    #[DataProvider('outOfRange')]
    final public function pastTheLimitsThrows(string $value, array $settings): void
    {
        $this->expectException(ValueOutOfRangeException::class);
        new DecimalDt($value, $settings);
    }

    /**
     * Given a value already set
     * When it is changed to one out of range
     * Then it throws and keeps the old value and sign.
     */
    #[Test]
    final public function aRejectedChangeKeepsTheOldValue(): void
    {
        $decimal = new DecimalDt('-1.5', ['precision' => 3, 'scale' => 1]);
        $this->expectException(ValueOutOfRangeException::class);
        try {
            $decimal->setValue('123.4');
        } finally {
            $this->assertSame('-1.5', $decimal->getValue());
        }
    }

    /**
     * Given floats PHP writes with an exponent
     * When a DecimalDt holds them
     * Then they are read as plain digits.
     */
    #[Test]
    final public function exponentsAreReadAsDigits(): void
    {
        $this->assertSame('0.00000015', (new DecimalDt(1.5e-7))->getValue());
        $this->assertSame('-0.00000015', (new DecimalDt('-1.5E-7'))->getValue());
        $this->assertSame('1500000000000.0', (new DecimalDt('1.5e12'))->getValue());
    }
}
