<?php

/*
 * De facturatie-API gebruikt Sanctum-tokens. Deze lege lijst voorkomt dat Sanctum daarvoor de gewone
 * websessie probeert.
 */

return [
    'guard' => [],
];
