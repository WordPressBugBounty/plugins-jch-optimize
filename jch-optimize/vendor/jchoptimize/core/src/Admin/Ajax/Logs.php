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

namespace JchOptimize\Core\Admin\Ajax;

use Exception;
use JchOptimize\Core\Admin\Json;
use JchOptimize\Core\Log\LogChannel;
use JchOptimize\Core\Log\LogManager;
use JchOptimize\Core\Log\LogReader;
use JchOptimize\Core\Log\LogThreshold;

use function array_map;
use function basename;
use function defined;
use function max;
use function min;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * The data behind the admin Logs page. The platform checks the administrator's permission and
 * request token before running it.
 *
 * Operations (the 'op' request variable; not 'action', which WordPress's admin-ajax.php uses to
 * choose the handler):
 * - channels: each log, with its size and when it was last written, and the Log level setting.
 * - entries: a page of the 'channel' log, newest first, at 'level' or more severe and containing
 *   'search'; 'offset' and 'limit' choose the page.
 * - clear: deletes the 'channel' log.
 */
class Logs extends Ajax
{
    private const MAX_LIMIT = 500;

    public function run(): Json
    {
        try {
            $logManager = $this->getContainer()->get(LogManager::class);

            return match ($this->input->getCmd('op', 'channels')) {
                'entries' => $this->entries($logManager),
                'clear' => $this->clear($logManager),
                default => $this->channels($logManager),
            };
        } catch (Exception $e) {
            return new Json(new Exception($e->getMessage(), $e->getCode() ?: 500));
        }
    }

    private function channels(LogManager $logManager): Json
    {
        return new Json([
            'level' => $logManager->threshold()->value,
            'channels' => array_map(function (LogChannel $channel) use ($logManager): array {
                $file = $logManager->file($channel);

                return [
                    'id' => $channel->value,
                    'label' => $channel->label(),
                    'description' => $channel->description(),
                    'file' => basename($file->path()),
                    'size' => $file->size(),
                    'modified' => $file->modified(),
                ];
            }, LogChannel::cases()),
        ]);
    }

    private function entries(LogManager $logManager): Json
    {
        $offset = max(0, $this->input->getInt('offset', 0));
        $limit = min(self::MAX_LIMIT, max(1, $this->input->getInt('limit', 100)));
        $level = LogThreshold::tryFrom($this->input->getCmd('level', 'debug'));

        if ($level === null || $level === LogThreshold::OFF) {
            $level = LogThreshold::DEBUG;
        }

        $result = (new LogReader($logManager->file($this->channel())))
            ->read($level, $this->input->getString('search', ''), $offset, $limit);

        return new Json([
            'entries' => $result->entries,
            'total' => $result->total,
            'offset' => $offset,
            'limit' => $limit,
        ]);
    }

    private function clear(LogManager $logManager): Json
    {
        $logManager->file($this->channel())->clear();

        return new Json(['cleared' => true]);
    }

    private function channel(): LogChannel
    {
        $channel = LogChannel::tryFrom($this->input->getCmd('channel', ''));

        if ($channel === null) {
            throw new Exception('Unknown log', 400);
        }

        return $channel;
    }
}
