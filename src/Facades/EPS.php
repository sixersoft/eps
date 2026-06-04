<?php

namespace Sixersoft\Eps\Facades;

use Illuminate\Support\Facades\Facade;
use Sixersoft\Eps\EPS as EPSClient;

/**
 * @method static array initializePayment(array $data)
 * @method static array verifyTransaction(string $merchantTransactionId)
 * @method static string|null getToken()
 * @method static string generateHash(string $data)
 * @method static float convertToBDT(float $amount, string $fromCurrency = 'USD')
 * @method static \Sixersoft\Eps\Support\CurrencyConverter currency()
 * @method static self setConfig(array $config)
 * @method static array getConfig()
 *
 * @see \Sixersoft\Eps\EPS
 */
class EPS extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return EPSClient::class;
    }
}
