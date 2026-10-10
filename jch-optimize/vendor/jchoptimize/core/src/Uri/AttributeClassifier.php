<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2026 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\Uri;

final class AttributeClassifier
{
    public const TYPE_ABSOLUTE = 'absolute';
    public const TYPE_NETWORK = 'network';
    public const TYPE_ROOT = 'root';
    public const TYPE_RELATIVE = 'relative';
    public const TYPE_DATA = 'data';
    public const TYPE_UNKNOWN = 'unknown';

    public static function classify(string &$value): string
    {
        $value = trim(html_entity_decode($value, ENT_QUOTES | ENT_HTML5));
        $value = (string)preg_replace('/[\t\r\n]+/', '', $value);

        if ($value === '') {
            return self::TYPE_UNKNOWN;
        }

        // Reject obvious HTML / template garbage
        if (preg_match('/[<>"\'`\x00-\x1F]/', $value)) {
            return self::TYPE_UNKNOWN;
        }

        // Data URIs
        if (str_starts_with($value, 'data:')) {
            return self::TYPE_DATA;
        }

        // Network-path reference (//example.com/foo)
        if (str_starts_with($value, '//')) {
            return self::TYPE_NETWORK;
        }

        // Absolute URI with scheme
        if (preg_match('#^[a-z][a-z0-9+\-.]*:#i', $value)) {
            return self::TYPE_ABSOLUTE;
        }

        // Root-relative
        if (str_starts_with($value, '/')) {
            return self::TYPE_ROOT;
        }

        // POSITIVE match for relative-path reference
        if (self::isValidRelativeReference($value)) {
            return self::TYPE_RELATIVE;
        }

        return self::TYPE_UNKNOWN;
    }

    private static function isValidRelativeReference(string $value): bool
    {
        // Must begin with allowed path char
        if (!preg_match('#^[A-Za-z0-9._~!$&\'()*+,;=:@%-]#', $value)) {
            return false;
        }

        // Entire string must match URI-safe character set
        return (bool)preg_match(
            '#^[A-Za-z0-9._~!$&\'()*+,;=:@%/\-?\#[\]\s]*$#',
            $value
        );
    }

    public static function isUriCandidate(string &$value): bool
    {
        return match (self::classify($value)) {
            AttributeClassifier::TYPE_ABSOLUTE,
            AttributeClassifier::TYPE_NETWORK,
            AttributeClassifier::TYPE_ROOT,
            AttributeClassifier::TYPE_RELATIVE => true,
            default => false
        };
    }
}
