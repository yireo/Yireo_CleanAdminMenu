<?php declare(strict_types=1);

namespace Yireo\CleanAdminMenu\Test\Integration;

use Magento\Backend\Block\Menu as MenuBlock;
use PHPUnit\Framework\TestCase;
use Yireo\CleanAdminMenu\Plugin\CleanMenuModelPlugin;
use Yireo\IntegrationTestHelper\Test\Integration\Traits\AssertInterceptorPluginIsRegistered;
use Yireo\IntegrationTestHelper\Test\Integration\Traits\AssertModuleIsEnabled;
use Yireo\IntegrationTestHelper\Test\Integration\Traits\AssertModuleIsRegistered;

/**
 * @magentoAppArea adminhtml
 */
class ModuleTest extends TestCase
{
    use AssertModuleIsEnabled;
    use AssertModuleIsRegistered;
    use AssertInterceptorPluginIsRegistered;

    public function testModuleIsRegisteredAndEnabled(): void
    {
        $this->assertModuleIsRegistered('Yireo_CleanAdminMenu');
        $this->assertModuleIsEnabled('Yireo_CleanAdminMenu');
    }

    public function testMenuPluginIsRegistered(): void
    {
        $this->assertInterceptorPluginIsRegistered(
            MenuBlock::class,
            CleanMenuModelPlugin::class,
            'Yireo_CleanAdminMenu::cleanMenuModel'
        );
    }
}
