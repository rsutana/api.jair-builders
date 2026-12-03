<?php

test('the root answers with the api location', function () {
    $this->getJson(route('home'))
        ->assertOk()
        ->assertJsonPath('api', url('/api/v1'));
});
