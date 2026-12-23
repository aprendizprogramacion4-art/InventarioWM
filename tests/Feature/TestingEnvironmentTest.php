<?php

namespace Tests\Feature;

use Tests\TestCase;

class TestingEnvironmentTest extends TestCase
{
    public function test_suite_uses_its_own_environment_file_instead_of_the_local_installation(): void
    {
        $this->assertSame('.env.testing', $this->app->environmentFile());
        $this->assertFileIsReadable($this->app->environmentFilePath());
    }
}
