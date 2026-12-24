<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class InternalTemplateLocalizationTest extends TestCase
{
    public function test_core_internal_templates_do_not_contain_hardcoded_arabic_copy(): void
    {
        $templates = [
            resource_path('views/dashboard.blade.php'),
            resource_path('views/settings.blade.php'),
            resource_path('views/tax/forms.blade.php'),
            resource_path('views/login.blade.php'),
        ];

        foreach ($templates as $template) {
            $source = File::get($template);

            $this->assertDoesNotMatchRegularExpression(
                '/[\x{0600}-\x{06FF}]/u',
                $source,
                sprintf('%s still contains hardcoded Arabic copy.', basename($template)),
            );
        }
    }

    public function test_workspace_translation_catalog_has_matching_keys_in_all_supported_locales(): void
    {
        $catalogs = array_map(
            static fn (string $locale): array => require resource_path("lang/{$locale}/workspace.php"),
            ['ar', 'en', 'de'],
        );

        $keys = array_keys($catalogs[0]);

        foreach ($catalogs as $catalog) {
            $this->assertSame($keys, array_keys($catalog));
        }
    }
}
