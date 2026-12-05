<?php

namespace Flowabbit\Resources\Tms;

use Flowabbit\ApiResponse;
use Flowabbit\FlowabbitClient;

/**
 * TMS handovers resource: handover records and item removal (documents:
 * ``$client->doc()->documents()``).
 */
class Handovers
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
     * POST /tms/handovers: hand over ``$body['shipment_ids']``.
     *
     * The request as a whole succeeds; each shipment gets its own result.
     * Retried on network errors / 429 / 5xx: a shipment that is already in a
     * handover record comes back as ``already_handed_over`` with that
     * record's ``handover_no``.
     *
     * @param array $body
     *
     * @return ApiResponse
     */
    public function create(array $body)
    {
        return $this->client->internalRequest('POST', '/tms/handovers', $body, true);
    }

    /**
     * GET /tms/handovers. ``$query`` keys: ``status``, ``handover_no``,
     * ``page`` (from 1), ``page_size`` (1-100).
     *
     * @param array $query
     *
     * @return ApiResponse
     */
    public function list(array $query = array())
    {
        return $this->client->internalRequest('GET', Paths::withQuery('/tms/handovers', $query));
    }

    /**
     * GET /tms/handovers/{handover_no}.
     *
     * @param string $handoverNo
     *
     * @return ApiResponse
     */
    public function get($handoverNo)
    {
        return $this->client->internalRequest('GET', '/tms/handovers/' . Paths::segment('handoverNo', $handoverNo));
    }

    /**
     * GET /tms/handovers/by-document/{document_no}: the records listing a
     * carrier form number, handover number or manifest number.
     *
     * @param string $documentNo
     *
     * @return ApiResponse
     */
    public function findByDocument($documentNo)
    {
        return $this->client->internalRequest(
            'GET',
            '/tms/handovers/by-document/' . Paths::segment('documentNo', $documentNo)
        );
    }

    /**
     * POST /tms/handovers/{handover_no}/items/remove: remove
     * ``$body['shipment_ids']`` from the record, with ``$body['reason']``.
     *
     * Never retried automatically: replaying a removal that succeeded
     * returns ``TMS_HANDOVER_ITEM_NOT_REVOCABLE``; read the record with
     * ``get()`` before trying again.
     *
     * @param string $handoverNo
     * @param array  $body
     *
     * @return ApiResponse
     */
    public function removeItems($handoverNo, array $body)
    {
        return $this->client->internalRequest(
            'POST',
            '/tms/handovers/' . Paths::segment('handoverNo', $handoverNo) . '/items/remove',
            $body,
            false
        );
    }
}
