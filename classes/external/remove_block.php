<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_mcpconnector\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_mcpconnector\local\block_form;
use local_mcpconnector\local\reject;

/**
 * Remove a block from a course, as its "Delete" menu: refused for blocks
 * the site protects (Site administration > Plugins > Blocks) or the theme
 * requires, and for anyone who could not delete it from the page.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class remove_block extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'blockinstanceid' => new external_value(PARAM_INT, 'Block instance id (core_block_get_course_blocks)'),
        ]);
    }

    /**
     * Remove the block.
     *
     * @param int $blockinstanceid
     * @return array
     */
    public static function execute(int $blockinstanceid): array {
        ['blockinstanceid' => $blockinstanceid] = self::validate_parameters(
            self::execute_parameters(),
            ['blockinstanceid' => $blockinstanceid]
        );
        $form = block_form::for_instance($blockinstanceid);
        $page = $form->page();
        $block = $form->block();
        self::validate_context($page->context);
        $candelete = \Closure::bind(function ($block) {
            return $this->user_can_delete_block($block);
        }, $page->blocks, \block_manager::class)($block);
        if (!$candelete) {
            reject::because('error_blockcannotdelete', $block->name());
        }
        blocks_delete_instance($block->instance);
        return ['success' => true];
    }

    /**
     * Returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Whether the block was removed'),
        ]);
    }
}
