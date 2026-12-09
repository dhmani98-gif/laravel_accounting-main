<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class AccessibilityShellContractTest extends TestCase
{
    public function test_application_shell_exposes_named_main_landmark_and_explicit_control_states(): void
    {
        $source = File::get(resource_path('views/layouts/app.blade.php'));

        $this->assertStringContainsString('<main id="main-content"', $source);
        $this->assertStringContainsString('aria-label="{{ __(\'navigation.main_navigation\') }}"', $source);
        $this->assertStringContainsString('aria-expanded="false"', $source);
        $this->assertStringContainsString('aria-controls="sidebar"', $source);
        $this->assertStringContainsString('aria-label="{{ __(\'navigation.close_alert\') }}"', $source);
    }
}
