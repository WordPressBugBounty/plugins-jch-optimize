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

namespace JchOptimize\Core\PageCache;

use function defined;
use function is_array;
use function is_string;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * A page in the page cache: its HTML and the headers sent with it
 */
final class CachedPage
{
    /**
     * @param list<ResponseHeader> $headers
     */
    public function __construct(
        public readonly string $body,
        public readonly array $headers = []
    ) {
    }

    /**
     * The page as the page cache storage holds it, or null when the entry isn't a page
     */
    public static function fromArray(mixed $data): ?self
    {
        if (!is_array($data) || !is_string($data['body'] ?? null)) {
            return null;
        }

        $headers = [];

        foreach (is_array($data['headers'] ?? null) ? $data['headers'] : [] as $header) {
            $responseHeader = ResponseHeader::fromMixed($header);

            if ($responseHeader !== null) {
                $headers[] = $responseHeader;
            }
        }

        return new self($data['body'], $headers);
    }

    public function withBody(string $body): self
    {
        return new self($body, $this->headers);
    }

    /**
     * The page as it's stored, which pages cached by earlier versions share
     *
     * @return array{body: string, headers: list<array{name: string, value: string}>}
     */
    public function toArray(): array
    {
        $headers = [];

        foreach ($this->headers as $header) {
            $headers[] = ['name' => $header->name, 'value' => $header->value];
        }

        return ['body' => $this->body, 'headers' => $headers];
    }
}
