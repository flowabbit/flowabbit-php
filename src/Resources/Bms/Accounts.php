<?php

namespace Flowabbit\Resources\Bms;

use Flowabbit\ApiResponse;
use Flowabbit\FlowabbitClient;
use Flowabbit\Resources\Tms\Paths;

/**
 * BMS accounts (wallets) resource.
 */
class Accounts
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
     * GET /bms/accounts: your wallets, one per currency. ``$currency`` (ISO 4217,
     * upper case, e.g. ``USD``) narrows the list to that currency.
     *
     * @param string|null $currency
     * @return ApiResponse
     */
    public function list($currency = null)
    {
        return $this->client->internalRequest('GET', Paths::withQuery('/bms/accounts', array('currency' => $currency)));
    }
}
