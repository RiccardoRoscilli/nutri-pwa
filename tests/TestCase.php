<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // I test verificano il comportamento, non gli asset compilati: in CI public/build non esiste.
        $this->withoutVite();
    }
}
