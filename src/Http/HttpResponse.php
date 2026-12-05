<?php

namespace Flowabbit\Http;

/**
 * Immutable HTTP response value object.
 *
 * Headers are an associative array of name => string (single value). If the
 * underlying transport returns multi-value headers, they are joined with
 * ", " before being placed here.
 */
class HttpResponse
{
    /** @var int */
    private $status;
    /** @var array */
    private $headers;
    /** @var string */
    private $body;

    /**
     * @param int    $status
     * @param array  $headers
     * @param string $body
     */
    public function __construct($status, array $headers = array(), $body = '')
    {
        $this->status = (int) $status;
        $this->headers = $headers;
        $this->body = (string) $body;
    }

    /** @return int */
    public function getStatus()
    {
        return $this->status;
    }

    /** @return array */
    public function getHeaders()
    {
        return $this->headers;
    }

    /** @return string */
    public function getBody()
    {
        return $this->body;
    }

    /**
     * Decode the body as JSON. Returns null on parse failure (callers
     * typically pass this to ErrorMapper which tolerates non-array bodies).
     *
     * @return mixed
     */
    public function json()
    {
        if ($this->body === '') {
            return null;
        }
        $decoded = json_decode($this->body, true);
        return $decoded;
    }
}
