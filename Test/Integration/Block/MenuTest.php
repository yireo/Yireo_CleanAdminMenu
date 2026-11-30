<?php declare(strict_types=1);

namespace Yireo\CleanAdminMenu\Test\Integration\Block;

use Magento\Backend\Block\Menu as MenuBlock;
use Magento\Backend\Model\Auth;
use Magento\Framework\Acl\Builder as AclBuilder;
use Magento\Framework\Interception\DefinitionInterface;
use Magento\Framework\Interception\PluginListInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\TestFramework\Bootstrap as TestFrameworkBootstrap;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Yireo\CleanAdminMenu\Plugin\CleanMenuModelPlugin;
use Yireo\CleanAdminMenu\Test\Integration\Traits\ThirdPartyMenu;

/**
 * @magentoAppArea adminhtml
 */
class MenuTest extends TestCase
{
    use ThirdPartyMenu;

    private const BUCKET = 'Yireo_CleanAdminMenu::thirdParty';

    protected function setUp(): void
    {
        Bootstrap::getObjectManager()->get(Auth::class)->login(
            TestFrameworkBootstrap::ADMIN_NAME,
            TestFrameworkBootstrap::ADMIN_PASSWORD
        );
    }

    protected function tearDown(): void
    {
        Bootstrap::getObjectManager()->get(Auth::class)->logout();
    }

    public function testPluginIsRegistered(): void
    {
        $pluginList = Bootstrap::getObjectManager()->get(PluginListInterface::class);
        $next = $pluginList->getNext(MenuBlock::class, 'getMenuModel');

        $this->assertIsArray($next);
        $this->assertContains(
            'Yireo_CleanAdminMenu::cleanMenuModel',
            (array)($next[DefinitionInterface::LISTENER_AFTER] ?? [])
        );

        $plugin = $pluginList->getPlugin(MenuBlock::class, 'Yireo_CleanAdminMenu::cleanMenuModel');
        $this->assertInstanceOf(CleanMenuModelPlugin::class, $plugin);
    }

    public function testMenuModelOnlyContainsCoreItemsAndBucketAtRoot(): void
    {
        $this->addThirdPartyMenuItem($this->getFreshMenu());

        $menuBlock = Bootstrap::getObjectManager()->create(MenuBlock::class);
        $menu = $menuBlock->getMenuModel();

        $this->assertNotNull($menu->get(self::BUCKET));

        foreach ($menu as $menuItem) {
            $moduleName = (string)($menuItem->toArray()['module'] ?? '');
            $this->assertTrue(
                str_starts_with($moduleName, 'Magento_') || $moduleName === 'Yireo_CleanAdminMenu',
                sprintf('Menu item "%s" of module "%s" is still at root level', $menuItem->getId(), $moduleName)
            );
        }

        $this->assertSame($menu, $menuBlock->getMenuModel());
    }

    public function testInjectedThirdPartyItemIsMovedIntoBucket(): void
    {
        $this->addThirdPartyMenuItem($this->getFreshMenu());

        $menu = Bootstrap::getObjectManager()->create(MenuBlock::class)->getMenuModel();
        $bucket = $menu->get(self::BUCKET);

        $this->assertNotNull($bucket);
        $movedItem = $bucket->getChildren()->get(self::FAKE_ITEM);
        $this->assertNotNull($movedItem);
        $this->assertNotNull($movedItem->getChildren()->get(self::FAKE_CHILD));

        foreach ($menu as $menuItem) {
            $this->assertNotSame(self::FAKE_ITEM, $menuItem->getId());
        }
    }

    public function testMarketplaceItemIsMovedIntoBucket(): void
    {
        $moduleManager = Bootstrap::getObjectManager()->get(ModuleManager::class);
        if (false === $moduleManager->isEnabled('Magento_Marketplace')) {
            $this->markTestSkipped('Module Magento_Marketplace is not enabled');
        }

        $this->getFreshMenu();
        $menu = Bootstrap::getObjectManager()->create(MenuBlock::class)->getMenuModel();
        $bucket = $menu->get(self::BUCKET);

        $this->assertNotNull($bucket);
        $this->assertNotNull($bucket->getChildren()->get('Magento_Marketplace::partners'));
    }

    public function testEmptyBucketIsRemoved(): void
    {
        $this->removeThirdPartyMenuItems($this->getFreshMenu());

        $menu = Bootstrap::getObjectManager()->create(MenuBlock::class)->getMenuModel();

        $this->assertNull($menu->get(self::BUCKET));
        $this->assertNotNull($menu->get('Magento_Backend::dashboard'));
    }

    public function testBucketUsesBackendAdminResource(): void
    {
        $bucket = $this->getFreshMenu()->get(self::BUCKET);

        $this->assertNotNull($bucket);
        $this->assertSame('Magento_Backend::admin', $bucket->toArray()['resource'] ?? null);

        $acl = Bootstrap::getObjectManager()->get(AclBuilder::class)->getAcl();
        $this->assertFalse($acl->hasResource(self::BUCKET));
    }

    public function testCacheLifetimeIsNotDisabled(): void
    {
        $menuBlock = Bootstrap::getObjectManager()->create(MenuBlock::class);
        $this->assertGreaterThan(0, (int)$menuBlock->getCacheLifetime());
    }

    public function testCacheKeyInfoIsUntouched(): void
    {
        $menuBlock = Bootstrap::getObjectManager()->create(MenuBlock::class);
        $this->assertContains('admin_top_nav', $menuBlock->getCacheKeyInfo());
    }
}
