<?php

namespace Flowabbit\Tests;

use Flowabbit\Runtime\RateLimitInfo;
use PHPUnit\Framework\TestCase;

class RateLimitInfoTest extends TestCase
{
    public function testRfc9333FullSet()
    {
        $info = RateLimitInfo::fromHeaders(array(
            'RateLimit-Limit' => '100',
            'RateLimit-Remaining' => '57',
            'RateLimit-Reset' => '30',
            'RateLimit-Policy' => '100;w=60',
        ));
        $this->assertSame(100, $info->getLimit());
        $this->assertSame(57, $info->getRemaining());
        $this->assertSame(30, $info->getReset());
        $this->assertSame('100;w=60', $info->getPolicy());
        $this->assertTrue($info->isPresent());
    }

    public function testLegacyXRateLimitFallbackPerField()
    {
        $info = RateLimitInfo::fromHeaders(array(
            'X-RateLimit-Limit' => '50',
            'X-RateLimit-Remaining' => '10',
            'X-RateLimit-Reset' => '120',
        ));
        $this->assertSame(50, $info->getLimit());
        $this->assertSame(10, $info->getRemaining());
        $this->assertSame(120, $info->getReset());
        $this->assertNull($info->getPolicy());
    }

    public function testRfc9333WinsOverLegacyWhenBothPresent()
    {
        $info = RateLimitInfo::fromHeaders(array(
            'RateLimit-Limit' => '100',
            'X-RateLimit-Limit' => '50',
        ));
        $this->assertSame(100, $info->getLimit());
    }

    public function testMissingHeadersReturnsAllNull()
    {
        $info = RateLimitInfo::fromHeaders(array());
        $this->assertNull($info->getLimit());
        $this->assertNull($info->getRemaining());
        $this->assertNull($info->getReset());
        $this->assertNull($info->getPolicy());
        $this->assertFalse($info->isPresent());
    }

    public function testPartialHeadersOnlyPolicy()
    {
        $info = RateLimitInfo::fromHeaders(array('RateLimit-Policy' => 'fail-open'));
        $this->assertSame('fail-open', $info->getPolicy());
        $this->assertNull($info->getLimit());
        $this->assertNull($info->getRemaining());
        $this->assertNull($info->getReset());
    }

    public function testCaseInsensitiveParsing()
    {
        $info = RateLimitInfo::fromHeaders(array(
            'ratelimit-limit' => '200',
            'RateLimit-REMAINING' => '150',
        ));
        $this->assertSame(200, $info->getLimit());
        $this->assertSame(150, $info->getRemaining());
    }

    public function testNonIntegerValuesSilentlyDropped()
    {
        $info = RateLimitInfo::fromHeaders(array(
            'RateLimit-Limit' => 'abc',
            'RateLimit-Reset' => '12',
        ));
        $this->assertNull($info->getLimit());
        $this->assertSame(12, $info->getReset());
    }
}
