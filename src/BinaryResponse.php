<?php

namespace Flowabbit;

use Flowabbit\Http\HttpResponse;
use Flowabbit\Runtime\RateLimitInfo;

/**
 * A downloaded file (label, carrier form, handover sheet).
 *
 * ``getContent()`` is the response body as raw bytes, never parsed as JSON;
 * ``getContentType()`` is the ``Content-Type`` header ('' when absent);
 * ``getFilename()`` comes from ``Content-Disposition`` when the server sends
 * one (null otherwise) and is the server's suggestion only: sanitize it
 * before using it as a local path.
 */
class BinaryResponse
{
    /** @var string */
    private $content;
    /** @var string */
    private $contentType;
    /** @var string|null */
    private $filename;
    /** @var RateLimitInfo */
    private $rateLimit;
    /** @var string */
    private $requestId;
    /** @var int */
    private $httpStatus;
    /** @var HttpResponse */
    private $raw;

    /**
     * @param string        $content
     * @param string        $contentType
     * @param string|null   $filename
     * @param RateLimitInfo $rateLimit
     * @param string        $requestId
     * @param int           $httpStatus
     * @param HttpResponse  $raw
     */
    public function __construct(
        $content,
        $contentType,
        $filename,
        RateLimitInfo $rateLimit,
        $requestId,
        $httpStatus,
        HttpResponse $raw
    ) {
        $this->content = (string) $content;
        $this->contentType = (string) $contentType;
        $this->filename = $filename === null ? null : (string) $filename;
        $this->rateLimit = $rateLimit;
        $this->requestId = (string) $requestId;
        $this->httpStatus = (int) $httpStatus;
        $this->raw = $raw;
    }

    /** @return string raw bytes */
    public function getContent()
    {
        return $this->content;
    }

    /** @return string */
    public function getContentType()
    {
        return $this->contentType;
    }

    /** @return string|null */
    public function getFilename()
    {
        return $this->filename;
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
