<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

require_once __DIR__ . '/bootstrap.php';

use ReflectionMethod;
use ReflectionProperty;

/**
 * Integration coverage for the configuration files in the "config" folder (templatePages.php,
 * userFields.php) as they are loaded by the module, and for the cached list of page classes.
 */
final class ModuleConfigFilesIntegrationTest extends IntegrationTestCase
{
    public function testEveryTemplatePageHasAPageClass(): void
    {
        $module = $this->wire('modules')->get('FrontendLoginRegister');
        $templatePages = $this->property($module, 'templatePages');
        $classes = $this->callGetAllClasses($module);

        foreach ($templatePages as $templateName => $properties) {
            $this->assertArrayHasKey($templateName, $classes);
            $this->assertSame($classes[$templateName], $properties['className']);
        }
        $this->assertArrayNotHasKey('fl_frontendloginregisterpages', $classes);
    }

    public function testThePagesFolderIsReadOnlyOnce(): void
    {
        $module = $this->wire('modules')->get('FrontendLoginRegister');
        $first = $this->callGetAllClasses($module);

        // a changed cache must be returned as it is - so the folder has not been read again
        $cached = new ReflectionProperty($module, 'pageClasses');
        $cached->setAccessible(true);
        $cached->setValue($module, ['fl_testpage' => 'TestPage']);
        try {
            $this->assertSame(['fl_testpage' => 'TestPage'], $this->callGetAllClasses($module));
        } finally {
            $cached->setValue($module, $first);
        }
    }

    public function testNoIndexPagesAreNotListedInTheSitemap(): void
    {
        $module = $this->wire('modules')->get('FrontendLoginRegister');

        foreach ($this->property($module, 'templatePages') as $templateName => $properties) {
            if ($properties['noIndex']) {
                $this->assertSame(0, $properties['sitemap'], $templateName . ' is noindex but in the sitemap');
            }
        }
    }

    private function callGetAllClasses(object $module): array
    {
        $method = new ReflectionMethod($module, 'getAllClasses');
        $method->setAccessible(true);
        return $method->invoke($module);
    }

    private function property(object $module, string $name): mixed
    {
        $property = new ReflectionProperty($module, $name);
        $property->setAccessible(true);
        return $property->getValue($module);
    }
}
