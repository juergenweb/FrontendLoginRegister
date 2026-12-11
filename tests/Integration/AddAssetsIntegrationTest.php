<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

require_once __DIR__ . '/bootstrap.php';

use ProcessWire\HookEvent;
use ReflectionProperty;

/**
 * Integration coverage for FrontendLoginRegister::addAssets() (hooked after Page::render):
 * - The minified frontend script is loaded, with a version that only changes with the file, so
 *   the browser can cache it (before, the current time was part of the version).
 * - The stylesheet is inserted only before the first </head>, the script only before the last </body>.
 */
final class AddAssetsIntegrationTest extends IntegrationTestCase
{
    private array $originalValues = [];

    protected function tearDown(): void
    {
        if (FLR_INTEGRATION_PW_ROOT !== null) {
            $module = $this->wire('modules')->get('FrontendLoginRegister');
            foreach ($this->originalValues as $name => $value) {
                $this->property($module, $name)->setValue($module, $value);
            }
        }
        $this->originalValues = [];
        parent::tearDown();
    }

    public function testTheMinifiedScriptIsLoadedWithAStableVersion(): void
    {
        $first = $this->renderAssets('<html><head></head><body></body></html>');
        sleep(1);
        $second = $this->renderAssets('<html><head></head><body></body></html>');

        $this->assertStringContainsString('js/frontendloginregister-frontend.min.js?v=', $first);
        // the version must not depend on the current time
        $this->assertSame($first, $second);
    }

    public function testAssetsAreOnlyInsertedBeforeTheLastClosingTags(): void
    {
        $html = '<html><head><title>&lt;/head&gt;</title></head><body>'
            . '<textarea>Example: </head> and </body></textarea></body></html>';

        $result = $this->renderAssets($html);

        $this->assertSame(1, substr_count($result, 'frontendloginregister-frontend.min.js'));
        $this->assertSame(1, substr_count($result, 'frontendloginregister-frontend.css'));
        $this->assertStringContainsString('<textarea>Example: </head> and </body></textarea>', $result);
        $this->assertMatchesRegularExpression('#frontend\.min\.js\?v=[^"]+"></script>\s*</body></html>$#', $result);
        $this->assertMatchesRegularExpression('#frontend\.css\?v=[^"]+"/>\s*</head><body>#', $result);
    }

    private function renderAssets(string $html): string
    {
        $module = $this->wire('modules')->get('FrontendLoginRegister');
        foreach (['input_remove_FL_JS', 'input_remove_FL_CSS'] as $name) {
            $property = $this->property($module, $name);
            if (!array_key_exists($name, $this->originalValues)) {
                $this->originalValues[$name] = $property->getValue($module);
            }
            $property->setValue($module, 0);
        }

        $event = new HookEvent(['object' => $this->wire('pages')->get(1)]);
        $event->return = $html;
        $module->addAssets($event);
        return (string)$event->return;
    }

    private function property(object $module, string $name): ReflectionProperty
    {
        $property = new ReflectionProperty($module, $name);
        $property->setAccessible(true);
        return $property;
    }
}
