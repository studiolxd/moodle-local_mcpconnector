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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/filelib.php');

/**
 * Moodle's curl wrapper, for uploading a file with a bare PUT.
 *
 * curl::put() with a file adds CURLOPT_USERPWD 'anonymous: noreply@moodle.org'
 * (an "Authorization: Basic" header) unless told otherwise, and only recent
 * Moodle versions accept CURLOPT_USERPWD => false to drop it. A presigned
 * URL already carries its signature: object stores such as Cloudflare R2
 * reject a request with a second auth mechanism ("Only one auth mechanism
 * allowed"). This sends the PUT itself, through the same request() — so the
 * curl_security_helper checks and emulated redirects still apply — with no
 * credentials at all, the same way on every supported Moodle version.
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class upload_curl extends \curl {
    /** @var array What the last put_file() sent: options and headers (for tests). */
    private array $sent = [];

    /**
     * PUTs a local file to $url with only the given headers.
     *
     * @param string $url
     * @param string $path Local file.
     * @param string[] $headers Request headers, e.g. ['Content-Type: application/octet-stream'].
     * @return string|bool The response body (as curl::put()).
     */
    public function put_file(string $url, string $path, array $headers) {
        $fp = fopen($path, 'r');
        if (!$fp) {
            reject::because('error_tempfilewrite');
        }
        $this->resetHeader();
        $this->setHeader($headers);
        // CURLOPT_UPLOAD is HTTP PUT (CURLOPT_PUT is its deprecated alias).
        $options = [
            'CURLOPT_UPLOAD' => 1,
            'CURLOPT_INFILE' => $fp,
            'CURLOPT_INFILESIZE' => filesize($path),
        ];
        $this->sent = ['options' => array_keys($options), 'headers' => $headers];
        try {
            return $this->request($url, $options);
        } finally {
            fclose($fp);
        }
    }

    /**
     * What the last put_file() sent: option names and headers.
     *
     * @return array{options?: string[], headers?: string[]}
     */
    public function sent(): array {
        return $this->sent;
    }
}
