<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ViewRouteContractTest extends TestCase
{
    public function test_product_report_routes_are_available_without_a_locale_prefix(): void
    {
        $this->assertSame('/reports/product-movements', parse_url(route('reports.product-movements'), PHP_URL_PATH));
        $this->assertSame('/reports/product-performance', parse_url(route('reports.product-performance'), PHP_URL_PATH));
        $this->assertSame('/reports/product-tracking', parse_url(route('reports.product-tracking'), PHP_URL_PATH));

        $this->get('/reports/product-movements')->assertRedirect('/login');
        $this->get('/reports/product-performance')->assertRedirect('/login');
        $this->get('/reports/product-tracking')->assertRedirect('/login');
    }

    public function test_report_views_only_reference_registered_named_routes(): void
    {
        $viewFiles = [
            resource_path('views/reports/product_movements.blade.php'),
            resource_path('views/reports/product_performance.blade.php'),
            resource_path('views/reports/product_tracking.blade.php'),
        ];

        foreach ($viewFiles as $viewFile) {
            $source = File::get($viewFile);
            preg_match_all("~route\\(['\"]([^'\"]+)['\"]~", $source, $matches);

            foreach (array_unique($matches[1]) as $routeName) {
                $this->assertTrue(
                    Route::has($routeName),
                    sprintf('%s references missing named route [%s].', basename($viewFile), $routeName),
                );
            }
        }
    }
}
