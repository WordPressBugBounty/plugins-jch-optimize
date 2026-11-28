<?php

/**
 * JCH Optimize - Performs several front-end optimizations for fast downloads
 *
 * @package   jchoptimize/core
 * @author    Samuel Marshall <samuel@jch-optimize.net>
 * @copyright Copyright (c) 2024 Samuel Marshall / JCH Optimize
 * @license   GNU/GPLv3, or later. See LICENSE file
 *
 *  If LICENSE file missing, see <http://www.gnu.org/licenses/>.
 */

use JchOptimize\Core\Admin\IconButton;

/**
 * @var IconButton $displayData
 */
$button = $displayData;
$showProOnly = $button->isBlocked();
$class = $showProOnly ? ['disabled', 'pro-only'] : $button->class;
$link = $showProOnly ? '' : $button->link;
$script = $showProOnly ? ' onclick="return false;"' : $button->script;
?>
<li id="<?= $button->id; ?>" class="dashicon-wrapper <?= implode(' ', $class); ?>">
    <a class="w-100 dashicon"
       href="<?= $link ?: '#' ?>" <?= $script; ?>>
        <ul class="list-unstyled d-flex w-100 h-100 p-0 position-relative overflow-visible">
            <li class="dashicon-start">
                <div class="dashicon-inner ps-3">
                    <div class="dashicon-info">
                        <div class="dashicon-icon">
                            <div class="<?= $button->icon; ?>"></div>
                        </div>
                        <?php
                        if ($button->details !== '') :
                            ?>
                            <div class="dashicon-details">
                                <?= $button->details ?>
                            </div>
                            <?php
                        endif;
                        ?>

                    </div>
                    <div class="dashicon-title">
                                  <span class="d-inline-flex align-items-center gap-1 flex-nowrap text-nowrap overflow-visible"><?= $button->name; ?>

                                      <?php
                                        if ($button->tooltip !== '') :
                                            ?>
                                          <span class="hasPopover ms-2 d-inline-flex align-items-center"
                                                data-bs-content="<?= $button->tooltip; ?>"
                                                data-bs-original-title="<?= $button->name; ?>">
                                                <div class="far fa-question-circle"> </div>
                                            </span>
                                            <?php
                                        endif;
                                        ?>
                                  </span>
                    </div>
                </div>
            </li>
            <li class="dashicon-end pe-2 pb-1 position-absolute end-0 top-50 translate-middle-y">
                <div class="dashicon-configure align-self-end h-25">
                </div>
                <div class="dashicon-toggle d-inline-flex align-items-center flex-nowrap text-nowrap overflow-visible">
                    <?php
                    if (!$showProOnly && $button->enabled !== null) :
                        $state = $button->enabled ? 'on' : 'off';
                        ?>
                        <div class="fs-6 fa fa-toggle-<?= $state; ?>"></div>
                        <?php
                    endif;
                    ?>
                    <?php
                    if ($showProOnly) :
                        ?>
                        <small class="d-inline-flex align-items-center gap-1 text-nowrap">
                            <span class="fa fa-ban"></span>
                            <span class="text-small">Pro</span></small>
                        <?php
                    endif;
                    ?>
                </div>
            </li>
        </ul>
    </a>
</li>
