<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class FloorPlans extends BaseConfig
{
    /** @var array<string, array{image: string, markers: array<string, array{x: float, y: float}>}> */
    public array $floors = [];
}
