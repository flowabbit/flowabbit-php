<?php

namespace Flowabbit\Resources\Tms;

use Flowabbit\ApiResponse;
use Flowabbit\FlowabbitClient;

/**
 * TMS origins resource.
 */
class Origins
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
     * GET /tms/origins: the ship-from origins available to you.
     *
     * @return ApiResponse
     */
    public function list()
    {
        return $this->client->internalRequest('GET', '/tms/origins');
    }
}
