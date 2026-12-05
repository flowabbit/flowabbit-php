<?php

namespace Flowabbit\Tests;

use Flowabbit\FlowabbitClient;
use Flowabbit\Http\HttpResponse;
use Flowabbit\Runtime\Errors\FlowabbitServerError;
use Flowabbit\Runtime\RetryPolicy;
use PHPUnit\Framework\TestCase;

class RetryPolicyTest extends TestCase
{
    public function testMaxRetriesZeroNeverRetries()
    {
        $policy = new RetryPolicy(0);
        $this->assertFalse(
            $policy->shouldRetry(1, 'GET', false, 503, false)
        );
    }

    public function testPostNotReplaySafeNotRetried()
    {
        $policy = new RetryPolicy(3);
        $this->assertFalse(
            $policy->shouldRetry(1, 'POST', false, 503, false)
        );
    }

    public function testReplaySafePostRetries5xx()
    {
        $policy = new RetryPolicy(3);
        $this->assertTrue(
            $policy->shouldRetry(1, 'POST', true, 503, false)
        );
    }

    public function testReplaySafePostRetriesNetworkError()
    {
        $policy = new RetryPolicy(3);
        $this->assertTrue($policy->shouldRetry(1, 'POST', true, null, true));
    }

    public function testPostNotReplaySafeNetworkErrorNotRetried()
    {
        $policy = new RetryPolicy(3);
        $this->assertFalse($policy->shouldRetry(1, 'POST', false, null, true));
    }

    public function testReplaySafePost4xxNotRetried()
    {
        $policy = new RetryPolicy(3);
        foreach (array(400, 409, 422) as $code) {
            $this->assertFalse($policy->shouldRetry(1, 'POST', true, $code, false), 'status ' . $code);
        }
    }

    public function test429RetriesOnGet()
    {
        $policy = new RetryPolicy(3);
        $this->assertTrue(
            $policy->shouldRetry(1, 'GET', false, 429, false)
        );
    }

    public function test4xxOtherThan429NotRetried()
    {
        $policy = new RetryPolicy(3);
        foreach (array(400, 401, 403, 404, 422) as $code) {
            $this->assertFalse(
                $policy->shouldRetry(1, 'GET', false, $code, false),
                'status ' . $code . ' should not retry'
            );
        }
    }

    public function testNetworkErrorRetriesIdempotent()
    {
        $policy = new RetryPolicy(3);
        $this->assertTrue(
            $policy->shouldRetry(1, 'GET', false, null, true)
        );
    }

    public function testRetryAfterSecondsHonored()
    {
        $policy = new RetryPolicy(3, 0.5, 30.0, true, true, false);
        $this->assertSame(7.0, $policy->nextDelaySeconds(1, array('Retry-After' => '7')));
    }

    public function testRateLimitResetUsedWhenNoRetryAfter()
    {
        $policy = new RetryPolicy(3, 0.5, 30.0, true, true, false);
        $this->assertSame(12.0, $policy->nextDelaySeconds(1, array('RateLimit-Reset' => '12')));
    }

    public function testRetryAfterWinsOverRateLimitReset()
    {
        $policy = new RetryPolicy(3, 0.5, 30.0, true, true, false);
        $this->assertSame(
            3.0,
            $policy->nextDelaySeconds(1, array('Retry-After' => '3', 'RateLimit-Reset' => '30'))
        );
    }

    public function testExponentialBackoffWhenNoHints()
    {
        $policy = new RetryPolicy(3, 0.5, 30.0, true, true, false);
        $this->assertSame(0.5, $policy->nextDelaySeconds(1, array()));
        $this->assertSame(1.0, $policy->nextDelaySeconds(2, array()));
        $this->assertSame(2.0, $policy->nextDelaySeconds(3, array()));
    }

    public function testBackoffClampsToMax()
    {
        $policy = new RetryPolicy(20, 1.0, 5.0, true, true, false);
        $this->assertSame(5.0, $policy->nextDelaySeconds(20, array()));
    }

    public function testRetryAfterClampedToMaxBackoff()
    {
        $policy = new RetryPolicy(3, 0.5, 10.0, true, true, false);
        $this->assertSame(10.0, $policy->nextDelaySeconds(1, array('Retry-After' => '999')));
    }

    public function testInvalidConstructorArgs()
    {
        try {
            new RetryPolicy(-1);
            $this->fail('expected exception for max_retries=-1');
        } catch (\InvalidArgumentException $e) {
            $this->assertSame(1, 1);
        }
        try {
            new RetryPolicy(3, 0);
            $this->fail('expected exception for initial_backoff=0');
        } catch (\InvalidArgumentException $e) {
            $this->assertSame(1, 1);
        }
        try {
            new RetryPolicy(3, 5, 1);
            $this->fail('expected exception for max_backoff<initial');
        } catch (\InvalidArgumentException $e) {
            $this->assertSame(1, 1);
        }
    }

    /**
     * Boundary regression: max_retries=N → N+1 total attempts.
     *
     * @dataProvider boundaryProvider
     */
    public function testMaxRetriesBoundaryTotalAttempts($maxRetries, $expectedTotalCalls)
    {
        $http = new FakeHttpClient();
        $clock = new FakeClock();
        $http->add('POST', '/oauth/token', 200, array(
            'access_token' => 'tk',
            'token_type' => 'Bearer',
            'expires_in' => 3600,
        ));
        $http->add('POST', '/tms/shipments', 503, array(
            'error_code' => 'upstream_unavailable',
        ), array('Retry-After' => '0'));

        $client = new FlowabbitClient(
            'cid',
            'secret',
            'https://api.example.test',
            30.0,
            $maxRetries,
            '',
            $http,
            null,
            null,
            $clock
        );

        try {
            $client->tms()->shipments()->create(SmokeCreateShipmentTest::shipments(array('REF-1')));
            $this->fail('expected FlowabbitServerError');
        } catch (FlowabbitServerError $e) {
            // expected
        }

        $bizCalls = 0;
        foreach ($http->calls as $c) {
            $url = $c['url'];
            if (substr($url, strlen($url) - strlen('/tms/shipments')) === '/tms/shipments') {
                $bizCalls++;
            }
        }
        $this->assertSame(
            $expectedTotalCalls,
            $bizCalls,
            'max_retries=' . $maxRetries . ' should produce ' . $expectedTotalCalls
            . ' total calls (1 initial + ' . $maxRetries . ' retries); got ' . $bizCalls
        );
    }

    public function boundaryProvider()
    {
        return array(
            array(0, 1),
            array(1, 2),
            array(2, 3),
            array(3, 4),
            array(5, 6),
        );
    }
}
