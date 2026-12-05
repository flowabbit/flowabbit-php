<?php

namespace Flowabbit\Runtime\Errors;

/**
 * OAuth2 token endpoint failure (RFC 6749 §5.2 OAuthTokenError schema).
 */
class FlowabbitOAuthError extends FlowabbitError
{
    /** @var string */
    private $error;
    /** @var string|null */
    private $errorDescription;
    /** @var int|null */
    private $httpStatus;
    /** @var mixed */
    private $rawResponse;

    /**
     * @param string      $error
     * @param string|null $errorDescription
     * @param int|null    $httpStatus
     * @param mixed       $rawResponse
     */
    public function __construct($error, $errorDescription = null, $httpStatus = null, $rawResponse = null)
    {
        $message = 'OAuth error: ' . $error;
        if ($errorDescription !== null && $errorDescription !== '') {
            $message .= ' — ' . $errorDescription;
        }
        parent::__construct($message);
        $this->error = $error;
        $this->errorDescription = $errorDescription;
        $this->httpStatus = $httpStatus;
        $this->rawResponse = $rawResponse;
    }

    /** @return string */
    public function getError()
    {
        return $this->error;
    }

    /** @return string|null */
    public function getErrorDescription()
    {
        return $this->errorDescription;
    }

    /** @return int|null */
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
