<?php declare(strict_types=1);

namespace Yireo\CleanAdminMenu\Test\Integration\Traits;

use Magento\Backend\Model\Menu as MenuModel;
use Magento\Backend\Model\Menu\Config as MenuConfig;
use Magento\Backend\Model\Menu\Item as MenuItem;
use Magento\Backend\Model\Menu\Item\Validator;
use Magento\Framework\Module\Manager as ModuleManager;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\ObjectManager;

trait ThirdPartyMenu
{
    private const BUCKET = 'Yireo_CleanAdminMenu::thirdParty';
    private const FAKE_ITEM = 'Foo_Bar::root';
    private const FAKE_CHILD = 'Foo_Bar::child';

    /**
     * Replace the shared menu config, so that the plugin processes a new menu model that is not modified yet
     */
    private function getFreshMenu(): MenuModel
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->assertInstanceOf(ObjectManager::class, $objectManager);
        $objectManager->removeSharedInstance(Validator::class);
        $objectManager->removeSharedInstance(MenuConfig::class);

        return $objectManager->get(MenuConfig::class)->getMenu();
    }

    private function addThirdPartyMenuItem(MenuModel $menu, string $resource = 'Magento_Sales::sales'): void
    {
        $menu->add($this->createThirdPartyMenuItem([
            'id' => self::FAKE_ITEM,
            'title' => 'Foo Bar',
            'module' => 'Foo_Bar',
            'resource' => $resource,
        ]));

        $menu->add($this->createThirdPartyMenuItem([
            'id' => self::FAKE_CHILD,
            'title' => 'Foo Bar Child',
            'module' => 'Foo_Bar',
            'resource' => $resource,
            'action' => 'sales/order/index',
        ]), self::FAKE_ITEM);
    }

    /**
     * Remove all root items that the plugin would move, so that the bucket remains empty
     */
    private function removeThirdPartyMenuItems(MenuModel $menu): void
    {
        $menuItemIds = ['Magento_Marketplace::partners'];
        foreach ($menu as $menuItem) {
            $moduleName = (string)($menuItem->toArray()['module'] ?? '');
            if (!str_starts_with($moduleName, 'Magento_') && !str_starts_with($moduleName, 'Yireo_CleanAdminMenu')) {
                $menuItemIds[] = (string)$menuItem->getId();
            }
        }

        foreach ($menuItemIds as $menuItemId) {
            $menu->remove($menuItemId);
        }
    }

    /**
     * @param array<string, string> $data
     */
    private function createThirdPartyMenuItem(array $data): MenuItem
    {
        $moduleManager = $this->createMock(ModuleManager::class);
        $moduleManager->method('isOutputEnabled')->willReturn(true);

        return Bootstrap::getObjectManager()->create(MenuItem::class, [
            'data' => $data,
            'moduleManager' => $moduleManager,
        ]);
    }
}
