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

use _JchOptimizeVendor\V91\Psr\Log\AbstractLogger;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use JsonSerializable;
use Stringable;
use Throwable;

use function array_slice;
use function count;
use function defined;
use function get_debug_type;
use function get_resource_type;
use function is_array;
use function is_object;
use function is_resource;
use function is_scalar;
use function json_encode;
use function str_contains;
use function strtolower;
use function strtr;

use const DATE_ATOM;
use const JSON_INVALID_UTF8_SUBSTITUTE;
use const JSON_PARTIAL_OUTPUT_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * Writes one channel's records at or above the threshold to its file, one JSON object per line:
 * {"time": ISO 8601 UTC, "level": PSR-3 level, "message": "...", "context": {...}}.
 * `{placeholders}` in the message are replaced from the context, as PSR-3 describes. An exception
 * in the context's 'exception' key, or passed as the message, is kept with its stack trace.
 */
final class FileLogger extends AbstractLogger
{
    /** How deep, and how many items per level, a context array is kept. */
    private const MAX_DEPTH = 5;
    private const MAX_ITEMS = 100;

    public function __construct(private LogFile $file, private LogThreshold $threshold)
    {
    }

    /**
     * @param mixed $level
     * @param mixed $message
     * @param array<array-key, mixed> $context
     */
    public function log($level, $message, array $context = []): void
    {
        $level = is_string($level) || $level instanceof Stringable ? (string)$level : '';

        if (!$this->threshold->allows($level)) {
            return;
        }

        // Laminas's exception_callback and others pass the exception itself: its message is the
        // message, and the rest (with the stack trace) goes in the context, which the page collapses.
        if ($message instanceof Throwable) {
            $context += ['exception' => $message];
            $message = $message::class . ': ' . $message->getMessage();
        } elseif (is_scalar($message) || $message instanceof Stringable) {
            $message = (string)$message;
        } else {
            $message = '[' . get_debug_type($message) . ']';
        }

        if ($context !== [] && str_contains($message, '{')) {
            $message = $this->interpolate($message, $context);
        }

        $record = [
            'time' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.uP'),
            'level' => strtolower($level),
            'message' => $message,
        ];

        if ($context !== []) {
            $record['context'] = $this->normalize($context, 0);
        }

        $line = json_encode(
            $record,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
            | JSON_PARTIAL_OUTPUT_ON_ERROR
        );

        if ($line !== false) {
            $this->file->append($line);
        }
    }

    /**
     * @param array<array-key, mixed> $context
     */
    private function interpolate(string $message, array $context): string
    {
        $replacements = [];

        foreach ($context as $key => $value) {
            if ($value === null || is_scalar($value) || $value instanceof Stringable) {
                $replacements['{' . $key . '}'] = (string)$value;
            }
        }

        return strtr($message, $replacements);
    }

    private function normalize(mixed $value, int $depth): mixed
    {
        if ($value === null || is_scalar($value)) {
            return $value;
        }

        if ($value instanceof Throwable) {
            return [
                'class' => $value::class,
                'message' => $value->getMessage(),
                'code' => $value->getCode(),
                'file' => $value->getFile() . ':' . $value->getLine(),
                'trace' => $value->getTraceAsString(),
            ];
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format(DATE_ATOM);
        }

        if ($value instanceof JsonSerializable) {
            $value = $value->jsonSerialize();

            return is_array($value) ? $this->normalizeArray($value, $depth) : $this->normalize($value, $depth);
        }

        if ($value instanceof Stringable) {
            return (string)$value;
        }

        if (is_array($value)) {
            return $this->normalizeArray($value, $depth);
        }

        if (is_object($value)) {
            return '[object ' . $value::class . ']';
        }

        if (is_resource($value)) {
            return '[resource ' . get_resource_type($value) . ']';
        }

        return '[' . get_debug_type($value) . ']';
    }

    /**
     * @param array<array-key, mixed> $value
     * @return array<array-key, mixed>|string
     */
    private function normalizeArray(array $value, int $depth): array|string
    {
        if ($depth >= self::MAX_DEPTH) {
            return '[array(' . count($value) . ')]';
        }

        $normalized = [];

        foreach (array_slice($value, 0, self::MAX_ITEMS, true) as $key => $item) {
            $normalized[$key] = $this->normalize($item, $depth + 1);
        }

        if (count($value) > self::MAX_ITEMS) {
            $normalized['…'] = (count($value) - self::MAX_ITEMS) . ' more';
        }

        return $normalized;
    }
}
