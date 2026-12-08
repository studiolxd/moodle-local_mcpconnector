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

namespace local_mcpconnector\local;

/**
 * Super Video (mod_supervideo) media handling shared by create_supervideo and
 * update_supervideo: the version gate, caption-parameter validation, and the
 * download + validation of the video and its WebVTT tracks into draft areas.
 *
 * Validation is mod_supervideo's own wherever it exposes it
 * (\mod_supervideo\caption\validator), so a track this accepts is one the
 * plugin's caption manager accepts too. Nothing here writes to Super Video's
 * tables or file areas: the drafts are handed to add_moduleinfo() /
 * update_moduleinfo() and the plugin saves them itself.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class supervideo_media {
    /** mod_supervideo 3.4.2: the first version with caption tracks and the transcript. */
    public const REQUIRED_VERSION = 2026112500;

    /** Video extensions accepted (the stored name is forced to one of them). */
    public const VIDEO_EXTENSIONS = ['mp4', 'm4v', 'webm'];

    /** Caption kinds mod_supervideo accepts. */
    public const CAPTION_KINDS = ['subtitles', 'captions'];

    /**
     * Rejects unless mod_supervideo is at least REQUIRED_VERSION (the version
     * stored for the plugin, i.e. the one actually installed and upgraded).
     */
    public static function require_version(): void {
        $installed = (int) get_config('mod_supervideo', 'version');
        if ($installed < self::REQUIRED_VERSION || !class_exists('\mod_supervideo\caption\manager')) {
            reject::because('error_supervideoversion', (object) [
                'installed' => $installed ?: '-',
                'required' => self::REQUIRED_VERSION,
            ]);
        }
    }

    /**
     * Validates the caption parameters before anything is downloaded: count,
     * HTTPS, label, language tag, kind and at most one default track.
     *
     * @param array $captions The captions parameter (url, label, language, kind, isdefault, filename).
     * @param int $existing Tracks already on the activity that stay (they count towards the limit).
     */
    public static function validate_captions(array $captions, int $existing = 0): void {
        $max = \mod_supervideo\caption\validator::MAX_TRACKS;
        if (count($captions) + $existing > $max) {
            reject::because('error_toomanycaptions', (object) [
                'max' => $max,
                'existing' => $existing,
                'given' => count($captions),
            ]);
        }
        $defaults = 0;
        foreach (array_values($captions) as $i => $caption) {
            $label = trim((string) $caption['label']);
            if (!\mod_supervideo\caption\validator::url((string) $caption['url'])) {
                reject::because('error_httpsurlrequired', "captions[{$i}].url");
            }
            if ($label === '' || \core_text::strlen($label) > 255) {
                reject::because('error_captionlabel', $i);
            }
            if (!\mod_supervideo\caption\validator::language((string) $caption['language'])) {
                reject::because('error_captionlanguage', (object) [
                    'label' => $label,
                    'language' => $caption['language'],
                ]);
            }
            if (!in_array($caption['kind'], self::CAPTION_KINDS, true)) {
                reject::because('error_settingnotallowed', (object) [
                    'name' => "captions[{$i}].kind",
                    'allowed' => implode(', ', self::CAPTION_KINDS),
                    'value' => $caption['kind'],
                ]);
            }
            if (!empty($caption['isdefault']) && ++$defaults > 1) {
                reject::because('error_captiondefaults');
            }
        }
    }

    /**
     * Downloads the video into a draft area. The stored name ends in mp4, m4v
     * or webm, and the content must be detected as video/*.
     *
     * @param string $url HTTPS URL.
     * @param string|null $filename Name to store; null derives it from the URL.
     * @return array [draft item id, stored filename]
     */
    public static function fetch_video(string $url, ?string $filename): array {
        $name = self::filename($url, $filename, self::VIDEO_EXTENSIONS, 'video.mp4');
        $draftitemid = url_file::fetch_to_draft($url, $name, 'video.mp4', function (string $tmpfile): void {
            $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($tmpfile);
            if (strpos($mime, 'video/') !== 0) {
                reject::because('error_notvideo', $mime);
            }
        });
        return [$draftitemid, $name];
    }

    /**
     * Downloads a WebVTT track into a draft area, validated by mod_supervideo's
     * own parser (header, UTF-8, cue timing, entry count) and size limit. The
     * stored name always ends in .vtt, which the plugin requires.
     *
     * @param array $caption One entry of the captions parameter.
     * @return int Draft item id.
     */
    public static function fetch_caption(array $caption): int {
        $label = trim((string) $caption['label']);
        $name = self::filename($caption['url'], $caption['filename'] ?? null, ['vtt'], 'captions.vtt');
        return url_file::fetch_to_draft($caption['url'], $name, 'captions.vtt', function (string $tmpfile) use ($label): void {
            $max = \mod_supervideo\caption\validator::MAX_BYTES;
            if ((int) filesize($tmpfile) > $max) {
                reject::because('error_captiontoolarge', (object) ['label' => $label, 'max' => display_size($max)]);
            }
            try {
                \mod_supervideo\caption\validator::webvtt((string) file_get_contents($tmpfile));
            } catch (\InvalidArgumentException $e) {
                reject::because('error_captioninvalid', (object) [
                    'label' => $label,
                    'reason' => get_string('caption_invalidfile', 'mod_supervideo'),
                ]);
            }
        });
    }

    /**
     * Stored filename: the given one, else the URL's basename, cleaned with
     * PARAM_FILE; if it does not end in an accepted extension, the fallback
     * (as scorm_package::filename() does for .zip).
     *
     * @param string $url
     * @param string|null $given
     * @param string[] $extensions Accepted extensions, lowercase, without the dot.
     * @param string $fallback
     * @return string
     */
    public static function filename(string $url, ?string $given, array $extensions, string $fallback): string {
        $name = $given;
        if ($name === null || $name === '') {
            $name = basename(parse_url($url, PHP_URL_PATH) ?? '');
        }
        $name = clean_param($name, PARAM_FILE);
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($name === '' || !in_array($extension, $extensions, true)) {
            $name = $fallback;
        }
        return $name;
    }

    /**
     * The activity's current state, as both functions return it.
     *
     * @param \stdClass $cm Course module (id, instance).
     * @return array
     */
    public static function describe(\stdClass $cm): array {
        global $DB;

        $context = \context_module::instance($cm->id);
        $record = $DB->get_record('supervideo', ['id' => $cm->instance], '*', MUST_EXIST);
        $cmrecord = $DB->get_record('course_modules', ['id' => $cm->id], 'id, visible, completion', MUST_EXIST);

        $files = self::content_files($context->id);
        $video = ['filename' => '', 'filesize' => 0];
        if (count($files) === 1) {
            $file = reset($files);
            $video = ['filename' => $file->get_filename(), 'filesize' => (int) $file->get_filesize()];
        }

        $captions = [];
        foreach (\mod_supervideo\caption\repository::all((int) $record->id) as $row) {
            $filename = '';
            if ($row->source === 'file') {
                $trackfiles = get_file_storage()->get_area_files(
                    $context->id,
                    'mod_supervideo',
                    'captions',
                    $row->id,
                    'id',
                    false
                );
                $filename = $trackfiles ? reset($trackfiles)->get_filename() : '';
            }
            $captions[] = [
                'id' => (int) $row->id,
                'label' => $row->label,
                'language' => $row->language,
                'kind' => $row->kind,
                'isdefault' => (int) $row->isdefault,
                'filename' => $filename,
            ];
        }

        return [
            'cmid' => (int) $cm->id,
            'instanceid' => (int) $record->id,
            'origem' => (string) $record->origem,
            'videofile' => $video,
            'captions' => $captions,
            'transcriptenabled' => (int) $record->transcriptenabled,
            'transcriptdownload' => (int) $record->transcriptdownload,
            'completionpercent' => (int) $record->completionpercent,
            'completion' => (int) $cmrecord->completion,
            'visible' => (int) $cmrecord->visible,
        ];
    }

    /**
     * Files in the activity's video area (mod_supervideo/content), any item id.
     *
     * @param int $contextid Module context id.
     * @return \stored_file[]
     */
    public static function content_files(int $contextid): array {
        return array_values(get_file_storage()->get_area_files(
            $contextid,
            'mod_supervideo',
            'content',
            false,
            'itemid, filepath, filename',
            false
        ));
    }
}
