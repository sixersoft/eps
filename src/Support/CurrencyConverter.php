<?php

namespace Sixersoft\Eps\Support;

class CurrencyConverter
{
    protected array $config;

    public function __construct(array $config = [])
    {
        $this->config = array_merge([
            'enabled' => false,
            'default_to' => 'BDT',
            'rates' => [
                'USD' => 117.50,
                'EUR' => 127.00,
                'GBP' => 150.00,
                'INR' => 1.40,
            ],
        ], $config);
    }

    /**
     * Convert amount from one currency to another.
     * Currently supports only to BDT using manual rates (easy to extend).
     */
    public function convert(float $amount, string $from, string $to = 'BDT'): float
    {
        $from = strtoupper($from);
        $to = strtoupper($to);

        if (!$this->config['enabled'] || $from === $to) {
            return $amount;
        }

        // Only BDT target is fully supported right now (as EPS expects BDT)
        if ($to !== 'BDT') {
            // Future: support other conversions if needed
            return $amount;
        }

        $rate = $this->config['rates'][$from] ?? 1.0;

        return round($amount * $rate, 2);
    }

    /**
     * Get current exchange rates.
     */
    public function getRates(): array
    {
        return $this->config['rates'] ?? [];
    }

    /**
     * Update a rate at runtime (useful for live rates).
     */
    public function setRate(string $currency, float $rate): self
    {
        $this->config['rates'][strtoupper($currency)] = $rate;
        return $this;
    }

    /**
     * Enable or disable conversion.
     */
    public function setEnabled(bool $enabled): self
    {
        $this->config['enabled'] = $enabled;
        return $this;
    }

    /**
     * Check if conversion is enabled.
     */
    public function isEnabled(): bool
    {
        return $this->config['enabled'] ?? false;
    }
}
