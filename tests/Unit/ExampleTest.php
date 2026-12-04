<?php

/*
 * Dit eenvoudige voorbeeld controleert of Pest een unit test kan starten en een verwachting kan
 * uitvoeren.
 */

test('that true is true', function () {
    expect(true)->toBeTrue();
});
