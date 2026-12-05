<?php

namespace Flowabbit\Resources\Tms;

use Flowabbit\ApiResponse;
use Flowabbit\FlowabbitClient;

/**
 * TMS trackers resource.
 */
class Trackers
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
     * POST /tms/trackers/query: tracking by ``shipment_ids`` or
     * ``tracking_nos``. Read-only, so it is retried like a GET.
     *
     * @param array $body
     *
     * @return ApiResponse
     */
    public function query(array $body)
    {
        return $this->client->internalRequest('POST', '/tms/trackers/query', $body, true);
    }
}
