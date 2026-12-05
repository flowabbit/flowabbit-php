<?php

namespace Flowabbit\Resources\Tms;

use Flowabbit\ApiResponse;
use Flowabbit\FlowabbitClient;

/**
 * TMS manifests resource: manifest requests and batches (documents:
 * ``$client->doc()->documents()``).
 */
class Manifests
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
     * POST /tms/shipments/manifest: manifest ``$body['shipment_ids']``.
     *
     * The request as a whole succeeds; each shipment gets its own result
     * (``manifested`` / ``scheduled`` with a ``manifest_no``, ``not_required``,
     * or ``not_eligible`` with a reason). Retried on network errors / 429 /
     * 5xx: a shipment that is already manifested or scheduled comes back with
     * its existing ``manifest_no``.
     *
     * @param array $body
     *
     * @return ApiResponse
     */
    public function request(array $body)
    {
        return $this->client->internalRequest('POST', '/tms/shipments/manifest', $body, true);
    }

    /**
     * GET /tms/manifests. ``$query`` keys: ``status``, ``manifest_no``,
     * ``page`` (from 1), ``page_size`` (1-100).
     *
     * @param array $query
     *
     * @return ApiResponse
     */
    public function list(array $query = array())
    {
        return $this->client->internalRequest('GET', Paths::withQuery('/tms/manifests', $query));
    }

    /**
     * GET /tms/manifests/{manifest_no}.
     *
     * @param string $manifestNo
     *
     * @return ApiResponse
     */
    public function get($manifestNo)
    {
        return $this->client->internalRequest('GET', '/tms/manifests/' . Paths::segment('manifestNo', $manifestNo));
    }
}
