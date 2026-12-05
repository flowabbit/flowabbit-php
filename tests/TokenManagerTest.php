<?php

namespace Flowabbit\Tests;

use Flowabbit\Runtime\Errors\FlowabbitOAuthError;
use Flowabbit\Runtime\TokenManager;
use PHPUnit\Framework\TestCase;

class TokenManagerTest extends TestCase
{
    private function okBody($token = 'tk', $expiresIn = 3600)
    {
        return array(
            'access_token' => $token,
            'token_type' => 'Bearer',
            'expires_in' => $expiresIn,
        );
    }

    public function testFetchCachesUntilExpiryBuffer()
    {
        $http = new FakeHttpClient();
        $clock = new FakeClock();
        $http->add('POST', '/oauth/token', 200, $this->okBody('tk', 3600));

        $mgr = new TokenManager('cid', 'secret', 'https://x.test/oauth/token', $http, 60.0, $clock);

        $t1 = $mgr->fetch();
        $t2 = $mgr->fetch();
        $this->assertSame($t1->getValue(), $t2->getValue());
        $this->assertSame('tk', $t1->getValue());
        $this->assertCount(1, $http->calls);

        $clock->advance(3600 - 60 - 1);
        $mgr->fetch();
        $this->assertCount(1, $http->calls, 'still within buffer, no re-fetch');

        $clock->advance(2);
        $mgr->fetch();
        $this->assertCount(2, $http->calls, 'buffer crossed, re-fetch');
    }

    public function testInvalidateForcesRefetch()
    {
        $http = new FakeHttpClient();
        $clock = new FakeClock();
        $http->add('POST', '/oauth/token', 200, $this->okBody());

        $mgr = new TokenManager('cid', 'secret', 'https://x.test/oauth/token', $http, 60.0, $clock);
        $mgr->fetch();
        $mgr->invalidate();
        $mgr->fetch();
        $this->assertCount(2, $http->calls);
    }

    public function testOAuthErrorResponseRaisesTypedError()
    {
        $http = new FakeHttpClient();
        $clock = new FakeClock();
        $http->add('POST', '/oauth/token', 401, array(
            'error' => 'invalid_client',
            'error_description' => 'bad secret',
        ));

        $mgr = new TokenManager('cid', 'secret', 'https://x.test/oauth/token', $http, 60.0, $clock);
        try {
            $mgr->fetch();
            $this->fail('expected FlowabbitOAuthError');
        } catch (FlowabbitOAuthError $exc) {
            $this->assertSame('invalid_client', $exc->getError());
            $this->assertSame(401, $exc->getHttpStatus());
        }
    }

    public function testEmptyCredentialsRejected()
    {
        $http = new FakeHttpClient();
        $this->expectException(\InvalidArgumentException::class);
        new TokenManager('', 'x', 'https://x/oauth/token', $http);
    }
}
