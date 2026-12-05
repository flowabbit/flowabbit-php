<?php

namespace Flowabbit\Runtime\Errors;

/**
 * Batch entry-level error (OpenAPI V1EntryError schema).
 *
 * NOT thrown — returned as a value inside batch result arrays. Iterate
 * batch results and check `instanceof FlowabbitBatchEntryError`.
 *
 * The "Batch" prefix distinguishes entry-level errors from per-request
 * errors; the Python, Java and Go SDKs use the same name.
 */
class FlowabbitBatchEntryError
{
    /** @var string */
    private $errorCode;
    /** @var string */
    private $apiMessage;
    /** @var string */
    private $requestId;
    /** @var int */
    private $index;

    /**
     * @param string $errorCode
     * @param string $message
     * @param string $requestId
     * @param int    $index
     */
    public function __construct($errorCode, $message, $requestId = '', $index = -1)
    {
        $this->errorCode = $errorCode;
        $this->apiMessage = $message;
        $this->requestId = $requestId;
        $this->index = $index;
    }

    /** @return string */
    public function getErrorCode()
    {
        return $this->errorCode;
    }

    /** @return string */
    public function getApiMessage()
    {
        return $this->apiMessage;
    }

    /** @return string */
    public function getRequestId()
    {
        return $this->requestId;
    }

    /** @return int */
    public function getIndex()
    {
        return $this->index;
    }
}
