<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2023 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core;

use JchOptimize\Core\Platform\PathsInterface;
use RuntimeException;
use Throwable;

use function array_reverse;
use function array_slice;
use function file_exists;
use function implode;
use function is_resource;
use function preg_match;
use function preg_match_all;
use function preg_quote;
use function preg_replace;
use function strlen;
use function substr;
use function substr_replace;

use const PHP_EOL;
use const PREG_OFFSET_CAPTURE;
use const PREG_SET_ORDER;

abstract class Htaccess
{
    /**
     * @param array{string, string} $lineDelimiters The lines that start and end the section
     * @throws Throwable
     */
    public static function updateHtaccess(
        PathsInterface $pathsUtils,
        string $directives,
        array $lineDelimiters,
        string $position = 'prepend'
    ): bool {
        $file = self::getHtaccessFile($pathsUtils);

        if (!file_exists($file)) {
            throw new Exception\FileNotFoundException('Htaccess file doesn\'t exist');
        }

        return self::withLockedHtaccess(
            $file,
            [self::class, 'updateHtaccessContent'],
            $lineDelimiters,
            $directives,
            $position
        );
    }

    /**
     * @param array{string, string} $delimiters
     */
    private static function updateHtaccessContent(
        string $existingContents,
        array $delimiters,
        string $directives,
        string $position
    ): string {
        $delimitedContent = $delimiters[0] . PHP_EOL . $directives . PHP_EOL . $delimiters[1];

        $inPlace = self::replaceInPlace($existingContents, $delimiters, $delimitedContent);

        if ($inPlace !== null) {
            return $inPlace;
        }

        $cleanedContents = $existingContents;

        switch ($position) {
            case 'append':
                $updatedContents = $cleanedContents . PHP_EOL . PHP_EOL . $delimitedContent;
                break;
            case 'prepend':
                $updatedContents = $delimitedContent . PHP_EOL . PHP_EOL . $cleanedContents;
                break;
            default:
                //If neither 'append' not 'prepend' specified, $position should contain a marker in
                //the htaccess file that if existing, the content will be appended to, otherwise,
                //it is prepended to the file
                $positionRegex = preg_quote($position, "#") . '\s*?[\r\n]?';

                if (preg_match('#' . $positionRegex . '#', $cleanedContents)) {
                    $updatedContents = preg_replace(
                        '#' . $positionRegex . '#',
                        '\0' . PHP_EOL . PHP_EOL . $delimitedContent . PHP_EOL,
                        $cleanedContents
                    );
                } else {
                    $updatedContents = $delimitedContent . PHP_EOL . PHP_EOL . $cleanedContents;
                }
        }

        if ($updatedContents === null) {
            return $existingContents;
        }

        return $updatedContents;
    }

    /**
     * A section already in the file is updated where it is, so a site owner can move it (into the custom rules of a
     * security extension that writes .htaccess itself, such as Admin Tools) and keep it there: the file changes only
     * when the section's contents do. Any other copy of the section is removed.
     *
     * @param array{string, string} $delimiters
     * @return string|null Null when the section isn't in the file
     */
    private static function replaceInPlace(string $existingContents, array $delimiters, string $delimitedContent): ?string
    {
        $section = '#' . preg_quote($delimiters[0], '#') . '.*?' . preg_quote($delimiters[1], '#') . '#s';

        if (!preg_match($section, $existingContents, $match, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        [$found, $offset] = $match[0];
        $end = $offset + strlen($found);

        return substr($existingContents, 0, $offset)
            . $delimitedContent
            . self::cleanHtaccessContents(substr($existingContents, $end), $delimiters);
    }

    /**
     * Will remove the target section from the htaccess file
     *
     * @param array{string, string} $lineDelimiters The lines that start and end the section
     * @throws Throwable
     */
    public static function cleanHtaccess(PathsInterface $pathsUtils, array $lineDelimiters): void
    {
        $file = self::getHtaccessFile($pathsUtils);

        if (file_exists($file)) {
            self::withLockedHtaccess($file, [self::class, 'cleanHtaccessContents'], $lineDelimiters);
        }
    }

    /**
     * @param array{string, string} $delimiters
     */
    private static function cleanHtaccessContents(string $existingContents, array $delimiters): string
    {
        $delimiter0 = preg_quote($delimiters[0], '#');
        $delimiter1 = preg_quote($delimiters[1], '#');
        // The section with the line breaks around it, some of which updateHtaccessContent() added with it
        $regex = "#(?<before>\R*)[ \t]*{$delimiter0}.*?{$delimiter1}[ \t]*(?<after>\R*)#s";

        if (!preg_match_all($regex, $existingContents, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            return $existingContents;
        }

        $cleaned = $existingContents;

        // From the last section back, so the offsets of the ones before it still hold
        foreach (array_reverse($matches) as $match) {
            [$section, $offset] = $match[0];
            $before = self::lineBreaks($match['before'][0]);
            $after = self::lineBreaks($match['after'][0]);
            $atStart = $offset === 0;
            $atEnd = $offset + strlen($section) === strlen($existingContents);

            // Remove the line breaks that were added with the section, so the file is left as it was before
            $replacement = match (true) {
                $atStart && $atEnd => '',
                // Prepended: the section was followed by two line breaks
                $atStart => implode('', array_slice($after, 2)),
                // Appended: the section was preceded by two line breaks
                $atEnd => implode('', array_slice($before, 2)),
                // After a marker: the section was preceded by two line breaks and followed by one. The rules on
                // either side stay on lines of their own.
                default => implode('', array_slice($before, 2)) . implode('', array_slice($after, 1))
                    ?: ($before[0] ?? $after[0] ?? PHP_EOL),
            };

            $cleaned = substr_replace($cleaned, $replacement, $offset, strlen($section));
        }

        return $cleaned;
    }

    /**
     * @return list<string>
     */
    private static function lineBreaks(string $lineBreaks): array
    {
        preg_match_all('/\R/', $lineBreaks, $matches);

        return $matches[0];
    }

    /**
     * @param array{string, string} $delimiters
     * @throws Throwable
     */
    private static function withLockedHtaccess(
        string $file,
        callable $callback,
        array $delimiters,
        ?string $directives = null,
        ?string $position = null
    ): bool {
        $fp = fopen($file, 'c+');
        if ($fp === false) {
            throw new Exception\FileNotFoundException('Htaccess File not writable');
        }

        try {
            if (!flock($fp, LOCK_EX)) {
                throw new RuntimeException('Could not lock .htaccess for writing');
            }

            // Read *after* lock
            rewind($fp);
            $contents = stream_get_contents($fp);
            if ($contents === false) {
                throw new RuntimeException('Could not read .htaccess for writing');
            }

            $newContents = $directives === null && $position === null
                ? $callback($contents, $delimiters)
                : $callback($contents, $delimiters, $directives, $position);

            if (!is_string($newContents)) {
                throw new RuntimeException('Htaccess update callback must return string');
            }

            if ($newContents === $contents) {
                flock($fp, LOCK_UN);
                fclose($fp);

                return true;
            }

            // Write in-place under lock
            rewind($fp);
            ftruncate($fp, 0);
            $bytes = fwrite($fp, $newContents);
            fflush($fp);

            flock($fp, LOCK_UN);
            fclose($fp);

            return $bytes !== false;
        } catch (Throwable $e) {
            // Best effort unlock/close
            if (is_resource($fp)) {
                @flock($fp, LOCK_UN);
                @fclose($fp);
            }
            throw $e;
        }
    }

    private static function getHtaccessFile(PathsInterface $pathsUtils): string
    {
        return $pathsUtils->rootPath() . '/.htaccess';
    }
}
