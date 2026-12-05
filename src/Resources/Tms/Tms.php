<?php

namespace Flowabbit\Resources\Tms;

use Flowabbit\FlowabbitClient;

/**
 * TMS resource namespace: ``$client->tms()->origins() / rates() / shipments()
 * / trackers() / manifests() / handovers()``.
 */
class Tms
{
    /** @var Origins */
    private $origins;
    /** @var Rates */
    private $rates;
    /** @var Shipments */
    private $shipments;
    /** @var Trackers */
    private $trackers;
    /** @var Manifests */
    private $manifests;
    /** @var Handovers */
    private $handovers;

    /**
     * @param FlowabbitClient $client
     */
    public function __construct(FlowabbitClient $client)
    {
        $this->origins = new Origins($client);
        $this->rates = new Rates($client);
        $this->shipments = new Shipments($client);
        $this->trackers = new Trackers($client);
        $this->manifests = new Manifests($client);
        $this->handovers = new Handovers($client);
    }

    /** @return Origins */
    public function origins()
    {
        return $this->origins;
    }

    /** @return Rates */
    public function rates()
    {
        return $this->rates;
    }

    /** @return Shipments */
    public function shipments()
    {
        return $this->shipments;
    }

    /** @return Trackers */
    public function trackers()
    {
        return $this->trackers;
    }

    /** @return Manifests */
    public function manifests()
    {
        return $this->manifests;
    }

    /** @return Handovers */
    public function handovers()
    {
        return $this->handovers;
    }
}
