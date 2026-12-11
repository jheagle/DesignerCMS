<?php

namespace Tests\Unit\Core\Entity;

use Core\DataTypes\Exceptions\ValueOutOfRangeException;
use Core\DataTypes\Numbers\Doubles\DecimalDt;
use Core\DataTypes\Numbers\Doubles\DoubleDt;
use Core\DataTypes\Numbers\Integers\IntDt;
use Core\DataTypes\Strings\StringDt;
use Core\DataTypes\Strings\VarCharDt;
use Core\Entity\Field;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Field: a column's name, DataType, default and flags.
 *
 * @package Tests\Unit\Core\Entity
 */
#[CoversClass(Field::class)]
#[Group('Unit')]
#[Group('Entity')]
class FieldTest extends TestCase
{
    /**
     * Given a number type and no length
     * When making the Field
     * Then it works (a null length used to replace the type's default and throw).
     */
    #[Test]
    final public function aNumberFieldNeedsNoLength(): void
    {
        $field = new Field('Quantity Ordered', IntDt::class, 7, null, Field::NOT_NULL | Field::UNSIGNED);
        $this->assertSame('quantity_ordered', $field->getName());
        $this->assertInstanceOf(IntDt::class, $field->getDataType());
        $this->assertSame(7, $field->getDefault());
        $this->assertTrue($field->hasAttr(Field::UNSIGNED));
    }

    /**
     * Given a primary key, and zero fill without unsigned
     * When making the Fields
     * Then the primary key is also required, and zero fill implies unsigned.
     */
    #[Test]
    final public function flagsImplyEachOther(): void
    {
        $this->assertTrue((new Field('id', IntDt::class, 0, null, Field::PRIMARY_KEY))->hasAttr(Field::REQUIRED));
        $this->assertTrue((new Field('n', IntDt::class, 0, 3, Field::ZERO_FILL))->hasAttr(Field::UNSIGNED));
    }

    /**
     * Given a Field read from the database, of a type without a DataType yet
     * When asking about its type
     * Then the exact SQL type is kept and it says it isn't fully supported; a plain Field is supported with no SQL type.
     */
    #[Test]
    final public function sqlTypeAndSupport(): void
    {
        $date = new Field('created', StringDt::class, '', null, Field::NOT_NULL, 'datetime', false);
        $this->assertSame('datetime', $date->getSqlType());
        $this->assertFalse($date->isTypeSupported());
        $plain = new Field('email', VarCharDt::class, '', 80);
        $this->assertNull($plain->getSqlType());
        $this->assertTrue($plain->isTypeSupported());
        $this->assertSame(Field::NOT_NULL, $plain->getAttributes());
    }

    /**
     * Given a null default (a nullable column defaulting to NULL)
     * When making the Field
     * Then the default stays null, while the DataType starts from its own empty value.
     */
    #[Test]
    final public function aNullDefaultStaysNull(): void
    {
        $text = new Field('nickname', VarCharDt::class, null, 30, 0);
        $this->assertNull($text->getDefault());
        $this->assertSame('', $text->getDataType()->getValue());
        $number = new Field('parent_id', IntDt::class, null, null, Field::UNSIGNED);
        $this->assertNull($number->getDefault());
        $this->assertSame(0, $number->getDataType()->getValue());
    }

    /**
     * Given a decimal Field with an SQL type
     * When it is made
     * Then its DataType has the column's precision and scale, and the default is held at that scale (DESI-54: every
     * decimal Field was (10,0)).
     */
    #[Test]
    final public function aDecimalTakesItsPrecisionAndScaleFromTheSqlType(): void
    {
        $price = new Field('price', DecimalDt::class, '12.5', attributes: Field::UNSIGNED, sqlType: 'decimal(8,2) unsigned');
        $this->assertSame(8, $price->getDataType()->getPrecision());
        $this->assertSame(2, $price->getDataType()->getScale());
        $this->assertSame('12.50', $price->getDefault());

        $whole = new Field('whole', DecimalDt::class, 7, sqlType: 'DECIMAL(5)');
        $this->assertSame(5, $whole->getDataType()->getPrecision(), 'decimal(5) is decimal(5,0)');
        $this->assertSame(0, $whole->getDataType()->getScale());

        $ratio = new Field('ratio', DoubleDt::class, '0.125', sqlType: 'double(6,3)');
        $this->assertSame('0.125', $ratio->getDefault(), 'the types built on DecimalDt too');
    }

    /**
     * Given a decimal Field with no (M,D) in its SQL type, or none at all
     * When it is made
     * Then its DataType keeps its own default, (10,0).
     */
    #[Test]
    final public function noPrecisionInTheSqlTypeKeepsTheDefault(): void
    {
        foreach ([null, 'decimal', 'double'] as $sqlType) {
            $dataType = (new Field('n', DecimalDt::class, 0, sqlType: $sqlType))->getDataType();
            $this->assertSame(10, $dataType->getPrecision(), (string)$sqlType);
            $this->assertSame(0, $dataType->getScale(), (string)$sqlType);
        }
    }

    /**
     * Given a decimal Field whose default doesn't fit the column's precision
     * When it is made
     * Then it throws, as MySQL would.
     */
    #[Test]
    final public function aDefaultPastTheColumnsPrecisionThrows(): void
    {
        $this->expectException(ValueOutOfRangeException::class);
        new Field('price', DecimalDt::class, '1234.5', sqlType: 'decimal(5,2)');
    }

    /**
     * Given a number Field that isn't a decimal
     * When its SQL type has a length in brackets
     * Then no precision or scale is passed (int(11) is a display width).
     */
    #[Test]
    final public function onlyDecimalsTakeAPrecision(): void
    {
        $this->assertSame(42, (new Field('id', IntDt::class, 42, sqlType: 'int(11)'))->getDefault());
    }
}
