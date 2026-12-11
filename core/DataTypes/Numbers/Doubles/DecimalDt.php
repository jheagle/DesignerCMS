<?php

namespace Core\DataTypes\Numbers\Doubles;

use Core\DataTypes\Exceptions\ValueOutOfRangeException;
use Core\DataTypes\Numbers\NumberDt;

/**
 * Class DecimalDt
 *
 * @package Core\DataTypes\Numbers
 */
class DecimalDt extends NumberDt
{

    protected int $precision;

    protected int $scale;

    /**
     *
     * @param mixed $value A number, or its digits as text (an int type here cut the fraction off: DESI-42)
     * @param array $settings
     */
    public function __construct(mixed $value = 0, array $settings = [])
    {
        parent::__construct($value, $settings);
        $settings = array_merge(
            [
                // MySQL's DECIMAL default: DECIMAL is DECIMAL(10,0) (DESI-42)
                'precision' => 10,
                'scale' => 0,
                'length' => 0,
                'isSigned' => true,
            ],
            $settings
        );
        self::setPrecision($settings['precision']);
        self::setScale($settings['scale']);
        // From the value given, not $this->value, which already holds the magnitude: setting it again lost the sign
        self::setValue($value);
    }

    /**
     * The most digits held, both sides of the point together
     *
     * @return int
     */
    public function getPrecision(): int
    {
        return $this->precision;
    }

    /**
     * The digits held after the point
     *
     * @return int
     */
    public function getScale(): int
    {
        return $this->scale;
    }

    /**
     *
     * @param int $precision
     */
    protected function setPrecision(int $precision)
    {
        if ($precision < 0) {
            $precision = 0;
        } elseif ($precision > 65) {
            $precision = 65;
        }
        $this->precision = $precision;
    }

    /**
     *
     * @param int $scale
     */
    protected function setScale(int $scale)
    {
        if ($scale < 0) {
            $scale = 0;
        } elseif ($scale > $this->precision) {
            $scale = $this->precision;
        } elseif ($scale > 65) {
            $scale = 65;
        }
        $this->scale = $scale;
    }

    /**
     *
     * @return number
     */
    public function getValue(): mixed
    {
        return parent::getValue();
    }

    /**
     * Hold a decimal, worked on as digits on each side of the point, so nothing is lost to PHP's int or float
     * (DESI-42, as MySQL's DECIMAL in strict mode):
     * - a fraction longer than the scale is rounded half away from zero (12.756 at scale 2 is 12.76), carrying into
     *   the whole part;
     * - a whole part longer than precision - scale, or a negative for an unsigned type, throws and leaves the old
     *   value.
     * Held as text, padded to the scale as MySQL shows it (12.5 at scale 2 is '12.50'); at scale 0 there is no
     * point ('123').
     *
     * @param mixed $value
     *
     * @return int|string The magnitude stored (the sign is in isNegative)
     *
     * @throws ValueOutOfRangeException
     */
    public function setValue(mixed $value): int|string
    {
        $text = self::withoutExponent(trim((string)$value));
        $isNegative = str_starts_with($text, '-');
        [$whole, $fraction] = array_pad(explode('.', (string)preg_replace($this->filter, '', $text), 2), 2, '');
        $fraction = str_replace('.', '', $fraction);
        $whole = ltrim($whole, '0');

        if (strlen($fraction) > $this->scale) {
            $roundUp = $fraction[$this->scale] >= '5';
            $fraction = substr($fraction, 0, $this->scale);
            if ($roundUp) {
                // Add one at the last kept digit, carrying through the fraction into the whole part
                $digits = self::plusOne($whole . $fraction);
                $whole = ltrim(substr($digits, 0, strlen($digits) - $this->scale), '0');
                $fraction = substr($digits, strlen($digits) - $this->scale);
            }
        }

        $isZero = trim($whole . $fraction, '0') === '';
        $isNegative = $isNegative && !$isZero;
        $wholeDigits = $this->precision - $this->scale;
        if (strlen($whole) > $wholeDigits || ($isNegative && !$this->isSigned)) {
            throw new ValueOutOfRangeException(
                sprintf(
                    '%s(%d,%d)%s holds up to %d digits before the point; %s%s.%s is out of range',
                    static::class,
                    $this->precision,
                    $this->scale,
                    $this->isSigned ? '' : ' unsigned',
                    $wholeDigits,
                    $isNegative ? '-' : '',
                    $whole === '' ? '0' : $whole,
                    $fraction === '' ? '0' : $fraction
                )
            );
        }

        $magnitude = ($whole === '' ? '0' : $whole) . ($this->scale === 0 ? '' : '.' . str_pad($fraction, $this->scale, '0'));
        $this->isNegative = $isNegative;
        // The parts too, for getValueSplit(): they drop zeros at the start of a part, so the value isn't read from them
        parent::setPreservedValue($magnitude);

        return $this->value = $magnitude;
    }

    /**
     * Add one to a whole number given as digits ('' is 0)
     *
     * @param string $digits
     *
     * @return string
     */
    protected static function plusOne(string $digits): string
    {
        $i = strlen($digits) - 1;
        while ($i >= 0 && $digits[$i] === '9') {
            $digits[$i--] = '0';
        }

        return $i < 0 ? '1' . $digits : substr_replace($digits, (string)((int)$digits[$i] + 1), $i, 1);
    }

    /**
     * Write a number given with an exponent (1.5E-7, as PHP writes small and large floats) as plain digits;
     * anything else is returned unchanged
     *
     * @param string $text
     *
     * @return string
     */
    protected static function withoutExponent(string $text): string
    {
        if (!preg_match('/^([+-]?)(\d*)(?:\.(\d*))?e([+-]?\d+)$/i', $text, $parts)) {
            return $text;
        }
        [, $sign, $whole, $fraction, $exponent] = $parts;
        $digits = $whole . $fraction;
        $point = strlen($whole) + (int)$exponent;
        if ($point <= 0) {
            return $sign . '0.' . str_repeat('0', -$point) . $digits;
        }
        if ($point >= strlen($digits)) {
            return $sign . str_pad($digits, $point, '0');
        }

        return $sign . substr($digits, 0, $point) . '.' . substr($digits, $point);
    }

}
