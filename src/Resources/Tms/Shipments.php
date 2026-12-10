<?php

namespace Flowabbit\Resources\Tms;

use Flowabbit\ApiResponse;
use Flowabbit\FlowabbitClient;

/**
 * TMS shipments resource: create, modify, query, get, cancel and split (labels:
 * ``$client->doc()->documents()``).
 */
class Shipments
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
     * POST /tms/shipments.
     *
     * Every entry in ``$body['shipments']`` must carry ``reference_no`` (your
     * own order number). The customer is taken from the OAuth token; do not
     * send ``customer_id``.
     *
     * Retries on network errors / 429 / 5xx happen only when every entry has
     * a non-blank ``reference_no``. A replayed entry that the server already
     * created comes back as ``SHIPMENT_REFERENCE_EXISTS`` with the existing
     * ``shipment_id``; treat it as "already created" when that id is the one
     * you expect.
     *
     * @param array $body
     *
     * @return ApiResponse
     */
    public function create(array $body)
    {
        return $this->client->internalRequest(
            'POST',
            '/tms/shipments',
            $body,
            self::allEntriesHaveReferenceNo($body)
        );
    }

    /**
     * POST /tms/shipments/modify.
     *
     * Replace a shipment that has no label yet, located by its ``reference_no``;
     * ``$body`` is one create entry with a new ``selected_rate_id``. The old
     * charge is refunded and the new quote charged. A shipment that already has
     * a label returns ``SHIPMENT_HAS_LABEL`` (cancel it, then create it again
     * with the same ``reference_no``).
     *
     * Never retried automatically: a lost response may hide a modify that
     * succeeded, and its quote is single-use; re-quote or read the shipment
     * before trying again.
     *
     * @param array $body
     *
     * @return ApiResponse
     */
    public function modify(array $body)
    {
        return $this->client->internalRequest('POST', '/tms/shipments/modify', $body, false);
    }

    /**
     * POST /tms/shipments/query: look shipments up by ``shipment_ids`` or
     * ``reference_nos``. Read-only, so it is retried like a GET.
     *
     * @param array $body
     *
     * @return ApiResponse
     */
    public function query(array $body)
    {
        return $this->client->internalRequest('POST', '/tms/shipments/query', $body, true);
    }

    /**
     * GET /tms/shipments/{id}.
     *
     * @param string $shipmentId
     *
     * @return ApiResponse
     */
    public function get($shipmentId)
    {
        return $this->client->internalRequest('GET', '/tms/shipments/' . Paths::segment('shipmentId', $shipmentId));
    }

    /**
     * POST /tms/shipments/{id}/cancel.
     *
     * Retried on network errors / 429 / 5xx: cancelling a shipment that is
     * already cancelled, voided or being cancelled returns its current status
     * instead of acting again.
     *
     * @param string $shipmentId
     *
     * @return ApiResponse
     */
    public function cancel($shipmentId)
    {
        return $this->client->internalRequest(
            'POST',
            '/tms/shipments/' . Paths::segment('shipmentId', $shipmentId) . '/cancel',
            null,
            true
        );
    }

    /**
     * POST /tms/shipments/{id}/split.
     *
     * Split a shipment by package into new shipments before it is handed over
     * to the carrier. ``$body['groups']`` lists the package numbers (from 1) of
     * each new shipment, in order; the optional ``$body['reference_nos']``
     * gives each new shipment its ``reference_no`` (default
     * ``<original reference_no>-<group number>``) and the optional
     * ``$body['item_packages']`` assigns a package to declared items that have
     * none. Each new shipment is quoted and charged; an original shipment that
     * is still active goes into cancellation and is refunded when the
     * cancellation completes. The response lists the new shipment IDs in group
     * order.
     *
     * Never retried automatically: a lost response may hide a split that
     * succeeded, and repeating it returns ``SHIPMENT_SPLIT_ALREADY``; read the
     * shipment with ``get()`` before trying again.
     *
     * @param string $shipmentId
     * @param array  $body
     *
     * @return ApiResponse
     */
    public function split($shipmentId, array $body)
    {
        return $this->client->internalRequest(
            'POST',
            '/tms/shipments/' . Paths::segment('shipmentId', $shipmentId) . '/split',
            $body,
            false
        );
    }

    /**
     * True when ``$body['shipments']`` is a non-empty list and every entry
     * carries a ``reference_no`` string that is non-blank after trimming. The
     * server keeps ``reference_no`` unique per customer among active
     * shipments, so replaying such a request cannot create a second shipment.
     *
     * @param array $body
     *
     * @return bool
     */
    public static function allEntriesHaveReferenceNo(array $body)
    {
        if (!isset($body['shipments']) || !is_array($body['shipments']) || count($body['shipments']) === 0) {
            return false;
        }
        foreach ($body['shipments'] as $entry) {
            if (!is_array($entry) || !isset($entry['reference_no']) || !is_string($entry['reference_no'])) {
                return false;
            }
            if (trim($entry['reference_no']) === '') {
                return false;
            }
        }
        return true;
    }
}
