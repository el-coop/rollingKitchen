<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function assertPdfDownload($response, $filename) {
        $filename = str_replace("'", '', $filename);
        $response->assertHeader('Content-Type', 'application/pdf');
        $response->assertHeader('Content-Disposition', "attachment; filename=\"{$filename}\"");
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }
}
