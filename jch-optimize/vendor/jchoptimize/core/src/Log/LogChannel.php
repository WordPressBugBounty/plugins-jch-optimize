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

use function defined;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * The logs JCH Optimize writes, one file each. The admin Logs page shows one panel per channel.
 * `LoggerInterface` in the container is the general channel; take any other from `LogManager`.
 */
enum LogChannel: string
{
    case GENERAL = 'general';
    case RECACHE = 'recache';
    case IMAGE_OPTIMIZATION = 'image-optimization';
    case OPTIMIZATION_RUN = 'optimization-run';

    public function label(): string
    {
        return match ($this) {
            self::GENERAL => 'General',
            self::RECACHE => 'Recache',
            self::IMAGE_OPTIMIZATION => 'Image optimization',
            self::OPTIMIZATION_RUN => 'AI optimization run',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::GENERAL => 'Optimizing pages, caching, CDN and Cloudflare, and anything else not logged elsewhere.',
            self::IMAGE_OPTIMIZATION => 'Image optimization runs, from the admin page or a CRON job, '
                . 'and restoring backed-up images.',
            self::RECACHE => 'Crawls that rebuild the page cache, from the admin page, the CLI or a scheduled task.',
            self::OPTIMIZATION_RUN => 'AI-assisted optimization runs: enrolling the site, each step, what was applied '
                . 'or rolled back, and anything the service refused.',
        };
    }

    /**
     * The file's name in the platform's logs folder. It ends in .php and starts with a line that
     * stops PHP, so the file can't be read over the web if that folder is public.
     */
    public function fileName(): string
    {
        return 'jch-optimize-' . $this->value . '.log.php';
    }
}
