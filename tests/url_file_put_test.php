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

namespace local_mcpconnector;

use local_mcpconnector\local\upload_curl;
use local_mcpconnector\local\url_file;

#[\PHPUnit\Framework\Attributes\CoversClass(url_file::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(upload_curl::class)]
/**
 * url_file::put_from_path(): the upload to a presigned URL carries no
 * credentials (1.7.1 — R2 rejects a second auth mechanism).
 *
 * @package    local_mcpconnector
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_mcpconnector\local\url_file
 * @covers     \local_mcpconnector\local\upload_curl
 */
final class url_file_put_test extends \advanced_testcase {
    public function test_the_put_sends_only_the_content_type(): void {
        $this->resetAfterTest();
        $path = make_request_directory() . '/copy.mbz';
        file_put_contents($path, str_repeat('x', 2048));
        $curl = new upload_curl();
        \curl::mock_response('');

        url_file::put_from_path(
            'https://bucket.example.com/slot/copy.mbz?X-Amz-Algorithm=AWS4-HMAC-SHA256&X-Amz-Signature=abc',
            $path,
            $curl
        );

        $sent = $curl->sent();
        $this->assertSame(['Content-Type: application/octet-stream'], $sent['headers']);
        $this->assertSame(['CURLOPT_UPLOAD', 'CURLOPT_INFILE', 'CURLOPT_INFILESIZE'], $sent['options']);
        $this->assertNotContains('CURLOPT_USERPWD', $sent['options']);
        $this->assertNotContains('CURLOPT_HTTPAUTH', $sent['options']);
    }

    public function test_the_put_needs_https(): void {
        $this->resetAfterTest();
        $path = make_request_directory() . '/copy.mbz';
        file_put_contents($path, 'x');

        $this->expectException(\moodle_exception::class);
        url_file::put_from_path('http://bucket.example.com/slot', $path);
    }
}
