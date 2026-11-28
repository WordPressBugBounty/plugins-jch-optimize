<?php

namespace _JchOptimizeVendor\V91;

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
if (\PHP_VERSION_ID < 80300) {
    class DateMalformedIntervalStringException extends \_JchOptimizeVendor\V91\DateException
    {
    }
    \class_alias('_JchOptimizeVendor\V91\DateMalformedIntervalStringException', 'DateMalformedIntervalStringException', \false);
}
