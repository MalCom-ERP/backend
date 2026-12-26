<?php

namespace App\Strategies;

class SuperetteStrategy extends BaseNatureStrategy
{
    public function getAvailableUnits(): array
    {
        return $this->nature->config['units'] ?? [
            'unité',
            'paquet',
            'pack',
            'carton',
            'sac',
            'bouteille',
            'lot',
            'kg',
            'litre',
        ];
    }

    public function getFrontendConfig(): array
    {
        return [
            'slug' => $this->nature->slug,
            'name' => $this->nature->name,
            'units' => $this->getAvailableUnits(),
            'features' => [
                'barcode_first' => true,
                'multi_barcode' => true,
                'rayons' => true,
                'fefo' => true,
                'promotions' => true,
                'labels' => true,
            ],
        ];
    }
}
