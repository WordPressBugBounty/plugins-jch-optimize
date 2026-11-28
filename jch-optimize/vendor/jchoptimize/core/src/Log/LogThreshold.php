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

namespace JchOptimize\Core\Log;

use _JchOptimizeVendor\V91\Psr\Log\InvalidArgumentException;
use _JchOptimizeVendor\V91\Psr\Log\LogLevel;

use function defined;
use function is_string;
use function strtolower;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * The least severe level that is still written (the Log level setting), or OFF to write nothing.
 * A threshold lets through its own level and every more severe one, so NOTICE passes WARNING.
 */
enum LogThreshold: string
{
    case OFF = 'off';
    case ERROR = 'error';
    case WARNING = 'warning';
    case INFO = 'info';
    case DEBUG = 'debug';

    /** RFC 5424 severities: lower is more severe. */
    private const SEVERITIES = [
        LogLevel::EMERGENCY => 0,
        LogLevel::ALERT => 1,
        LogLevel::CRITICAL => 2,
        LogLevel::ERROR => 3,
        LogLevel::WARNING => 4,
        LogLevel::NOTICE => 5,
        LogLevel::INFO => 6,
        LogLevel::DEBUG => 7,
    ];

    /**
     * The setting's value, or WARNING for an empty or unknown one.
     */
    public static function fromSetting(mixed $value): self
    {
        return (is_string($value) ? self::tryFrom(strtolower($value)) : null) ?? self::WARNING;
    }

    /**
     * The severity of a PSR-3 level.
     *
     * @throws InvalidArgumentException For a level PSR-3 doesn't define, as PSR-3 requires.
     */
    public static function severity(mixed $level): int
    {
        $severity = is_string($level) ? (self::SEVERITIES[strtolower($level)] ?? null) : null;

        if ($severity === null) {
            throw new InvalidArgumentException('Unknown log level');
        }

        return $severity;
    }

    public function allows(string $level): bool
    {
        return $this !== self::OFF && self::severity($level) <= self::severity($this->value);
    }
}
