<?php

namespace Core\DataTypes\Numbers\Integers;

use Core\DataTypes\Exceptions\ValueOutOfRangeException;
use Core\DataTypes\Numbers\NumberDt;

class BigIntDt extends NumberDt
{
    /**
     * The lowest value, as an int when PHP's int holds it, else as text (BIGINT's lowest is past PHP_INT_MAX in size)
     */
    protected int|string $min;

    /**
     * The highest value, as an int when PHP's int holds it, else as text (unsigned BIGINT)
     */
    protected int|string $max;

    protected int $bits = 64;

    /**
     * The highest value as text, which sets the longest length
     */
    protected string $absoluteMax;

    /**
     * The largest magnitude a positive value can have, as digits
     */
    protected string $maxPositive;

    /**
     * The largest magnitude a negative value can have, as digits ('0' when unsigned)
     */
    protected string $maxNegative;

    public function __construct($value = 0, $settings = [])
    {
        parent::__construct(
            $value,
            array_merge(
                [
                    'length' => 0,
                    'isSigned' => true,
                    'primitiveType' => 'int',
                ],
                $settings
            )
        );
        self::setMin();
        self::setMax();
        // The length given, else the default (0): $settings is the unmerged input, so 'length' may be absent
        self::setLength($settings['length'] ?? 0);
        // From the value given, not $this->value: NumberDt already stored the magnitude there (the sign is kept in
        // isNegative), so setting it again from $this->value found no '-' and turned -1 into 1 (DESI-40)
        self::setValue($value);
    }

    /**
     * The lowest value
     *
     * @return int|string
     */
    public function getMin(): int|string
    {
        return $this->min;
    }

    /**
     * The highest value
     *
     * @return int|string
     */
    public function getMax(): int|string
    {
        return $this->max;
    }

    /**
     * The limits come from $bits, as digits, so they hold for every size and system (DESI-41): signed is
     * -2^(bits-1) to 2^(bits-1) - 1, unsigned is 0 to 2^bits - 1. The sign stays apart from the magnitude
     * (isNegative), as in MySQL's signed and unsigned.
     */
    protected function setMin()
    {
        $this->maxNegative = $this->isSigned ? self::powerOfTwo($this->bits - 1) : '0';
        $this->min = $this->maxNegative === '0' ? 0 : self::toIntIfItFits('-' . $this->maxNegative);
    }

    protected function setMax()
    {
        $this->maxPositive = self::minusOne(self::powerOfTwo($this->isSigned ? $this->bits - 1 : $this->bits));
        $this->max = self::toIntIfItFits($this->maxPositive);
        $this->absoluteMax = $this->maxPositive;
    }

    protected function setLength(int $length): int
    {
        if ($length < 0) {
            $length = 0;
        } elseif ($length > strlen((string)$this->absoluteMax)) {
            $length = (int)strlen((string)$this->absoluteMax);
        }
        $this->length = $length;
        return $this->length;
    }

    public function getValue(): mixed
    {
        return parent::getValue();
    }

    /**
     * Hold a whole number. A value past this type's limits, or a negative one for an unsigned type, throws (MySQL
     * strict mode, DESI-41) and leaves the old value. A magnitude PHP's int can't hold is kept as text.
     *
     * @param mixed $value
     *
     * @return int|string The magnitude stored (the sign is in isNegative)
     *
     * @throws ValueOutOfRangeException
     */
    public function setValue(mixed $value): int|string
    {
        $isNegative = str_contains((string)$value, '-');
        // Whole part only, as digits: the stored parts drop zeros inside long numbers, so they can't be compared
        $magnitude = ltrim(explode('.', (string)preg_replace($this->filter, '', (string)$value))[0], '0');
        $magnitude = $magnitude === '' ? '0' : $magnitude;
        $isNegative = $isNegative && $magnitude !== '0';
        $limit = $isNegative ? $this->maxNegative : $this->maxPositive;
        if (self::compareDigits($magnitude, $limit) > 0) {
            throw new ValueOutOfRangeException(
                sprintf(
                    '%s holds %s to %s; %s is out of range',
                    static::class,
                    $this->min,
                    $this->max,
                    $isNegative ? "-$magnitude" : $magnitude
                )
            );
        }

        $this->isNegative = $isNegative;
        $this->valueSplit = array_filter(
            parent::setPreservedValue($value),
            function ($key) {
                return $key >= 0;
            },
            ARRAY_FILTER_USE_KEY
        );

        return $this->value = self::toIntIfItFits($magnitude);
    }

    /**
     * Compare two whole numbers given as digits with no leading zeros: -1, 0 or 1
     *
     * @param string $a
     * @param string $b
     *
     * @return int
     */
    protected static function compareDigits(string $a, string $b): int
    {
        return strlen($a) <=> strlen($b) ?: strcmp($a, $b) <=> 0;
    }

    /**
     * Subtract one from a positive whole number given as digits
     *
     * @param string $digits
     *
     * @return string
     */
    protected static function minusOne(string $digits): string
    {
        $i = strlen($digits) - 1;
        while ($i > 0 && $digits[$i] === '0') {
            $digits[$i--] = '9';
        }
        $digits[$i] = (string)((int)$digits[$i] - 1);
        $digits = ltrim($digits, '0');

        return $digits === '' ? '0' : $digits;
    }

    /**
     * 2 to the power given, as digits (no int overflow at 2^63 and 2^64)
     *
     * @param int $exponent
     *
     * @return string
     */
    protected static function powerOfTwo(int $exponent): string
    {
        $digits = '1';
        for ($n = 0; $n < $exponent; ++$n) {
            $carry = 0;
            $doubled = '';
            for ($i = strlen($digits) - 1; $i >= 0; --$i) {
                $sum = (int)$digits[$i] * 2 + $carry;
                $doubled = ($sum % 10) . $doubled;
                $carry = intdiv($sum, 10);
            }
            $digits = $carry ? $carry . $doubled : $doubled;
        }

        return $digits;
    }

    /**
     * A whole number as an int when PHP's int holds it, else unchanged as text
     *
     * @param string $digits Digits, with a leading '-' if negative
     *
     * @return int|string
     */
    protected static function toIntIfItFits(string $digits): int|string
    {
        // Checked on the magnitude, as that's what is stored: PHP_INT_MIN stays text, its magnitude is past PHP_INT_MAX
        return self::compareDigits(ltrim($digits, '-'), (string)PHP_INT_MAX) > 0 ? $digits : (int)$digits;
    }

}
