<?php

namespace Flowabbit\Tests;

use PHPUnit\Framework\TestCase;

/**
 * StreamContextHttpClient against a local `php -S` server, in a separate PHP
 * process so diagnostics raised while the SDK classes are compiled (PHP 8.5
 * deprecates $http_response_header at compile time) are observed.
 */
class StreamContextHttpClientTest extends TestCase
{
    /** @var resource|null */
    private $server;
    /** @var array */
    private $pipes = array();

    protected function tearDown(): void
    {
        if (is_resource($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
        }
        $this->server = null;
    }

    public function testReadsStatusHeadersAndBodyWithoutDiagnostics()
    {
        $base = $this->startServer();
        $cmd = array(PHP_BINARY, '-d', 'display_errors=stderr', '-d', 'error_reporting=-1',
            __DIR__ . '/fixtures/stream_client_probe.php', dirname(__DIR__) . '/vendor/autoload.php', $base);
        $proc = proc_open(self::commandLine($cmd), array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
        $this->assertIsResource($proc);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($proc);

        $this->assertSame(0, $exit, $stderr);
        $this->assertSame('', $stderr);
        $result = json_decode($stdout, true);
        $this->assertIsArray($result, $stdout);
        $this->assertSame(array(), $result['diagnostics']);

        $this->assertSame(200, $result['ok']['status']);
        $this->assertSame('req-ok', $result['ok']['headers']['X-Request-Id']);
        $this->assertSame('a, b', $result['ok']['headers']['X-Multi']);
        $this->assertSame(array('method' => 'POST', 'body' => '{"x":1}'), json_decode($result['ok']['body'], true));

        // Non-2xx (ignore_errors): status, headers and body are still read.
        $this->assertSame(404, $result['problem']['status']);
        $this->assertSame('req-404', $result['problem']['headers']['X-Request-Id']);
        $this->assertSame('application/problem+json', $result['problem']['headers']['Content-Type']);
        $this->assertSame('SHIPMENT_NOT_FOUND', json_decode($result['problem']['body'], true)['code']);
    }

    /**
     * @return string base URL of the started server
     */
    private function startServer()
    {
        $probe = stream_socket_server('tcp://127.0.0.1:0');
        $this->assertNotFalse($probe, 'cannot bind a local port');
        $address = stream_socket_get_name($probe, false);
        fclose($probe);

        $cmd = array(PHP_BINARY, '-S', $address, __DIR__ . '/fixtures/stream_server.php');
        $null = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
        $this->server = proc_open(self::commandLine($cmd), array(1 => array('file', $null, 'w'), 2 => array('file', $null, 'w')), $this->pipes);
        $this->assertIsResource($this->server);

        $deadline = microtime(true) + 10;
        while (microtime(true) < $deadline) {
            $conn = @stream_socket_client('tcp://' . $address, $errno, $errstr, 0.2);
            if ($conn !== false) {
                fclose($conn);
                return 'http://' . $address;
            }
            usleep(50000);
        }
        $this->fail('php -S did not start on ' . $address);
        return '';
    }

    /**
     * @param string[] $parts
     *
     * @return string
     */
    private static function commandLine(array $parts)
    {
        return implode(' ', array_map('escapeshellarg', $parts));
    }
}
