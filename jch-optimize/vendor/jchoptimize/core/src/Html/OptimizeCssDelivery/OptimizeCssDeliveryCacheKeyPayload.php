<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2022 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\Html\OptimizeCssDelivery;

use JsonSerializable;

use function array_keys;
use function hash;
use function json_encode;
use function ksort;
use function sort;

defined('_JCH_EXEC') or die('Restricted access');

final class OptimizeCssDeliveryCacheKeyPayload implements JsonSerializable
{
    /**
     * @param array<string, mixed> $domSignature
     * @param array<string, mixed> $settingsSignature
     * @param array<string, mixed> $environmentSignature
     * @param array<string, string> $aggregateHashes
     */
    public function __construct(
        private string $phase,
        private string $cssContentsHash,
        private string $importsHash,
        private string $potentialAtRulesHash,
        private array $domSignature,
        private array $settingsSignature,
        private array $environmentSignature,
        private array $aggregateHashes = []
    ) {
    }

    /**
     * @return array<array-key, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->normalize([
            'version' => 2,
            'phase' => $this->phase,
            'cssContentsHash' => $this->cssContentsHash,
            'importsHash' => $this->importsHash,
            'potentialAtRulesHash' => $this->potentialAtRulesHash,
            'domSignature' => $this->domSignature,
            'settingsSignature' => $this->settingsSignature,
            'environmentSignature' => $this->environmentSignature,
            'aggregateHashes' => $this->aggregateHashes,
        ]);
    }

    /**
     * @return array<array-key, mixed>
     */
    public function __serialize(): array
    {
        return $this->jsonSerialize();
    }

    /**
     * @return non-empty-string
     */
    public function toCacheId(): string
    {
        return 'ocd_' . hash('sha256', json_encode($this, JSON_UNESCAPED_SLASHES) ?: '');
    }

    /**
     * @param array<array-key, mixed> $value
     * @return array<array-key, mixed>
     */
    private function normalize(array $value): array
    {
        ksort($value);

        foreach (array_keys($value) as $key) {
            if (is_array($value[$key])) {
                $value[$key] = $this->normalize($value[$key]);
            }
        }

        if ($this->isList($value)) {
            sort($value);
        }

        return $value;
    }

    /**
     * @param array<mixed> $value
     */
    private function isList(array $value): bool
    {
        if ($value === []) {
            return true;
        }

        return array_keys($value) === range(0, count($value) - 1);
    }
}
