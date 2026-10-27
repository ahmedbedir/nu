<?php
namespace App\Domain\Geo\Contracts;
interface RoutingProvider
{
    /** @return array{seconds:int,metres:int,source:string,is_estimate:bool} */
    public function route(float $fromLat, float $fromLng, float $toLat, float $toLng): array;
}