<?php

it('returns a successful response from the home route', function (): void {
    $this->get('/')->assertOk();
});
