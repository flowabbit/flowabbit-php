<?php

namespace Flowabbit;

use Flowabbit\Http\HttpResponse;
use Flowabbit\Runtime\RateLimitInfo;

/**
 * Wrapper exposing parsed JSON ``data`` and rate-limit info on a response.
 *
 * ``data`` is the **untyped** parsed JSON body — either an associative
 * array (object response), an indexed array (array response), or null
 * (204 / empty body).
 */
class ApiResponse
{
    /** @var array|null associative or numeric array; null = empty body */
    private $data;
    /** @var RateLimitInfo */
    private $rateLimit;
    /** @var string */
    private $requestId;
    /** @var int */
    private $httpStatus;
    /** @var HttpResponse */
    private $raw;

    /**
     * @param array|null    $data
     * @param RateLimitInfo $rateLimit
     * @param string        $requestId
     * @param int           $httpStatus
     * @param HttpResponse  $raw
     */
    public function __construct($data, RateLimitInfo $rateLimit, $requestId, $httpStatus, HttpResponse $raw)
    {
        $this->data = $data;
        $this->rateLimit = $rateLimit;
        $this->requestId = (string) $requestId;
        $this->httpStatus = (int) $httpStatus;
        $this->raw = $raw;
    }

    /** @return array|null */
    public function getData()
    {
        return $this->data;
    }

    /** @return RateLimitInfo */
    public function getRateLimit()
    {
        return $this->rateLimit;
    }

    /** @return string */
    public function getRequestId()
    {
        return $this->requestId;
    }

    /** @return int */
    public function getHttpStatus()
    {
        return $this->httpStatus;
    }

    /** @return HttpResponse */
    public function getRaw()
    {
        return $this->raw;
    }
}
