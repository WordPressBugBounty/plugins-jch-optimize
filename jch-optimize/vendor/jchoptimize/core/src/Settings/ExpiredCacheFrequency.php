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

declare(strict_types=1);

namespace JchOptimize\Core\Settings;

/**
 * How often expired cache is deleted, where the platform has no scheduler of its own to set it in (WordPress). The
 * values are WP-Cron's recurrences. Joomla's is set on its scheduled task or CRON job instead.
 */
enum ExpiredCacheFrequency: string
{
    case Disabled = '0';
    case Hourly = 'hourly';
    case TwiceDaily = 'twicedaily';
    case Daily = 'daily';
}
