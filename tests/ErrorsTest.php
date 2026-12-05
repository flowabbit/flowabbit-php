<?php

namespace Flowabbit\Tests;

use Flowabbit\FlowabbitClient;
use Flowabbit\Http\HttpResponse;
use Flowabbit\Runtime\Errors\FlowabbitApiError;
use Flowabbit\Runtime\Errors\FlowabbitAuthError;
use Flowabbit\Runtime\Errors\FlowabbitBatchEntryError;
use Flowabbit\Runtime\Errors\FlowabbitRateLimitError;
use Flowabbit\Runtime\Errors\FlowabbitServerError;
use Flowabbit\Runtime\Errors\FlowabbitValidationError;
use Flowabbit\Runtime\Errors\ErrorMapper;
use PHPUnit\Framework\TestCase;

class ErrorsTest extends TestCase
{
    /**
     * Cross-SDK fixture tests/fixtures/business_error_wire.json (the same file
     * ships with every Flowabbit SDK).
     *
     * @return array<string, array{0: array}>
     */
    public function businessWireCases()
    {
        $cases = json_decode(file_get_contents(__DIR__ . '/fixtures/business_error_wire.json'), true);
        $out = array();
        foreach ($cases as $case) {
            $out[$case['name']] = array($case);
        }
        return $out;
    }

    /**
     * @dataProvider businessWireCases
     */
    public function testSharedBusinessWire(array $case)
    {
        $kindClass = array(
            'validation' => FlowabbitValidationError::class,
            'auth' => FlowabbitAuthError::class,
            'rate_limit' => FlowabbitRateLimitError::class,
            'server' => FlowabbitServerError::class,
            'base' => FlowabbitApiError::class,
        );
        $err = ErrorMapper::fromResponse($case['status'], $case['body']);
        $this->assertSame($kindClass[$case['kind']], get_class($err));
        $this->assertSame($case['code'], $err->getErrorCode());
        $this->assertSame($case['message'], $err->getApiMessage());
        $this->assertSame($case['request_id'], $err->getRequestId());
        $this->assertSame($case['status'], $err->getHttpStatus());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public function nonJsonBodies()
    {
        return array(
            'html' => array('<html>PRIVATE_SQL_TRACE</html>'),
            'empty' => array(''),
            'json-string' => array('"PRIVATE_SQL_TRACE"'),
            'json-array' => array('["not","an","object"]'),
        );
    }

    /**
     * @dataProvider nonJsonBodies
     */
    public function testNonJsonBodyIsNotABusinessMessage($raw)
    {
        $response = new HttpResponse(502, array(), $raw);
        $class = new \ReflectionClass(FlowabbitClient::class);
        $client = $class->newInstanceWithoutConstructor();
        $method = $class->getMethod('raiseApiError');
        if (PHP_VERSION_ID < 80100) {
            $method->setAccessible(true);
        }
        try {
            $method->invoke($client, $response);
            $this->fail('error response must throw');
        } catch (FlowabbitServerError $err) {
            $this->assertSame('unknown_error', $err->getErrorCode());
            $this->assertSame('', $err->getApiMessage());
            $this->assertSame('', $err->getRequestId());
            $this->assertSame($response, $err->getRawResponse());
        }
    }

    public function test400MapsToValidationError()
    {
        $err = ErrorMapper::fromResponse(400, array('code' => 'invalid_request', 'detail' => 'bad'));
        $this->assertInstanceOf(FlowabbitValidationError::class, $err);
        $this->assertSame('invalid_request', $err->getErrorCode());
        $this->assertSame('bad', $err->getApiMessage());
        $this->assertSame(400, $err->getHttpStatus());
    }

    public function test401MapsToAuthError()
    {
        $err = ErrorMapper::fromResponse(401, array('code' => 'unauthorized', 'detail' => 'x'));
        $this->assertInstanceOf(FlowabbitAuthError::class, $err);
    }

    public function test403MapsToAuthError()
    {
        $err = ErrorMapper::fromResponse(403, array('code' => 'forbidden', 'detail' => 'x'));
        $this->assertInstanceOf(FlowabbitAuthError::class, $err);
    }

    public function test429MapsToRateLimitError()
    {
        $err = ErrorMapper::fromResponse(429, array('code' => 'rate_limited', 'detail' => 'x'));
        $this->assertInstanceOf(FlowabbitRateLimitError::class, $err);
    }

    public function test5xxMapsToServerError()
    {
        $err = ErrorMapper::fromResponse(503, array('code' => 'upstream_unavailable', 'detail' => 'x'));
        $this->assertInstanceOf(FlowabbitServerError::class, $err);
    }

    public function testUnknownStatusFallsBackToBaseApiError()
    {
        $err = ErrorMapper::fromResponse(200, array('code' => 'weird'));
        $this->assertSame(FlowabbitApiError::class, get_class($err));
    }

    public function testMissingBodyFieldsSafe()
    {
        $err = ErrorMapper::fromResponse(500, array());
        $this->assertInstanceOf(FlowabbitServerError::class, $err);
        $this->assertSame('unknown_error', $err->getErrorCode());
    }

    public function testBatchEntryErrorIsValueNotException()
    {
        $entry = new FlowabbitBatchEntryError('not_found', 'm', 'r', 2);
        $this->assertNotInstanceOf(\Exception::class, $entry, 'batch entry errors are values, not raised');
        $this->assertSame('not_found', $entry->getErrorCode());
        $this->assertSame('m', $entry->getApiMessage());
        $this->assertSame('r', $entry->getRequestId());
        $this->assertSame(2, $entry->getIndex());
    }

    public function testCanBeRaised()
    {
        try {
            throw ErrorMapper::fromResponse(422, array('code' => 'invalid_field', 'detail' => 'x'));
        } catch (FlowabbitValidationError $e) {
            $this->assertSame('invalid_field', $e->getErrorCode());
        }
    }
}
