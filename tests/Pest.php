<?php

/*
 * Hier staat de gezamenlijke testinstelling van Pest.
 */

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
 * De featuretests gebruiken de Laravel-testklasse. De pakkettests kiezen zelf wanneer ze hun
 * testdatabase verversen.
 */

pest()->extend(TestCase::class)
 // ->use(RefreshDatabase::class)
    ->in('Feature');

/*
 * Dit is een standaardvoorbeeld van een extra controle bij expect.
 */

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
 * Hier is plek voor een gedeelde testhelper. Het voorbeeld hieronder doet op dit moment niets.
 */

function something()
{
    // Voorbeeld van een gedeelde helper.
}
