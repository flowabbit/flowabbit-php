<?php

namespace Flowabbit\Resources\Doc;

use Flowabbit\FlowabbitClient;

/**
 * Document center namespace: ``$client->doc()->documents()``.
 */
class Doc
{
    /** @var Documents */
    private $documents;

    /**
     * @param FlowabbitClient $client
     */
    public function __construct(FlowabbitClient $client)
    {
        $this->documents = new Documents($client);
    }

    /** @return Documents */
    public function documents()
    {
        return $this->documents;
    }
}
