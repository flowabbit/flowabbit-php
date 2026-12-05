<?php

namespace Flowabbit\Resources\Tms;

use Flowabbit\ApiResponse;
use Flowabbit\FlowabbitClient;

/**
 * TMS rates resource.
 */
class Rates
{
    /** @var FlowabbitClient */
    private $client;

    /**
     * @param FlowabbitClient $client
     */
    public function __construct(FlowabbitClient $client)
    {
        $this->client = $client;
    }

    /**
     * POST /tms/rates: quote ``$body['requests']``. A quote charges nothing,
     * so it is retried like a GET; a retry may return new ``rate_id`` values.
     *
     * @param array $body
     *
     * @return ApiResponse
     */
    public function list(array $body)
    {
        return $this->client->internalRequest('POST', '/tms/rates', $body, true);
    }
}
