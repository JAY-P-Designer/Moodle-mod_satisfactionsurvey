<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

declare(strict_types=1);

namespace mod_satisfactionsurvey\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * WS: receive PNG snapshots of the report charts so the server-side PDF can
 * embed the exact charts the user is seeing. Images are stored in the File
 * API (filearea chartimages, itemid = uploading user) and consumed by the
 * PDF exporter, which deletes them afterwards.
 *
 * @package    mod_satisfactionsurvey
 * @copyright  2026 Joaquim Pascoal Mulima Júnior
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class upload_chart_images extends external_api {
    /** @var int Maximum number of images per upload. */
    private const MAX_IMAGES = 12;

    /** @var int Maximum decoded size per image (2 MiB). */
    private const MAX_BYTES = 2097152;

    /** @var int Maximum width or height accepted for a chart snapshot. */
    private const MAX_DIMENSION = 4096;

    /** @var int Maximum total pixels accepted for a chart snapshot. */
    private const MAX_PIXELS = 16777216;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'images' => new external_multiple_structure(new external_single_structure([
                'canvasid' => new external_value(PARAM_ALPHANUMEXT, 'Canvas id'),
                'dataurl' => new external_value(PARAM_RAW, 'PNG data: URL'),
            ])),
        ]);
    }

    /**
     * Execute.
     *
     * @param int $cmid Course module id.
     * @param array $images Uploaded snapshots.
     * @return array {stored}.
     */
    public static function execute(int $cmid, array $images): array {
        global $USER;
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['cmid' => $cmid, 'images' => $images]
        );
        [, $cm] = get_course_and_cm_from_cmid($params['cmid'], 'satisfactionsurvey');
        $context = \context_module::instance($cm->id);

        // System-level Quality roles are intentionally not enrolled in every
        // course. Validate their authenticated session at system context and
        // keep the activity-specific export capability as the authorisation
        // boundary for the uploaded report charts.
        self::validate_context(\context_system::instance());
        require_capability('mod/satisfactionsurvey:export', $context);

        $fs = get_file_storage();
        // One snapshot set per exporting user; replace any previous set.
        $fs->delete_area_files(
            $context->id,
            'mod_satisfactionsurvey',
            'chartimages',
            (int) $USER->id
        );

        $stored = 0;
        foreach (array_slice($params['images'], 0, self::MAX_IMAGES) as $image) {
            if (
                !preg_match(
                    '~^data:image/png;base64,([A-Za-z0-9+/=]+)$~',
                    $image['dataurl'],
                    $matches
                )
            ) {
                continue; // Only PNG data URLs are accepted.
            }
            $binary = base64_decode($matches[1], true);
            if (
                $binary === false || strlen($binary) > self::MAX_BYTES
                    || strncmp($binary, "\x89PNG\r\n\x1a\n", 8) !== 0
            ) {
                continue; // Invalid or oversized payload.
            }
            $imageinfo = getimagesizefromstring($binary);
            if ($imageinfo === false || ($imageinfo[2] ?? null) !== IMAGETYPE_PNG) {
                continue; // A signature alone does not make the payload a valid PNG.
            }
            $width = (int) ($imageinfo[0] ?? 0);
            $height = (int) ($imageinfo[1] ?? 0);
            if (
                $width < 1 || $height < 1
                    || $width > self::MAX_DIMENSION || $height > self::MAX_DIMENSION
                    || ($width * $height) > self::MAX_PIXELS
            ) {
                continue; // Prevent malformed dimensions and decompression bombs.
            }
            $fs->create_file_from_string([
                'contextid' => $context->id,
                'component' => 'mod_satisfactionsurvey',
                'filearea' => 'chartimages',
                'itemid' => (int) $USER->id,
                'filepath' => '/',
                'filename' => clean_param($image['canvasid'], PARAM_ALPHANUMEXT) . '.png',
            ], $binary);
            $stored++;
        }
        return ['stored' => $stored];
    }

    /**
     * Return description.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'stored' => new external_value(PARAM_INT, 'Number of stored images'),
        ]);
    }
}
