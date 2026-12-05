<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 *  @package   jchoptimize/core
 *  @author    Samuel Marshall <samuel@jch-optimize.net>
 *  @copyright Copyright (c) 2026 Samuel Marshall / JCH Optimize
 *  @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

namespace JchOptimize\Core\SystemUri;

use _JchOptimizeVendor\V91\GuzzleHttp\Psr7\Uri;
use _JchOptimizeVendor\V91\Joomla\Input\Input;
use _JchOptimizeVendor\V91\Psr\Http\Message\UriInterface;
use JchOptimize\Core\Helper;
use JchOptimize\Core\Platform\PathsInterface;
use JchOptimize\Core\Preview\PreviewRequest;
use JchOptimize\Core\Uri\UriNormalizer;
use JchOptimize\Core\Uri\Utils;

use function defined;
use function dirname;
use function filter_var;
use function ini_get;
use function preg_match;
use function preg_replace;
use function rtrim;
use function str_ends_with;
use function str_starts_with;
use function strlen;
use function strpbrk;
use function strpos;
use function strtolower;
use function substr;
use function substr_replace;
use function trim;

defined('_JCH_EXEC') or die('Restricted access');

/**
 * Provides the current request URI, detected from the server environment unless given, and the document base URI
 * that relative references in the HTML being optimized resolve against
 */
final class SystemUriResolver implements SystemUriResolverInterface
{
    /**
     * Input object used internally
     *
     * @var Input
     */
    private Input $input;

    /**
     * The detected current url
     *
     * @var string
     */
    private string $requestUrl;

    /**
     * The detected current uri
     */
    private UriInterface $requestUri;
    /**
     * Path to index.php including host relative to the home page
     *
     * @var string
     */
    private string $currentBaseFull;

    /**
     * Path to index.php excluding the host relative to the home page
     *
     * @var string
     */
    private string $currentBasePath;

    /**
     * The URI set by <base href> in the HTML being optimized, if any
     */
    private ?UriInterface $documentBaseUri = null;

    /**
     * @param PathsInterface    $paths      Gives the home page, and the site URL saved in the platform's
     *                                      configuration when the request URI is detected
     * @param UriInterface|null $requestUri The request URI, instead of detecting it from the server environment
     */
    public function __construct(private PathsInterface $paths, ?UriInterface $requestUri = null)
    {
        $this->input = new Input();

        $this->requestUrl = (string)($requestUri ?? $this->detectRequestUri());

        $uri = Utils::uriFor($this->requestUrl);

        $requestUri = $this->server('REQUEST_URI');

        // If we are working from a CGI SAPI with the 'cgi.fix_pathinfo' directive disabled we use PHP_SELF.
        if (str_contains(PHP_SAPI, 'cgi') && !ini_get('cgi.fix_pathinfo') && !empty($requestUri)) {
            // We aren't expecting PATH_INFO within PHP_SELF so this should work.
            $path = dirname($this->input->server->getString('PHP_SELF', ''));
        } else {
            // Pretty much everything else should be handled with SCRIPT_NAME.
            $path = dirname($this->input->server->getString('SCRIPT_NAME', ''));
        }

        //get the host from the URI
        $host = Uri::composeComponents($uri->getScheme(), $uri->getAuthority(), '', '', '');

        // Check if the path includes "index.php".
        $indexPos = strpos($path, 'index.php');

        if ($indexPos !== false) {
            // Remove the index.php portion of the path.
            $path = substr_replace($path, '', $indexPos, 9);
        }

        $path = Helper::removeTrailingSlash($path);

        $this->requestUri = UriNormalizer::systemUriNormalize($uri);

        $this->currentBaseFull = $host . $path . '/';
        $this->currentBasePath = $path . '/';
    }

    /**
     * Method to detect the requested URI from server environment variables.
     *
     * @return  string  The requested URI
     */
    /**
     * REQUEST_URI or QUERY_STRING as the request came: PreviewRequest hides the run's own parameters from the site,
     * while the page cache and everything else here must still see them.
     */
    private function server(string $key): string
    {
        $original = PreviewRequest::server($key);

        return $original === null
            ? $this->input->server->getString($key, '')
            : (new Input([$key => $original]))->getString($key, '');
    }

    private function detectRequestUri(): string
    {
        // First we need to detect the URI scheme.
        $scheme = $this->isSslConnection() ? 'https://' : 'http://';

        /*
         * There are some differences in the way that Apache and IIS populate server environment variables.  To
         * properly detect the requested URI we need to adjust our algorithm based on whether we are getting
         * information from Apache or IIS.
         */

        $phpSelf = $this->input->server->getString('PHP_SELF', '');
        $requestUri = $this->sanitizeRequestTarget($this->server('REQUEST_URI'));
        $host = self::resolveHost(
            $this->input->server->getString('HTTP_HOST', ''),
            $this->input->server->getString('SERVER_NAME', ''),
            $this->paths->liveSite()
        );

        // If PHP_SELF and REQUEST_URI are both populated then we will assume "Apache Mode".
        if (!empty($phpSelf) && !empty($requestUri)) {
            // The URI is built from the HTTP_HOST and REQUEST_URI environment variables in an Apache environment.
            $uri = $scheme . $host . $requestUri;
        } else {
            // If not in "Apache Mode" we will assume that we are in an IIS environment and proceed.
            // IIS uses the SCRIPT_NAME variable instead of a REQUEST_URI variable... thanks, MS
            $uri = $scheme . $host . $this->input->server->getString('SCRIPT_NAME');
            $queryHost = $this->server('QUERY_STRING');

            // If the QUERY_STRING variable exists append it to the URI string.
            if (!empty($queryHost)) {
                $uri .= '?' . $queryHost;
            }
        }

        return trim($uri);
    }

    private function sanitizeRequestTarget(string $requestTarget): string
    {
        $requestTarget = trim($requestTarget);

        if (
            $requestTarget === ''
            || $requestTarget[0] !== '/'
            || preg_match('//u', $requestTarget) !== 1
            || preg_match('/[\x00-\x20\x7F]/', $requestTarget)
            || strpbrk($requestTarget, '<>"#') !== false
        ) {
            return '';
        }

        return $requestTarget;
    }

    /**
     * Determine if we are using a secure (SSL) connection.
     *
     * @return  bool  True if using SSL, false if not.
     *
     */
    private function isSslConnection(): bool
    {
        $serverSSLVar = $this->input->server->getString('HTTPS', '');

        if (!empty($serverSSLVar) && strtolower($serverSSLVar) !== 'off') {
            return true;
        }

        $serverForwarderProtoVar = $this->input->server->getString('HTTP_X_FORWARDED_PROTO', '');

        return !empty($serverForwarderProtoVar) && strtolower($serverForwarderProtoVar) === 'https';
    }

    public function toString(): string
    {
        return $this->requestUrl;
    }

    public function currentUrl(): string
    {
        $uri = new Uri($this->requestUrl);

        return Uri::composeComponents($uri->getScheme(), $uri->getAuthority(), $uri->getPath(), '', '');
    }

    public function currentUri(): UriInterface
    {
        return $this->requestUri;
    }

    public function currentBaseFull(): string
    {
        return $this->currentBaseFull;
    }

    public function currentBasePath(): string
    {
        return $this->currentBasePath;
    }

    public function homePageAbsolute(): string
    {
        return Helper::appendTrailingSlash($this->paths->homeBaseFullPath());
    }

    public function homePagePathReference(): string
    {
        return Helper::appendTrailingSlash($this->paths->homeBasePath());
    }

    public function documentBaseUri(): UriInterface
    {
        return $this->documentBaseUri ?? $this->requestUri;
    }

    public function setDocumentBaseUri(?UriInterface $uri): void
    {
        $this->documentBaseUri = $uri;
    }

    /**
     * Chooses the host and port for the request URI. The Host header is client input, so anything that isn't a valid
     * host and optional port is ignored rather than allowed to change the rest of the URI.
     *
     * @param string $httpHost   The Host header
     * @param string $serverName The server's name, used when the Host header is missing or invalid
     * @param string $liveSite   The site URL saved in the platform's configuration, or empty
     */
    public static function resolveHost(string $httpHost, string $serverName, string $liveSite): string
    {
        $authority = self::validAuthority($httpHost) ?? self::validAuthority($serverName);
        $liveUri = Utils::uriFor($liveSite);
        $liveHost = strtolower($liveUri->getHost());
        $liveAuthority = $liveHost === '' ? '' : $liveHost . ($liveUri->getPort() ? ':' . $liveUri->getPort() : '');

        if ($authority === null) {
            return $liveAuthority ?: 'localhost';
        }

        if ($liveHost === '') {
            return $authority;
        }

        // Compare without ports, then keep the request's own port.
        $hostname = rtrim(self::hostnameOf($authority), '.');

        // Any subdomain of the configured host is deliberately accepted, for sites served on several subdomains.
        if ($hostname === $liveHost || str_ends_with($hostname, '.' . $liveHost)) {
            return $authority;
        }

        return $liveAuthority;
    }

    /**
     * Returns the lowercased host and optional port, or null if it isn't a hostname, IPv4 or bracketed IPv6 address.
     */
    private static function validAuthority(string $authority): ?string
    {
        $authority = strtolower(trim($authority));

        if (preg_match('/^\[([0-9a-f:.]+)\](?::(\d{1,5}))?$/D', $authority, $matches)) {
            $valid = filter_var($matches[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
            $port = $matches[2] ?? '';
        } elseif (
            preg_match(
                '/^((?:[a-z0-9_](?:[a-z0-9_-]{0,61}[a-z0-9_])?)(?:\.[a-z0-9_](?:[a-z0-9_-]{0,61}[a-z0-9_])?)*\.?)'
                . '(?::(\d{1,5}))?$/D',
                $authority,
                $matches
            )
        ) {
            $valid = strlen($matches[1]) <= 253;
            $port = $matches[2] ?? '';
        } else {
            return null;
        }

        if (!$valid || ($port !== '' && ((int)$port < 1 || (int)$port > 65535))) {
            return null;
        }

        return $authority;
    }

    private static function hostnameOf(string $authority): string
    {
        if (str_starts_with($authority, '[')) {
            return substr($authority, 1, (int)strpos($authority, ']') - 1);
        }

        return (string)preg_replace('/:\d+$/', '', $authority);
    }
}
