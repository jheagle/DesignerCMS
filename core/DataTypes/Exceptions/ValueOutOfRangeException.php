<?php

namespace Core\DataTypes\Exceptions;

use RangeException;

/**
 * A value past what its DataType can hold (MySQL strict mode's "Out of range value"): the DataType rejects it rather
 * than clamping or wrapping it (DESI-41).
 *
 * @package Core\DataTypes\Exceptions
 */
class ValueOutOfRangeException extends RangeException
{
}
