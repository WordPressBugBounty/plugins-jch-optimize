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

namespace JchOptimize\Core\Admin\Ajax;

use Exception;
use JchOptimize\Core\Admin\Json;
use JchOptimize\Core\Admin\MultiSelectItems;

use function defined;
use function is_array;
use function is_scalar;
use function is_string;
use function json_decode;

defined('_JCH_EXEC') or die('Restricted access');

class MultiSelect extends Ajax
{
    public function run(): Json
    {
        $data = $this->input->getRaw('data');
        $fields = is_string($data) ? json_decode($data, true) : null;

        $container = $this->getContainer();
        $oAdmin = $container->get(MultiSelectItems::class);

        try {
            $oAdmin->getAdminLinks();
        } catch (Exception $e) {
        }

        $response = [];

        foreach (is_array($fields) ? $fields : [] as $field) {
            if (!is_array($field)) {
                continue;
            }

            $options = $oAdmin->prepareFieldOptions(
                self::stringOf($field['type'] ?? ''),
                self::stringOf($field['param'] ?? ''),
                self::stringOf($field['group'] ?? ''),
                false
            );

            $response[self::stringOf($field['id'] ?? '')] = new Json($options);
        }

        return new Json($response);
    }

    private static function stringOf(mixed $value): string
    {
        return is_scalar($value) ? (string)$value : '';
    }
}
