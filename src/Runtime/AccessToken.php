<?php

namespace Flowabbit\Runtime;

/**
 * OAuth2 access token + expiry. Immutable value object.
 */
class AccessToken
{
    /** @var string */
    private $value;
    /** @var float */
    private $expiresAt;
    /** @var string */
    private $tokenType;

    /**
     * @param string $value
     * @param float  $expiresAt epoch seconds when this token expires
     * @param string $tokenType
     */
    public function __construct($value, $expiresAt, $tokenType = 'Bearer')
    {
        $this->value = (string) $value;
        $this->expiresAt = (float) $expiresAt;
        $this->tokenType = (string) $tokenType;
    }

    /** @return string */
    public function getValue()
    {
        return $this->value;
    }

    /** @return float */
    public function getExpiresAt()
    {
        return $this->expiresAt;
    }

    /** @return string */
    public function getTokenType()
    {
        return $this->tokenType;
    }
}
