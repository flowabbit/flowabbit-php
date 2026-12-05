<?php

namespace Flowabbit\Tests;

use Flowabbit\Runtime\Errors\FlowabbitWebhookDuplicateEventError;
use Flowabbit\Runtime\Errors\FlowabbitWebhookSignatureError;
use Flowabbit\Runtime\WebhookVerifier;
use PHPUnit\Framework\TestCase;

class WebhookVerifierTest extends TestCase
{
    // Standard Webhooks specification test vector.
    const SPEC_SECRET = 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw';
    const SPEC_ID = 'msg_p5jXN8AQM9LWM0D4loKWxJek';
    const SPEC_TS = 1614265330;
    const SPEC_BODY = '{"test": 2432232314}';
    const SPEC_SIGNATURE = 'v1,g0hM9SsE+OTPJTGt/tmIKtSyZlE3uFJELVlNIOLJ1OE=';
    const OTHER_SECRET = 'whsec_AQIDBAUGBwgJCgsMDQ4PEBESExQVFhcYGRobHB0eHyA=';
    const BODY = '{"event_type":"shipment.delivered","shipment_id":"shp_1"}';

    private static function sign($secret, $id, $ts, $body)
    {
        $key = base64_decode(substr($secret, strlen('whsec_')));
        return 'v1,' . base64_encode(hash_hmac('sha256', $id . '.' . $ts . '.' . $body, $key, true));
    }

    private function signed($body, $ts)
    {
        return array(
            'webhook-id' => 'evt_abc123',
            'webhook-timestamp' => (string) $ts,
            'webhook-signature' => self::sign(self::SPEC_SECRET, 'evt_abc123', $ts, $body),
            'X-Flowabbit-Event' => 'shipment.delivered',
        );
    }

    public function testSpecVectorSignature()
    {
        $this->assertSame(self::SPEC_SIGNATURE, self::sign(self::SPEC_SECRET, self::SPEC_ID, self::SPEC_TS, self::SPEC_BODY));
        $verifier = new WebhookVerifier(self::SPEC_SECRET, 300, null, new FakeClock(self::SPEC_TS));
        $this->expectException(FlowabbitWebhookSignatureError::class);
        $this->expectExceptionMessage('no event_type');
        $verifier->verify(array('webhook-id' => self::SPEC_ID, 'webhook-timestamp' => (string) self::SPEC_TS,
            'webhook-signature' => self::SPEC_SIGNATURE), self::SPEC_BODY);
    }

    public function testValidSignatureAccepted()
    {
        $clock = new FakeClock();
        $event = (new WebhookVerifier(self::SPEC_SECRET, 300, null, $clock))->verify($this->signed(self::BODY, (int) $clock->time()), self::BODY);
        $this->assertSame('evt_abc123', $event->getEventId());
        $this->assertSame('shipment.delivered', $event->getEventType());
        $this->assertSame('shp_1', $event->getPayload()['shipment_id']);
    }

    public function testAnyOfSpaceSeparatedSignaturesAccepted()
    {
        $clock = new FakeClock();
        $ts = (int) $clock->time();
        $headers = $this->signed(self::BODY, $ts);
        $headers['webhook-signature'] = self::sign(self::OTHER_SECRET, 'evt_abc123', $ts, self::BODY) . ' ' . $headers['webhook-signature'];
        foreach (array(self::SPEC_SECRET, self::OTHER_SECRET) as $secret) {
            $this->assertSame('evt_abc123', (new WebhookVerifier($secret, 300, null, $clock))->verify($headers, self::BODY)->getEventId());
        }
    }

    public function testBadSignatureRejected()
    {
        $clock = new FakeClock();
        $ts = (int) $clock->time();
        $verifier = new WebhookVerifier(self::SPEC_SECRET, 300, null, $clock);
        $cases = array(
            array_merge($this->signed(self::BODY, $ts), array('webhook-signature' => self::sign(self::OTHER_SECRET, 'evt_abc123', $ts, self::BODY))),
            array_merge($this->signed(self::BODY, $ts), array('webhook-id' => 'evt_other')),
            array_merge($this->signed(self::BODY, $ts), array('webhook-timestamp' => (string) ($ts - 1))),
        );
        foreach ($cases as $headers) {
            try {
                $verifier->verify($headers, self::BODY);
                $this->fail('expected signature mismatch');
            } catch (FlowabbitWebhookSignatureError $e) {
                $this->assertStringContainsString('signature mismatch', $e->getMessage());
            }
        }
        $this->expectException(FlowabbitWebhookSignatureError::class);
        $verifier->verify($this->signed(self::BODY, $ts), str_replace('shp_1', 'shp_2', self::BODY));
    }

    public function testTimestampSkewRejected()
    {
        $clock = new FakeClock();
        $verifier = new WebhookVerifier(self::SPEC_SECRET, 300, null, $clock);
        foreach (array(-301, 301) as $delta) {
            try {
                $verifier->verify($this->signed(self::BODY, (int) $clock->time() + $delta), self::BODY);
                $this->fail('expected skew error');
            } catch (FlowabbitWebhookSignatureError $e) {
                $this->assertStringContainsString('skew', $e->getMessage());
            }
        }
        $this->assertSame('evt_abc123', $verifier->verify($this->signed(self::BODY, (int) $clock->time() - 300), self::BODY)->getEventId());
    }

    public function testMissingHeaderRejected()
    {
        $clock = new FakeClock();
        $verifier = new WebhookVerifier(self::SPEC_SECRET, 300, null, $clock);
        foreach (array('webhook-id', 'webhook-timestamp', 'webhook-signature') as $name) {
            $headers = $this->signed(self::BODY, (int) $clock->time());
            unset($headers[$name]);
            try {
                $verifier->verify($headers, self::BODY);
                $this->fail('expected missing header');
            } catch (FlowabbitWebhookSignatureError $e) {
                $this->assertSame('missing header: ' . $name, $e->getMessage());
            }
        }
    }

    public function testLegacyHeadersAreNotAccepted()
    {
        $clock = new FakeClock();
        $this->expectException(FlowabbitWebhookSignatureError::class);
        (new WebhookVerifier(self::SPEC_SECRET, 300, null, $clock))->verify(array(
            'X-Flowabbit-Signature' => 'deadbeef', 'X-Flowabbit-Timestamp' => (string) (int) $clock->time(),
            'X-Flowabbit-Event-Id' => 'evt_abc123', 'X-Flowabbit-Event' => 'shipment.delivered'), self::BODY);
    }

    public function testEventTypeComesFromSignedBody()
    {
        $clock = new FakeClock();
        $verifier = new WebhookVerifier(self::SPEC_SECRET, 300, null, $clock);
        $headers = $this->signed(self::BODY, (int) $clock->time());
        $headers['X-Flowabbit-Event'] = 'spoofed.event';
        $this->assertSame('shipment.delivered', $verifier->verify($headers, self::BODY)->getEventType());
        unset($headers['X-Flowabbit-Event']);
        $this->assertSame('shipment.delivered', $verifier->verify($headers, self::BODY)->getEventType());
    }

    public function testDedupHookRaisesDuplicateEventError()
    {
        $clock = new FakeClock();
        $seen = array();
        $verifier = new WebhookVerifier(self::SPEC_SECRET, 300, function ($id) use (&$seen) {
            $seen[] = $id;
            return true;
        }, $clock);
        try {
            $verifier->verify($this->signed(self::BODY, (int) $clock->time()), self::BODY);
            $this->fail('expected duplicate');
        } catch (FlowabbitWebhookDuplicateEventError $e) {
            $this->assertSame('evt_abc123', $e->getEventId());
            $this->assertSame('shipment.delivered', $e->getEventType());
            $this->assertSame((int) $clock->time(), $e->getTimestamp());
        }
        $this->assertSame(array('evt_abc123'), $seen);
        $this->assertFalse(is_subclass_of(FlowabbitWebhookDuplicateEventError::class, FlowabbitWebhookSignatureError::class));
        $this->assertFalse(is_subclass_of(FlowabbitWebhookSignatureError::class, FlowabbitWebhookDuplicateEventError::class));
        $pass = new WebhookVerifier(self::SPEC_SECRET, 300, function ($id) { return false; }, $clock);
        $this->assertSame('evt_abc123', $pass->verify($this->signed(self::BODY, (int) $clock->time()), self::BODY)->getEventId());
    }

    public function testCaseInsensitiveHeaders()
    {
        $clock = new FakeClock();
        $headers = array_change_key_case($this->signed(self::BODY, (int) $clock->time()), CASE_UPPER);
        $this->assertSame('evt_abc123', (new WebhookVerifier(self::SPEC_SECRET, 300, null, $clock))->verify($headers, self::BODY)->getEventId());
    }

    public function testInvalidSecretRejected()
    {
        foreach (array('', 'plain-secret', 'whsec_not*base64', 'whsec_' . base64_encode(str_repeat("\0", 23))) as $secret) {
            try {
                new WebhookVerifier($secret);
                $this->fail('secret must be rejected: ' . $secret);
            } catch (\InvalidArgumentException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }
}
