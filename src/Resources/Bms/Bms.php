<?php

namespace Flowabbit\Resources\Bms;

use Flowabbit\FlowabbitClient;

/**
 * BMS resource namespaces: ``$client->bms()->accounts()``.
 */
class Bms
{
    /** @var Accounts */
    private $accounts;

    /**
     * @param FlowabbitClient $client
     */
    public function __construct(FlowabbitClient $client)
    {
        $this->accounts = new Accounts($client);
    }

    /** @return Accounts */
    public function accounts()
    {
        return $this->accounts;
    }
}
