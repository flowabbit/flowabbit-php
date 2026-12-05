<?php

namespace Flowabbit\Runtime\Errors;

/**
 * Maps (http_status, Problem Details body) to a typed exception class.
 *
 * 5 HTTP status classes only. Callers should switch on getErrorCode().
 */
class ErrorMapper
{
    /**
     * @param int   $httpStatus
     * @param array $body        parsed Problem Details body
     * @param mixed $rawResponse
     *
     * @return FlowabbitApiError
     */
    public static function fromResponse($httpStatus, array $body = [], $rawResponse = null)
    {
        // Problem Details wire: code / detail / request_id. Legacy fields and
        // the OAuth token-endpoint fields (error, error_description) are not
        // read here; TokenManager has its own RFC 6749 adapter.
        $errorCode = 'unknown_error';
        if (isset($body['code']) && is_string($body['code']) && $body['code'] !== '') {
            $errorCode = $body['code'];
        }

        $message = '';
        if (isset($body['detail']) && is_string($body['detail'])) {
            $message = $body['detail'];
        }

        $requestId = '';
        if (isset($body['request_id']) && is_string($body['request_id'])) {
            $requestId = $body['request_id'];
        }

        if ($httpStatus === 401 || $httpStatus === 403) {
            return new FlowabbitAuthError($errorCode, $message, $requestId, $httpStatus, $rawResponse);
        }
        if ($httpStatus === 429) {
            return new FlowabbitRateLimitError($errorCode, $message, $requestId, $httpStatus, $rawResponse);
        }
        if ($httpStatus >= 400 && $httpStatus < 500) {
            return new FlowabbitValidationError($errorCode, $message, $requestId, $httpStatus, $rawResponse);
        }
        if ($httpStatus >= 500 && $httpStatus < 600) {
            return new FlowabbitServerError($errorCode, $message, $requestId, $httpStatus, $rawResponse);
        }
        return new FlowabbitApiError($errorCode, $message, $requestId, $httpStatus, $rawResponse);
    }
}
