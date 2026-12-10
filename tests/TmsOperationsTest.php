<?php

namespace Flowabbit\Tests;

use Flowabbit\BinaryResponse;
use Flowabbit\FlowabbitClient;
use Flowabbit\Http\HttpResponse;
use Flowabbit\Resources\Tms\Handovers;
use Flowabbit\Resources\Tms\Manifests;
use Flowabbit\Resources\Tms\Shipments;
use Flowabbit\Runtime\Errors\FlowabbitServerError;
use Flowabbit\Runtime\Errors\FlowabbitValidationError;
use PHPUnit\Framework\TestCase;

/**
 * Every Open API operation exposed by FlowabbitClient, against the fake HTTP
 * client: method, URL (path + query), body, headers, retry rule, binary
 * downloads and error mapping. Mirrors Python tests/test_tms_operations.py.
 */
class TmsOperationsTest extends TestCase
{
    const BASE = 'https://api.example.test/api/v1';

    /** @return array name => [call, method, path with query, body sent, retried on 5xx] */
    public function jsonOperations()
    {
        $ids = array('shipment_ids' => array('shp_1', 'shp_2'));
        $remove = array('shipment_ids' => array('shp_1'), 'reason' => 'not_handed');
        $split = array('groups' => array(array(1), array(2, 3)), 'reference_nos' => array('R1-A', 'R1-B'));
        return array(
            'get_me' => array(function ($c) {
                return $c->me();
            }, 'GET', '/me', null, true),
            'list_origins' => array(function ($c) {
                return $c->tms()->origins()->list();
            }, 'GET', '/tms/origins', null, true),
            'list_accounts' => array(function ($c) {
                return $c->bms()->accounts()->list();
            }, 'GET', '/bms/accounts', null, true),
            'list_accounts_by_currency' => array(function ($c) {
                return $c->bms()->accounts()->list('USD');
            }, 'GET', '/bms/accounts?currency=USD', null, true),
            'list_rates' => array(function ($c) {
                return $c->tms()->rates()->list(array('requests' => array(array('x' => 1))));
            }, 'POST', '/tms/rates', array('requests' => array(array('x' => 1))), true),
            'query_shipments' => array(function ($c) {
                return $c->tms()->shipments()->query(array('reference_nos' => array('R1')));
            }, 'POST', '/tms/shipments/query', array('reference_nos' => array('R1')), true),
            'get_shipment' => array(function ($c) {
                return $c->tms()->shipments()->get('shp_1');
            }, 'GET', '/tms/shipments/shp_1', null, true),
            'cancel_shipment' => array(function ($c) {
                return $c->tms()->shipments()->cancel('shp_1');
            }, 'POST', '/tms/shipments/shp_1/cancel', null, true),
            'split_shipment' => array(function ($c) use ($split) {
                return $c->tms()->shipments()->split('shp_1', $split);
            }, 'POST', '/tms/shipments/shp_1/split', $split, false),
            'query_trackers' => array(function ($c) {
                return $c->tms()->trackers()->query(array('tracking_nos' => array('T1')));
            }, 'POST', '/tms/trackers/query', array('tracking_nos' => array('T1')), true),
            'request_manifest' => array(function ($c) use ($ids) {
                return $c->tms()->manifests()->request($ids);
            }, 'POST', '/tms/shipments/manifest', $ids, true),
            'list_manifests' => array(function ($c) {
                return $c->tms()->manifests()->list();
            }, 'GET', '/tms/manifests', null, true),
            'get_manifest' => array(function ($c) {
                return $c->tms()->manifests()->get('M001');
            }, 'GET', '/tms/manifests/M001', null, true),
            'create_handovers' => array(function ($c) use ($ids) {
                return $c->tms()->handovers()->create($ids);
            }, 'POST', '/tms/handovers', $ids, true),
            'list_handovers' => array(function ($c) {
                return $c->tms()->handovers()->list(
                    array('status' => 'completed', 'page' => 2, 'page_size' => 50, 'handover_no' => null)
                );
            }, 'GET', '/tms/handovers?page=2&page_size=50&status=completed', null, true),
            'get_handover' => array(function ($c) {
                return $c->tms()->handovers()->get('H001');
            }, 'GET', '/tms/handovers/H001', null, true),
            'find_handovers_by_document' => array(function ($c) {
                return $c->tms()->handovers()->findByDocument('F-9');
            }, 'GET', '/tms/handovers/by-document/F-9', null, true),
            'list_documents' => array(function ($c) {
                return $c->doc()->documents()->list('waybill', 'shp_1');
            }, 'GET', '/doc/documents?ref=shp_1&ref_type=waybill', null, true),
            'get_document' => array(function ($c) {
                return $c->doc()->documents()->get('doc_1');
            }, 'GET', '/doc/documents/doc_1', null, true),
            'list_document_types' => array(function ($c) {
                return $c->doc()->documents()->types();
            }, 'GET', '/doc/document-types', null, true),
            'remove_handover_items' => array(function ($c) use ($remove) {
                return $c->tms()->handovers()->removeItems('H001', $remove);
            }, 'POST', '/tms/handovers/H001/items/remove', $remove, false),
        );
    }

    /** @return array name => [call, path] */
    public function downloads()
    {
        return array(
            'download_document' => array(function ($c) {
                return $c->doc()->documents()->download('doc_1');
            }, '/doc/documents/doc_1/file'),
            'merge_documents' => array(function ($c) {
                return $c->doc()->documents()->merged('waybill', 'shp_1');
            }, '/doc/documents/merged?ref=shp_1&ref_type=waybill'),
        );
    }

    /**
     * @dataProvider jsonOperations
     *
     * @param callable   $call
     * @param string     $method
     * @param string     $path
     * @param array|null $body
     * @param bool       $retried
     */
    public function testJsonOperationRequestAndResponse($call, $method, $path, $body, $retried)
    {
        $http = new FakeHttpClient();
        $client = self::client($http);
        $http->add($method, $path, 200, array('success' => true, 'data' => array('path' => $path)), array(
            'X-Request-Id' => 'req_1',
        ));

        $res = $call($client);

        $this->assertSame(200, $res->getHttpStatus());
        $this->assertSame(array('success' => true, 'data' => array('path' => $path)), $res->getData());
        $this->assertSame('req_1', $res->getRequestId());
        $calls = self::businessCalls($http);
        $this->assertCount(1, $calls);
        $this->assertSame($method, $calls[0]['method']);
        $this->assertSame(self::BASE . $path, $calls[0]['url']);
        $this->assertSame('Bearer tk', $calls[0]['headers']['Authorization']);
        $this->assertSame('application/json', $calls[0]['headers']['Accept']);
        $this->assertArrayNotHasKey('Idempotency-Key', $calls[0]['headers']);
        if ($body === null) {
            $this->assertNull($calls[0]['body']);
            $this->assertArrayNotHasKey('Content-Type', $calls[0]['headers']);
        } else {
            $this->assertSame($body, json_decode($calls[0]['body'], true));
            $this->assertSame('application/json', $calls[0]['headers']['Content-Type']);
        }
    }

    /**
     * @dataProvider jsonOperations
     *
     * @param callable   $call
     * @param string     $method
     * @param string     $path
     * @param array|null $body
     * @param bool       $retried
     */
    public function testJsonOperationRetryRule($call, $method, $path, $body, $retried)
    {
        $http = new FakeHttpClient();
        $client = self::client($http);
        $http->addSequence($method, $path, array(
            new HttpResponse(503, array('Retry-After' => '0'), '{"code":"OAUTH_SERVICE_UNAVAILABLE"}'),
            new HttpResponse(200, array(), '{"success":true}'),
        ));

        if ($retried) {
            $this->assertSame(array('success' => true), $call($client)->getData());
            $this->assertCount(2, self::businessCalls($http));
            return;
        }
        try {
            $call($client);
            $this->fail('expected FlowabbitServerError');
        } catch (FlowabbitServerError $e) {
            $this->assertSame('OAUTH_SERVICE_UNAVAILABLE', $e->getErrorCode());
        }
        $this->assertCount(1, self::businessCalls($http), $path . ' must not be retried automatically');
    }

    /**
     * @dataProvider downloads
     *
     * @param callable $call
     * @param string   $path
     */
    public function testDownloadReturnsBytesAndContentType($call, $path)
    {
        $http = new FakeHttpClient();
        $client = self::client($http);
        $payload = "%PDF-1.7\n\xff\xfe\x00binary";
        $http->add('GET', $path, 200, $payload, array(
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"x.pdf\"; filename*=UTF-8''na%C3%AFve.pdf",
            'X-Request-Id' => 'req_dl',
            'RateLimit-Remaining' => '9',
        ));

        $res = $call($client);

        $this->assertInstanceOf(BinaryResponse::class, $res);
        $this->assertSame($payload, $res->getContent());
        $this->assertSame('application/pdf', $res->getContentType());
        $this->assertSame("na\u{00EF}ve.pdf", $res->getFilename());
        $this->assertSame('req_dl', $res->getRequestId());
        $this->assertSame(9, $res->getRateLimit()->getRemaining());
        $calls = self::businessCalls($http);
        $this->assertCount(1, $calls);
        $this->assertSame('GET', $calls[0]['method']);
        $this->assertSame(self::BASE . $path, $calls[0]['url']);
        $this->assertSame('*/*', $calls[0]['headers']['Accept']);
        $this->assertNull($calls[0]['body']);
    }

    /**
     * @dataProvider downloads
     *
     * @param callable $call
     * @param string   $path
     */
    public function testDownloadErrorMapsProblemDetails($call, $path)
    {
        $http = new FakeHttpClient();
        $client = self::client($http);
        $http->add('GET', $path, 409, array(
            'type' => 'about:blank',
            'status' => 409,
            'code' => 'TMS_LABEL_NOT_READY',
            'detail' => 'not ready',
            'request_id' => 'req_409',
        ), array('Content-Type' => 'application/problem+json'));

        try {
            $call($client);
            $this->fail('expected FlowabbitValidationError');
        } catch (FlowabbitValidationError $e) {
            $this->assertSame('TMS_LABEL_NOT_READY', $e->getErrorCode());
            $this->assertSame('not ready', $e->getApiMessage());
            $this->assertSame('req_409', $e->getRequestId());
        }
        $this->assertCount(1, self::businessCalls($http));
    }

    public function testDownloadWithoutDispositionHasNoFilename()
    {
        $http = new FakeHttpClient();
        $client = self::client($http);
        $http->add('GET', '/doc/documents/doc_1/file', 200, '^XA^XZ', array(
            'Content-Type' => 'application/octet-stream',
        ));

        $res = $client->doc()->documents()->download('doc_1');

        $this->assertSame('^XA^XZ', $res->getContent());
        $this->assertSame('application/octet-stream', $res->getContentType());
        $this->assertNull($res->getFilename());
    }

    public function testDownloadIsRetriedLikeAGet()
    {
        $http = new FakeHttpClient();
        $client = self::client($http);
        $http->addSequence('GET', '/doc/documents/doc_1/file', array(
            new HttpResponse(502, array('Retry-After' => '0'), ''),
            new HttpResponse(200, array('Content-Type' => 'application/pdf'), '%PDF'),
        ));

        $this->assertSame('%PDF', $client->doc()->documents()->download('doc_1')->getContent());
        $this->assertCount(2, self::businessCalls($http));
    }

    public function testPathParametersArePercentEncoded()
    {
        $http = new FakeHttpClient();
        $client = self::client($http);
        $encoded = '/tms/handovers/by-document/A%2FB%20%3F%23%C3%A4~';
        $http->add('GET', $encoded, 200, array('ok' => true));

        $client->tms()->handovers()->findByDocument("A/B ?#\u{00E4}~");

        $this->assertSame(self::BASE . $encoded, self::businessCalls($http)[0]['url']);
    }

    public function testQueryValuesAreSortedAndPercentEncoded()
    {
        $http = new FakeHttpClient();
        $client = self::client($http);
        $path = '/tms/manifests?manifest_no=M%2F1%26x%3D&page=1&status=partial%20failed';
        $http->add('GET', $path, 200, array('ok' => true));

        $client->tms()->manifests()->list(array('status' => 'partial failed', 'page' => 1, 'manifest_no' => 'M/1&x='));

        $this->assertSame(self::BASE . $path, self::businessCalls($http)[0]['url']);
    }

    /** @return array */
    public function invalidPathParameters()
    {
        return array('empty' => array(''), 'dot' => array('.'), 'dot_dot' => array('..'));
    }

    /**
     * @dataProvider invalidPathParameters
     *
     * @param string $bad
     */
    public function testInvalidPathParameterRejectedBeforeAnyRequest($bad)
    {
        $http = new FakeHttpClient();
        $client = self::client($http);
        foreach (array(
            array('shipmentId', function () use ($client, $bad) {
                $client->tms()->shipments()->cancel($bad);
            }),
            array('documentId', function () use ($client, $bad) {
                $client->doc()->documents()->download($bad);
            }),
        ) as $case) {
            try {
                call_user_func($case[1]);
                $this->fail('expected InvalidArgumentException');
            } catch (\InvalidArgumentException $e) {
                $this->assertStringContainsString($case[0], $e->getMessage());
            }
        }
        $this->assertSame(array(), $http->calls);
    }

    public function testDocumentsMergedPassesEveryParameterThrough()
    {
        $http = new FakeHttpClient();
        $client = self::client($http);
        $path = '/doc/documents/merged?document_ids=doc_c%2Cdoc_a&print_media=a4&ref=shp_1&ref_type=waybill'
            . '&sources=carrier%2Ccustomer&types=customs_declaration%2Ccommercial_invoice';
        $http->add('GET', $path, 200, '%PDF', array('Content-Type' => 'application/pdf'));

        $res = $client->doc()->documents()->merged('waybill', 'shp_1', array(
            'types' => array('customs_declaration', 'commercial_invoice'),
            'sources' => 'carrier,customer',
            'print_media' => 'a4',
            'document_ids' => array('doc_c', 'doc_a'),
        ));

        $this->assertSame('%PDF', $res->getContent());
        $calls = self::businessCalls($http);
        $this->assertCount(1, $calls);
        $this->assertSame(self::BASE . $path, $calls[0]['url']);
    }

    public function testDocumentsMergedRejectsUnknownOptionBeforeAnyRequest()
    {
        $http = new FakeHttpClient();
        $client = self::client($http);

        try {
            $client->doc()->documents()->merged('waybill', 'shp_1', array('document_id' => 'doc_a'));
            $this->fail('expected InvalidArgumentException');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('document_id', $e->getMessage());
        }
        $this->assertSame(array(), $http->calls);
    }

    public function testDownloadFollowsRedirectWithoutAuthorization()
    {
        $http = new FakeHttpClient();
        $client = self::client($http);
        $signed = 'https://files.example.test/apps/1/doc_1.pdf?sig=abc';
        $http->add('GET', '/doc/documents/doc_1/file', 302, null, array('Location' => $signed));
        $http->add('GET', '/apps/1/doc_1.pdf?sig=abc', 200, '%PDF-1.7', array('Content-Type' => 'application/pdf'));

        $res = $client->doc()->documents()->download('doc_1');

        $this->assertSame(200, $res->getHttpStatus());
        $this->assertSame('%PDF-1.7', $res->getContent());
        $this->assertSame('application/pdf', $res->getContentType());
        $calls = self::businessCalls($http);
        $this->assertCount(2, $calls);
        $this->assertSame(self::BASE . '/doc/documents/doc_1/file', $calls[0]['url']);
        $this->assertSame('Bearer tk', $calls[0]['headers']['Authorization']);
        $this->assertSame('GET', $calls[1]['method']);
        $this->assertSame($signed, $calls[1]['url']);
        $this->assertArrayNotHasKey('Authorization', $calls[1]['headers']);
        $this->assertNull($calls[1]['body']);
    }

    public function testRetiredDownloadMethodsAreGone()
    {
        $this->assertFalse(method_exists(Shipments::class, 'label'));
        $this->assertFalse(method_exists(Manifests::class, 'downloadDocument'));
        $this->assertFalse(method_exists(Handovers::class, 'downloadDocument'));
    }

    /**
     * @param FakeHttpClient $http
     *
     * @return FlowabbitClient
     */
    private static function client(FakeHttpClient $http)
    {
        $http->add('POST', '/oauth/token', 200, array(
            'access_token' => 'tk',
            'token_type' => 'Bearer',
            'expires_in' => 3600,
        ));
        return new FlowabbitClient('cid', 'secret', 'https://api.example.test', 30.0, 3, '', $http, null, null, new FakeClock());
    }

    /**
     * @param FakeHttpClient $http
     *
     * @return array
     */
    private static function businessCalls(FakeHttpClient $http)
    {
        $out = array();
        foreach ($http->calls as $c) {
            if (substr($c['url'], -strlen('/oauth/token')) !== '/oauth/token') {
                $out[] = $c;
            }
        }
        return $out;
    }
}
