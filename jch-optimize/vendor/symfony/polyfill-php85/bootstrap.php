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
use _JchOptimizeVendor\V91\Symfony\Polyfill\Php85 as p;

if (\PHP_VERSION_ID >= 80500) {
    return;
}
if (!\function_exists('_JchOptimizeVendor\V91\get_error_handler')) {
    function get_error_handler(): ?callable
    {
        return p\Php85::get_error_handler();
    }
}
if (!\function_exists('_JchOptimizeVendor\V91\get_exception_handler')) {
    function get_exception_handler(): ?callable
    {
        return p\Php85::get_exception_handler();
    }
}
if (!\function_exists('_JchOptimizeVendor\V91\array_first')) {
    function array_first(array $array)
    {
        return p\Php85::array_first($array);
    }
}
if (!\function_exists('_JchOptimizeVendor\V91\array_last')) {
    function array_last(array $array)
    {
        return p\Php85::array_last($array);
    }
}
if (\extension_loaded('intl') && !\function_exists('_JchOptimizeVendor\V91\locale_is_right_to_left')) {
    function locale_is_right_to_left(string $locale): bool
    {
        return p\Php85::locale_is_right_to_left($locale);
    }
}
if (\PHP_VERSION_ID >= 80000) {
    require __DIR__ . '/bootstrap80.php';
    return;
}
if (!\class_exists('ValueError', \false)) {
    class ValueError extends \Error
    {
    }
    \class_alias('_JchOptimizeVendor\V91\ValueError', 'ValueError', \false);
}
if (\extension_loaded('intl') && !\function_exists('_JchOptimizeVendor\V91\grapheme_levenshtein')) {
    function grapheme_levenshtein(string $string1, string $string2, ?int $insertion_cost = 1, ?int $replacement_cost = 1, ?int $deletion_cost = 1, string $locale = '')
    {
        return p\Php85::grapheme_levenshtein($string1, $string2, (int) $insertion_cost, (int) $replacement_cost, (int) $deletion_cost, $locale);
    }
}
