<?php

/*
 * Een kleine controle om te zien of de startpagina op een gewoon webverzoek antwoord geeft.
 */

test('the application returns a successful response', function () {
    $response = $this->get('/');

    $response->assertStatus(200);
});
