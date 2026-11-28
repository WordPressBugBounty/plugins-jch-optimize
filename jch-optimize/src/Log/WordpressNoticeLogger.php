<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/wordpress-platform
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2021 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 * If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\WordPress\Log;

use _JchOptimizeVendor\V91\Psr\Log\AbstractLogger;
use _JchOptimizeVendor\V91\Psr\Log\LoggerInterface;
use _JchOptimizeVendor\V91\Psr\Log\LogLevel;

use function array_merge;
use function array_unique;
use function get_transient;
use function set_transient;

/**
 * Shows messages to the administrator as admin notices. Errors also go to the general log, so a failure the
 * administrator saw can still be found on the Logs page.
 */
class WordpressNoticeLogger extends AbstractLogger
{
    public function __construct(private ?LoggerInterface $logger = null)
    {
    }

    public function success(string $message, array $context = []): void
    {
        $this->log('success', $message, $context);
    }

    public function log($level, $message, array $context = array()): void
    {
        if ($level === LogLevel::ERROR) {
            $this->logger?->error($message, $context);
        }

        $messages = [
                ['message' => $message, 'type' => $level]
        ];

        /** @var array $existingMessages */
        if ($existingMessages = get_transient('jch-optimize_notices')) {
            $messages = array_merge($existingMessages, $messages);
        }

        set_transient('jch-optimize_notices', array_unique($messages), 60 * 5);
    }
}
