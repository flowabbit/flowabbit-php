<?php

namespace Flowabbit\Runtime\Errors;

/**
 * Business endpoint error (CustomerErrorResponse envelope).
 *
 * 5 HTTP status classes. Callers should switch on getErrorCode() (see the
 * error directory in the API documentation).
 */
class FlowabbitApiError extends FlowabbitError
{
    /** @var string */
    private $errorCode;
    /** @var string */
    private $apiMessage;
    /** @var string */
    private $requestId;
    /** @var int */
    private $httpStatus;
    /** @var mixed */
    private $rawResponse;

    /**
     * @param string $errorCode
     * @param string $message
     * @param string $requestId
     * @param int    $httpStatus
     * @param mixed  $rawResponse
     */
    public function __construct($errorCode, $message, $requestId, $httpStatus, $rawResponse = null)
    {
        parent::__construct('[' . $httpStatus . ' ' . $errorCode . '] ' . $message);
        $this->errorCode = $errorCode;
        $this->apiMessage = $message;
        $this->requestId = $requestId;
        $this->httpStatus = $httpStatus;
        $this->rawResponse = $rawResponse;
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
    public function getHttpStatus()
    {
        return $this->httpStatus;
    }

    /** @return mixed */
    public function getRawResponse()
    {
        return $this->rawResponse;
    }
}
