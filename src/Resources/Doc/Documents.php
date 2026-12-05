<?php

namespace Flowabbit\Resources\Doc;

use Flowabbit\ApiResponse;
use Flowabbit\BinaryResponse;
use Flowabbit\FlowabbitClient;
use Flowabbit\Resources\Tms\Paths;

/**
 * Documents of a parent record: ``$refType`` is ``waybill`` (``$ref`` =
 * shipment ID ``shp_…``), ``manifest`` (manifest batch number) or
 * ``handover`` (handover number). Parameters are sent as given; the SDK does
 * not filter or reorder documents. Every operation is a GET and is retried
 * automatically on network error / 429 / 5xx.
 */
class Documents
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
     * GET /doc/documents: the active documents of one parent record that you
     * can see, each with its ``download_path``.
     *
     * @param string $refType
     * @param string $ref
     *
     * @return ApiResponse
     */
    public function list($refType, $ref)
    {
        return $this->client->internalRequest(
            'GET',
            Paths::withQuery('/doc/documents', array('ref_type' => $refType, 'ref' => $ref))
        );
    }

    /**
     * GET /doc/documents/{id}: one document (any status).
     *
     * @param string $documentId
     *
     * @return ApiResponse
     */
    public function get($documentId)
    {
        return $this->client->internalRequest('GET', '/doc/documents/' . Paths::segment('documentId', $documentId));
    }

    /**
     * GET /doc/documents/{id}/file: the document file. A stored file answers
     * 302 with a short-lived signed link; the SDK follows it without the
     * ``Authorization`` header. A handover sheet is rendered on demand and
     * returned as PDF directly.
     *
     * @param string $documentId
     *
     * @return BinaryResponse
     */
    public function download($documentId)
    {
        return $this->client->internalDownload(
            '/doc/documents/' . Paths::segment('documentId', $documentId) . '/file'
        );
    }

    /**
     * GET /doc/documents/merged: one PDF merging documents of the parent
     * record page by page.
     *
     * ``$options`` keys (all optional): ``types``, ``sources``,
     * ``print_media``, ``document_ids``. List values may be a comma-separated
     * string or an array (joined with ``,`` in order). By default only active
     * carrier-side documents are merged (``sources`` defaults to ``carrier`` on
     * the server); pass ``sources`` (carrier, customer) or ``document_ids`` to
     * include the documents you uploaded. ``document_ids`` (at most 50, no
     * duplicates) is merged in the given order and makes the server ignore
     * ``types``, ``sources`` and ``print_media``.
     *
     * @param string $refType
     * @param string $ref
     * @param array  $options
     *
     * @return BinaryResponse
     */
    public function merged($refType, $ref, array $options = array())
    {
        $unknown = array_diff(array_keys($options), array('types', 'sources', 'print_media', 'document_ids'));
        if (count($unknown) > 0) {
            throw new \InvalidArgumentException('unknown merged option: ' . implode(', ', $unknown));
        }
        $query = array('ref_type' => $refType, 'ref' => $ref);
        foreach ($options as $key => $value) {
            $query[$key] = is_array($value) ? (count($value) > 0 ? implode(',', $value) : null) : $value;
        }
        return $this->client->internalDownload(Paths::withQuery('/doc/documents/merged', $query));
    }

    /**
     * GET /doc/document-types: the document types you may receive (open
     * enum: ignore types you do not know).
     *
     * @return ApiResponse
     */
    public function types()
    {
        return $this->client->internalRequest('GET', '/doc/document-types');
    }
}
