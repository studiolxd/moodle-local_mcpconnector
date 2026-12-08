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
 * The plugin's file-upload model: files reach Moodle by URL, never through
 * the MCP channel.
 *
 * MCP tool arguments are JSON generated token by token by a language model —
 * a binary file would have to travel base64-encoded inside them (1 MiB ≈
 * 350k output tokens), which no model can emit reliably. So every
 * file-consuming webservice in this plugin takes an HTTPS URL instead and
 * lets the MOODLE SERVER download it: this helper fetches the URL with
 * Moodle's curl wrapper (curl_security_helper blocks internal hosts — SSRF),
 * enforces a size cap, optionally validates the payload, and stages it as a
 * user draft file ready for *_add_instance via add_moduleinfo.
 *
 * To add a new file-consuming tool (folder, file replacement…): take a
 * `fileurl` parameter, call fetch_to_draft(), and pass the returned draft
 * item id in the field the module expects (resource: `files`,
 * scorm: `packagefile`).
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class url_file {
    /** Maximum accepted download size in bytes (512 MiB). */
    public const MAX_BYTES = 536870912;

    /** @var callable|null PHPUnit-only stand-in for the HTTP download (set_test_fetcher). */
    private static $testfetcher = null;

    /**
     * Downloads an HTTPS URL into a user draft area and returns the draft item id.
     *
     * @param string $url HTTPS URL of the file.
     * @param string|null $forcedfilename Filename to store (extension drives
     *     Moodle's icon/viewer); null derives it from the URL path.
     * @param string $fallbackfilename Used when the URL has no usable filename.
     * @param callable|null $validate Called with the temp file path after the
     *     download; throw from it to reject the payload.
     * @param int|null $draftitemid Existing draft area of the current user to
     *     add the file to (several files in one area); null starts a new one.
     * @return int Draft item id holding the staged file.
     */
    public static function fetch_to_draft(
        string $url,
        ?string $forcedfilename = null,
        string $fallbackfilename = 'file.bin',
        ?callable $validate = null,
        ?int $draftitemid = null
    ): int {
        global $USER;

        $tmpfile = self::fetch_to_temp($url, $validate);
        try {
            $usercontext = \context_user::instance($USER->id);
            $draftitemid = $draftitemid ?? file_get_unused_draft_itemid();
            get_file_storage()->create_file_from_pathname([
                'contextid' => $usercontext->id,
                'component' => 'user',
                'filearea' => 'draft',
                'itemid' => $draftitemid,
                'filepath' => '/',
                'filename' => self::filename($url, $forcedfilename, $fallbackfilename),
            ], $tmpfile);
        } finally {
            @unlink($tmpfile);
        }

        return $draftitemid;
    }

    /**
     * Downloads an HTTPS URL to a temp file (guarded, capped, validated) and
     * returns its path. The CALLER must unlink it when done.
     *
     * @param string $url HTTPS URL of the file.
     * @param callable|null $validate Called with the temp file path after the
     *     download; throw from it to reject the payload.
     * @return string Absolute path of the temp file.
     */
    public static function fetch_to_temp(string $url, ?callable $validate = null): string {
        global $CFG;

        require_once($CFG->libdir . '/filelib.php');

        if (stripos($url, 'https://') !== 0) {
            reject::because('error_httpsurlrequired', 'fileurl');
        }

        // Never into memory — files can be large: see download().
        $tmpfile = tempnam(make_temp_directory('mcpconnector'), 'urlfile');
        try {
            if (self::$testfetcher !== null) {
                // PHPUnit only (set_test_fetcher refuses anywhere else): the
                // payload stands in for the HTTP leg; every check below runs.
                file_put_contents($tmpfile, (string) (self::$testfetcher)($url));
            } else {
                self::download($url, $tmpfile);
            }

            $size = (int) filesize($tmpfile);
            if ($size <= 0) {
                reject::because('error_downloadempty');
            }
            // Belt and braces: the transfer limits above should already have
            // stopped anything bigger.
            if ($size > self::MAX_BYTES) {
                reject::because('error_filetoolarge');
            }

            if ($validate !== null) {
                $validate($tmpfile);
            }
        } catch (\Throwable $e) {
            @unlink($tmpfile);
            throw $e;
        }

        return $tmpfile;
    }

    /**
     * The HTTP leg of fetch_to_temp(): writes the body of $url into $tmpfile.
     *
     * Download to a temp file (never into memory — files can be large).
     * Moodle's curl wrapper applies curl_security_helper by default, which
     * blocks internal hosts/ports (SSRF), and emulates redirects so every
     * hop goes through that check again — do NOT bypass it. The options
     * are the ones download_file_content() uses, plus a size cap enforced
     * WHILE downloading: MAXFILESIZE stops early when the server announces
     * the length, the progress callback aborts when it does not (chunked
     * responses), so an oversized file never fills the disk first.
     *
     * @param string $url HTTPS URL of the file.
     * @param string $tmpfile Temp file to write.
     */
    private static function download(string $url, string $tmpfile): void {
        $fh = fopen($tmpfile, 'w');
        if (!$fh) {
            reject::because('error_tempfilewrite');
        }
        $curl = new \curl();
        $curl->get($url, null, [
            'CURLOPT_SSL_VERIFYPEER' => true,
            'CURLOPT_CONNECTTIMEOUT' => 20,
            'CURLOPT_TIMEOUT' => 300,
            'CURLOPT_FOLLOWLOCATION' => 1,
            'CURLOPT_MAXREDIRS' => 5,
            'CURLOPT_RETURNTRANSFER' => true,
            'CURLOPT_NOBODY' => false,
            'CURLOPT_FILE' => $fh,
            'CURLOPT_MAXFILESIZE' => self::MAX_BYTES,
            'CURLOPT_NOPROGRESS' => false,
            'CURLOPT_PROGRESSFUNCTION' => function ($ch, $dltotal, $dlnow): int {
                // Non-zero aborts the transfer (CURLE_ABORTED_BY_CALLBACK).
                return $dlnow > self::MAX_BYTES ? 1 : 0;
            },
        ]);
        fclose($fh);

        $errno = (int) $curl->get_errno();
        if ($errno === CURLE_FILESIZE_EXCEEDED || $errno === CURLE_ABORTED_BY_CALLBACK) {
            reject::because('error_filetoolarge');
        }
        $status = (int) ($curl->get_info()['http_code'] ?? 0);
        if ($errno || $status !== 200) {
            // The curl error first: a URL blocked by curl_security_helper
            // only leaves its explanation there (no errno, no status).
            $detail = $curl->error ?: ($status ? "HTTP {$status}" : "curl error {$errno}");
            reject::because('error_downloadfailed', $detail);
        }
    }

    /**
     * PHPUnit only: replaces the HTTP leg of fetch_to_temp() with a callable
     * that receives the URL and returns the body (or throws, like a failed
     * download). Everything else — the HTTPS check, size cap, empty-file
     * check, the caller's validator and the draft staging — still runs, so
     * tests exercise the real code path minus the network. Pass null to
     * restore the real download.
     *
     * @param callable|null $fetcher function(string $url): string
     */
    public static function set_test_fetcher(?callable $fetcher): void {
        if (!(defined('PHPUNIT_TEST') && PHPUNIT_TEST)) {
            throw new \coding_exception('url_file::set_test_fetcher() is only available to PHPUnit');
        }
        self::$testfetcher = $fetcher;
    }

    /**
     * Uploads a local file to an HTTPS URL with a plain PUT (the transfer
     * bucket's presigned URLs). Same guarded Moodle curl as the downloads
     * (curl_security_helper applies). The Content-Type must match what the
     * panel signed into the slot — application/octet-stream, its default —
     * and it is the only header sent: no credentials, the URL's signature is
     * the authentication (see upload_curl).
     *
     * @param string $url Presigned HTTPS PUT URL.
     * @param string $path Local file to send.
     * @param upload_curl|null $curl The client to use (tests pass one to inspect it).
     */
    public static function put_from_path(string $url, string $path, ?upload_curl $curl = null): void {
        if (stripos($url, 'https://') !== 0) {
            reject::because('error_httpsurlrequired', 'uploadurl');
        }

        $curl = $curl ?? new upload_curl(['timeout' => 300]);
        $response = $curl->put_file($url, $path, ['Content-Type: application/octet-stream']);
        $info = $curl->get_info();
        $status = (int) ($info['http_code'] ?? 0);
        if ($curl->get_errno() || $status < 200 || $status >= 300) {
            $detail = $curl->error ?: "HTTP {$status}" . ($response ? ' ' . substr((string) $response, 0, 200) : '');
            reject::because('error_uploadfailed', $detail);
        }
    }

    /**
     * Resolves the stored filename: forced name, else the URL path's basename,
     * else the fallback. Cleaned with PARAM_FILE either way.
     *
     * @param string $url
     * @param string|null $forced
     * @param string $fallback
     * @return string
     */
    private static function filename(string $url, ?string $forced, string $fallback): string {
        $name = $forced ?? basename(parse_url($url, PHP_URL_PATH) ?? '');
        $name = clean_param($name, PARAM_FILE);
        return $name === '' ? $fallback : $name;
    }
}
