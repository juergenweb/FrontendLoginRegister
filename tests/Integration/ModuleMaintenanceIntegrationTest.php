<?php

declare(strict_types=1);

namespace FrontendLoginRegister\Tests\Integration;

require_once __DIR__ . '/bootstrap.php';

use ProcessWire\Page;
use ReflectionMethod;

/**
 * Integration coverage for smaller parts of the module class:
 * - The pages offered as redirect target after login contain neither unpublished pages nor the
 *   404 page.
 * - The template file of a module template is deleted by its name (uninstallation).
 */
final class ModuleMaintenanceIntegrationTest extends IntegrationTestCase
{
    /** @var string[] */
    private array $tmpFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tmpFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        $this->tmpFiles = [];
        parent::tearDown();
    }

    public function testRedirectTargetsContainNeitherUnpublishedPagesNorThe404Page(): void
    {
        $selector = (string)$this->invokeModuleMethod('redirectPagesSelector', 'fl_loginpage|fl_logoutpage');
        $notFoundId = (int)$this->wire('config')->http404PageID;

        $this->assertStringContainsString('status<' . Page::statusUnpublished, $selector);
        foreach ($this->wire('pages')->find($selector) as $page) {
            $this->assertFalse($page->isUnpublished(), 'Unpublished page offered: ' . $page->path);
            $this->assertNotSame($notFoundId, (int)$page->id, 'The 404 page must not be offered.');
            $this->assertNotContains($page->template->name, ['fl_loginpage', 'fl_logoutpage']);
        }
    }

    public function testDeleteTemplateFileRemovesTheFileOfTheGivenTemplateName(): void
    {
        $name = 'fl_flrtest_' . bin2hex(random_bytes(4));
        $file = $this->wire('config')->paths->templates . $name . '.php';
        file_put_contents($file, '<?php // test');
        $this->tmpFiles[] = $file;

        $this->assertTrue($this->invokeModuleMethod('deleteTemplateFile', $name));
        $this->assertFileDoesNotExist($file);
    }

    public function testDeleteTemplateFileIgnoresAMissingFile(): void
    {
        $this->assertFalse($this->invokeModuleMethod('deleteTemplateFile', 'fl_flrtest_missing_' . bin2hex(random_bytes(4))));
    }

    private function invokeModuleMethod(string $methodName, mixed ...$arguments): mixed
    {
        $module = $this->wire('modules')->get('FrontendLoginRegister');
        $method = new ReflectionMethod($module, $methodName);
        $method->setAccessible(true);
        return $method->invoke($module, ...$arguments);
    }
}
