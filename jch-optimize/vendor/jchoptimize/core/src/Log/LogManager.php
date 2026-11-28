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

use _JchOptimizeVendor\V91\Psr\Log\LoggerInterface;

use function defined;
use function rtrim;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * The one way JCH Optimize logs: a logger per channel, all writing to the platform's logs
 * folder and all filtered by the Log level setting.
 */
final class LogManager
{
    /** @var array<string, LoggerInterface> */
    private array $loggers = [];

    public function __construct(private string $directory, private LogThreshold $threshold)
    {
    }

    public function logger(LogChannel $channel): LoggerInterface
    {
        return $this->loggers[$channel->value] ??= new FileLogger($this->file($channel), $this->threshold);
    }

    public function file(LogChannel $channel): LogFile
    {
        return new LogFile(rtrim($this->directory, '/\\') . '/' . $channel->fileName());
    }

    public function threshold(): LogThreshold
    {
        return $this->threshold;
    }
}
