<?php

namespace Flowabbit\Tests;

use Flowabbit\FlowabbitClient;
use Flowabbit\Http\HttpResponse;
use Flowabbit\Resources\Tms\Shipments;
use Flowabbit\Runtime\Errors\FlowabbitServerError;
use PHPUnit\Framework\TestCase;

/**
 * Smoke: FlowabbitClient end-to-end with mock HTTP — OAuth token →
 * create_shipment. Mirrors the Python SDK's tests/test_smoke_create_shipment.py.
 */
class SmokeCreateShipmentTest extends TestCase
{
    public function testOauthThenCreateShipment()
    {
        $http = new FakeHttpClient();
        $clock = new FakeClock();
        $http->add('POST', '/oauth/token', 200, array(
            'access_token' => 'tk_test_abc',
            'token_type' => 'Bearer',
            'expires_in' => 3600,
        ));
        $http->add('POST', '/tms/shipments', 200, array(
            'shipment_id' => 'shp_xyz',
            'status' => 'queued',
        ), array(
            'RateLimit-Limit' => '100',
            'RateLimit-Remaining' => '97',
            'RateLimit-Reset' => '60',
            'RateLimit-Policy' => '100;w=60',
            'X-Request-Id' => 'req_abc123',
        ));

        $client = new FlowabbitClient(
            'cid',
            'secret',
            'https://api.example.test',
            30.0,
            3,
            '',
            $http,
            null,
            null,
            $clock
        );

        $res = $client->tms()->shipments()->create(self::shipments(array('REF-1')));

        $this->assertSame(200, $res->getHttpStatus());
        $this->assertSame(array('shipment_id' => 'shp_xyz', 'status' => 'queued'), $res->getData());
        $this->assertSame('req_abc123', $res->getRequestId());
        $rl = $res->getRateLimit();
        $this->assertSame(100, $rl->getLimit());
        $this->assertSame(97, $rl->getRemaining());
        $this->assertSame(60, $rl->getReset());
        $this->assertSame('100;w=60', $rl->getPolicy());

        $tokenCalls = self::filterCalls($http->calls, '/oauth/token');
        $bizCalls = self::filterCalls($http->calls, '/tms/shipments');
        $this->assertCount(1, $tokenCalls, 'token endpoint fetched exactly once');
        $this->assertCount(1, $bizCalls);
        // baseUrl is the domain; every request path carries the /api/v1 prefix.
        $this->assertSame('https://api.example.test/api/v1/oauth/token', $tokenCalls[0]['url']);
        $this->assertSame('https://api.example.test/api/v1/tms/shipments', $bizCalls[0]['url']);

        $h = $bizCalls[0]['headers'];
        $this->assertSame('Bearer tk_test_abc', $h['Authorization']);
        $this->assertSame('application/json', $h['Content-Type']);
        $this->assertArrayNotHasKey('Idempotency-Key', $h);
        $sent = json_decode($bizCalls[0]['body'], true);
        $this->assertArrayNotHasKey('customer_id', $sent, 'customer_id comes from the token');
        $this->assertSame(self::shipments(array('REF-1')), $sent);
    }

    public function testTokenCachedAcrossTwoCalls()
    {
        $http = new FakeHttpClient();
        $clock = new FakeClock();
        $http->add('POST', '/oauth/token', 200, array(
            'access_token' => 'tk_cached',
            'token_type' => 'Bearer',
            'expires_in' => 3600,
        ));
        $http->add('POST', '/tms/shipments', 200, array('shipment_id' => 'shp_1', 'status' => 'queued'));

        $client = new FlowabbitClient(
            'cid',
            'secret',
            'https://api.example.test',
            30.0,
            3,
            '',
            $http,
            null,
            null,
            $clock
        );

        $client->tms()->shipments()->create(self::shipments(array('REF-1')));
        $client->tms()->shipments()->create(self::shipments(array('REF-2')));

        $tokenCalls = self::filterCalls($http->calls, '/oauth/token');
        $bizCalls = self::filterCalls($http->calls, '/tms/shipments');
        $this->assertCount(1, $tokenCalls, 'token cached, second business call reuses it');
        $this->assertCount(2, $bizCalls);
    }

    public function test5xxRetriedWhenEveryEntryHasReferenceNo()
    {
        $http = new FakeHttpClient();
        $clock = new FakeClock();
        $http->add('POST', '/oauth/token', 200, array(
            'access_token' => 'tk',
            'token_type' => 'Bearer',
            'expires_in' => 3600,
        ));
        $http->addSequence('POST', '/tms/shipments', array(
            new HttpResponse(503, array('Retry-After' => '0'), '{"error_code":"upstream_unavailable"}'),
            new HttpResponse(503, array('Retry-After' => '0'), '{"error_code":"upstream_unavailable"}'),
            new HttpResponse(200, array(), '{"shipment_id":"shp_retry_ok","status":"queued"}'),
        ));

        $client = new FlowabbitClient(
            'cid',
            'secret',
            'https://api.example.test',
            30.0,
            3,
            '',
            $http,
            null,
            null,
            $clock
        );

        $res = $client->tms()->shipments()->create(self::shipments(array('REF-retry-1', 'REF-retry-2')));
        $bizCalls = self::filterCalls($http->calls, '/tms/shipments');
        $this->assertCount(3, $bizCalls, 'two retries after two 5xx, succeed on the third');
        foreach ($bizCalls as $c) {
            $this->assertSame($bizCalls[0]['body'], $c['body'], 'retries replay the same body');
        }
        $this->assertSame('shp_retry_ok', $res->getData()['shipment_id']);
    }

    /**
     * @dataProvider notReplaySafeBodies
     *
     * @param array $body
     */
    public function test5xxNotRetriedWithoutReferenceNoOnEveryEntry(array $body)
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
            3,
            '',
            $http,
            null,
            null,
            $clock
        );

        $this->assertFalse(Shipments::allEntriesHaveReferenceNo($body));
        try {
            $client->tms()->shipments()->create($body);
            $this->fail('expected FlowabbitServerError');
        } catch (FlowabbitServerError $e) {
            // expected
        }
        $this->assertCount(
            1,
            self::filterCalls($http->calls, '/tms/shipments'),
            'POST without reference_no on every entry is not replay-safe'
        );
    }

    public function testModifyPostsToModifyPathAndIsNeverRetried()
    {
        $http = new FakeHttpClient();
        $clock = new FakeClock();
        $http->add('POST', '/oauth/token', 200, array(
            'access_token' => 'tk',
            'token_type' => 'Bearer',
            'expires_in' => 3600,
        ));
        $http->add('POST', '/tms/shipments/modify', 503, array(
            'error_code' => 'upstream_unavailable',
        ), array('Retry-After' => '0'));

        $client = new FlowabbitClient(
            'cid',
            'secret',
            'https://api.example.test',
            30.0,
            3,
            '',
            $http,
            null,
            null,
            $clock
        );

        try {
            $client->tms()->shipments()->modify(array('reference_no' => 'REF-1', 'selected_rate_id' => 'rate_x'));
            $this->fail('expected FlowabbitServerError');
        } catch (FlowabbitServerError $e) {
            // expected
        }
        $modifyCalls = self::filterCalls($http->calls, '/tms/shipments/modify');
        $this->assertCount(1, $modifyCalls, 'modify must not be retried automatically');
        $this->assertSame('https://api.example.test/api/v1/tms/shipments/modify', $modifyCalls[0]['url']);
    }

    /** @return array */
    public function notReplaySafeBodies()
    {
        return array(
            'missing' => array(array('shipments' => array(
                array('reference_no' => 'REF-1'),
                array('product_code' => 'EXP'),
            ))),
            'blank' => array(array('shipments' => array(
                array('reference_no' => 'REF-1'),
                array('reference_no' => '   '),
            ))),
            'non_string' => array(array('shipments' => array(
                array('reference_no' => 123),
            ))),
            'empty_list' => array(array('shipments' => array())),
            'no_shipments_key' => array(array('reference_no' => 'REF-1')),
        );
    }

    /**
     * @param array $refs
     *
     * @return array
     */
    public static function shipments(array $refs)
    {
        $entries = array();
        foreach ($refs as $ref) {
            $entries[] = array('reference_no' => $ref, 'product_code' => 'EXP');
        }
        return array('shipments' => $entries);
    }

    public function testBaseUrlIsRequired()
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('baseUrl is required');
        new FlowabbitClient('cid', 'secret', '', 30.0, 3, '', new FakeHttpClient(), null, null, new FakeClock());
    }

    public function testNullBaseUrlIsRequired()
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('baseUrl is required');
        new FlowabbitClient('cid', 'secret', null, 30.0, 3, '', new FakeHttpClient(), null, null, new FakeClock());
    }

    public function testTrailingSlashOnBaseUrlIsDropped()
    {
        $http = new FakeHttpClient();
        $http->add('POST', '/oauth/token', 200, array(
            'access_token' => 'tk',
            'token_type' => 'Bearer',
            'expires_in' => 3600,
        ));
        $http->add('POST', '/tms/shipments', 200, array('ok' => true));

        $client = new FlowabbitClient(
            'cid',
            'secret',
            'https://api.example.test/',
            30.0,
            3,
            '',
            $http,
            null,
            null,
            new FakeClock()
        );
        $client->tms()->shipments()->create(self::shipments(array('REF-1')));

        $urls = array();
        foreach ($http->calls as $c) {
            $urls[] = $c['url'];
        }
        $this->assertSame(array(
            'https://api.example.test/api/v1/oauth/token',
            'https://api.example.test/api/v1/tms/shipments',
        ), $urls);
    }

    /** @return array */
    public function baseUrlsWithMoreThanADomain()
    {
        return array(
            'api_prefix' => array('https://api.example.test/api/v1'),
            'old_prefix_trailing_slash' => array('https://api.example.test/v1/'),
            'query' => array('https://api.example.test?x=1'),
            'no_scheme' => array('api.example.test'),
        );
    }

    /**
     * baseUrl is the domain; a path (such as the old /v1 or /api/v1) is
     * rejected at construction time instead of producing /api/v1/api/v1/...
     *
     * @dataProvider baseUrlsWithMoreThanADomain
     *
     * @param string $baseUrl
     */
    public function testBaseUrlMustBeDomainOnly($baseUrl)
    {
        $http = new FakeHttpClient();
        try {
            new FlowabbitClient('cid', 'secret', $baseUrl, 30.0, 3, '', $http, null, null, new FakeClock());
            $this->fail('expected InvalidArgumentException');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('domain only', $e->getMessage());
        }
        $this->assertSame(array(), $http->calls);
    }

    /**
     * @param array  $calls
     * @param string $suffix
     *
     * @return array
     */
    private static function filterCalls(array $calls, $suffix)
    {
        $out = array();
        foreach ($calls as $c) {
            $url = $c['url'];
            $sl = strlen($suffix);
            if (strlen($url) >= $sl && substr($url, strlen($url) - $sl) === $suffix) {
                $out[] = $c;
            }
        }
        return $out;
    }
}
