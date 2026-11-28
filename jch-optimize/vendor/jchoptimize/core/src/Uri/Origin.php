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

namespace JchOptimize\Core\Uri;

use _JchOptimizeVendor\V91\GuzzleHttp\Psr7\UriResolver;
use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;
use InvalidArgumentException;
use JchOptimize\Core\SystemUri\SystemUriResolverInterface;

final class Origin
{
    private readonly string $scheme;
    private readonly string $host;
    private readonly ?int $port;

    private function __construct(string $scheme, string $host, ?int $port)
    {
        $this->scheme = $scheme;
        $this->host = $host;
        $this->port = $port;
    }

    public static function fromUri(UriInterface $uri, SystemUriResolverInterface $systemUri): self
    {
        $uri = UriResolver::resolve($systemUri->documentBaseUri(), $uri);
        $scheme = strtolower($uri->getScheme());
        $host = strtolower($uri->getHost());

        if ($scheme === '' || $host === '') {
            throw new InvalidArgumentException('Cannot create Origin from URI without scheme and host.');
        }

        $port = $uri->getPort();

        if (self::isDefaultPort($scheme, $port)) {
            $port = null;
        }

        return new self($scheme, $host, $port);
    }

    public static function fromString(string $origin): self
    {
        $parts = parse_url($origin);

        if (!isset($parts['scheme'], $parts['host'])) {
            throw new InvalidArgumentException('Invalid origin string.');
        }

        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);
        $port = $parts['port'] ?? null;

        if (self::isDefaultPort($scheme, $port)) {
            $port = null;
        }

        return new self($scheme, $host, $port);
    }

    public function equals(self $other): bool
    {
        return $this->scheme === $other->scheme
            && $this->host === $other->host
            && $this->port === $other->port;
    }

    public function __toString(): string
    {
        if ($this->port !== null) {
            return "{$this->scheme}://{$this->host}:{$this->port}";
        }

        return "{$this->scheme}://{$this->host}";
    }

    private static function isDefaultPort(string $scheme, ?int $port): bool
    {
        if ($port === null) {
            return true;
        }

        return ($scheme === 'http' && $port === 80)
            || ($scheme === 'https' && $port === 443);
    }
}
