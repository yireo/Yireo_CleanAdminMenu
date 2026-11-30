<?php declare(strict_types=1);

namespace Yireo\CleanAdminMenu\Test\Unit\Plugin;

use Magento\Backend\Block\Menu as MenuBlock;
use Magento\Backend\Model\Menu as MenuModel;
use Magento\Backend\Model\Menu\Item as MenuItem;
use Magento\Backend\Model\Menu\Item\Factory as MenuItemFactory;
use Magento\Framework\Serialize\SerializerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Yireo\CleanAdminMenu\Plugin\CleanMenuModelPlugin;

class CleanMenuModelPluginTest extends TestCase
{
    private const BUCKET = 'Yireo_CleanAdminMenu::thirdParty';

    public function testThirdPartyItemsAreMovedIntoBucket(): void
    {
        $menu = $this->createMenu();
        $menu->add($this->createItem('Magento_Sales::sales', 'Magento_Sales'));
        $menu->add($this->createItem('Foo_One::root', 'Foo_One'));
        $menu->add($this->createItem('Foo_Two::root', 'Foo_Two'));
        $menu->add($this->createItem('Foo_Three::root', 'Foo_Three'));
        $menu->add($this->createBucket());

        $result = $this->createPlugin()->afterGetMenuModel($this->createMenuBlock(), $menu);

        $this->assertSame(['Magento_Sales::sales', self::BUCKET], $this->getRootIds($result));
        $this->assertSame(
            ['Foo_One::root', 'Foo_Two::root', 'Foo_Three::root'],
            $this->getIds($result->get(self::BUCKET)->getChildren())
        );
    }

    public function testMissingMarketplaceItemDoesNotThrow(): void
    {
        $menu = $this->createMenu();
        $menu->add($this->createItem('Foo_One::root', 'Foo_One'));
        $menu->add($this->createBucket());

        $result = $this->createPlugin()->afterGetMenuModel($this->createMenuBlock(), $menu);

        $this->assertSame([self::BUCKET], $this->getRootIds($result));
        $this->assertSame(['Foo_One::root'], $this->getIds($result->get(self::BUCKET)->getChildren()));
    }

    public function testMarketplaceItemIsMovedIntoBucket(): void
    {
        $menu = $this->createMenu();
        $menu->add($this->createItem('Magento_Marketplace::partners', 'Magento_Marketplace'));
        $menu->add($this->createBucket());

        $result = $this->createPlugin()->afterGetMenuModel($this->createMenuBlock(), $menu);

        $this->assertSame([self::BUCKET], $this->getRootIds($result));
        $this->assertNotNull($result->get(self::BUCKET)->getChildren()->get('Magento_Marketplace::partners'));
    }

    public function testMissingBucketLeavesMenuUntouched(): void
    {
        $menu = $this->createMenu();
        $menu->add($this->createItem('Magento_Marketplace::partners', 'Magento_Marketplace'));
        $menu->add($this->createItem('Foo_One::root', 'Foo_One'));

        $result = $this->createPlugin()->afterGetMenuModel($this->createMenuBlock(), $menu);

        $this->assertSame(['Magento_Marketplace::partners', 'Foo_One::root'], $this->getRootIds($result));
    }

    public function testRemovingMarketplaceItemDoesNotThrow(): void
    {
        $menu = $this->createMenu();
        $menu->add($this->createItem('Magento_Marketplace::partners', 'Magento_Marketplace'));
        $menu->add($this->createBucket());

        $plugin = $this->createPlugin(['Magento_Marketplace::partners']);
        $result = $plugin->afterGetMenuModel($this->createMenuBlock(), $menu);

        $this->assertSame([], $this->getRootIds($result));
        $this->assertNull($result->get('Magento_Marketplace::partners'));
    }

    public function testModuleNameDecidesInsteadOfIdPrefix(): void
    {
        $menu = $this->createMenu();
        $menu->add($this->createItem('Custom::core_item', 'Magento_Catalog'));
        $menu->add($this->createItem('Magento_Fake::root', 'Foo_Fake'));
        $menu->add($this->createItem('Yireo_CleanAdminMenu::fake', 'Foo_Other'));
        $menu->add($this->createItem('Magento_NoModule::root', ''));
        $menu->add($this->createBucket());

        $result = $this->createPlugin()->afterGetMenuModel($this->createMenuBlock(), $menu);

        $this->assertSame(['Custom::core_item', 'Magento_NoModule::root', self::BUCKET], $this->getRootIds($result));
        $this->assertSame(
            ['Magento_Fake::root', 'Yireo_CleanAdminMenu::fake'],
            $this->getIds($result->get(self::BUCKET)->getChildren())
        );
    }

    public function testMenuModelIsOnlyProcessedOnce(): void
    {
        $menu = $this->createMenu();
        $menu->add($this->createItem('Foo_Early::root', 'Foo_Early'));
        $menu->add($this->createBucket());

        $plugin = $this->createPlugin();
        $plugin->afterGetMenuModel($this->createMenuBlock(), $menu);

        $menu->add($this->createItem('Foo_Late::root', 'Foo_Late'));
        $result = $plugin->afterGetMenuModel($this->createMenuBlock(), $menu);

        $this->assertSame(['Foo_Late::root', self::BUCKET], $this->getRootIds($result));
        $this->assertSame(['Foo_Early::root'], $this->getIds($result->get(self::BUCKET)->getChildren()));
    }

    public function testSeparateMenuModelsAreProcessedSeparately(): void
    {
        $plugin = $this->createPlugin();

        $firstMenu = $this->createMenu();
        $firstMenu->add($this->createItem('Foo_One::root', 'Foo_One'));
        $firstMenu->add($this->createBucket());
        $plugin->afterGetMenuModel($this->createMenuBlock(), $firstMenu);

        $secondMenu = $this->createMenu();
        $secondMenu->add($this->createItem('Foo_Two::root', 'Foo_Two'));
        $secondMenu->add($this->createBucket());
        $result = $plugin->afterGetMenuModel($this->createMenuBlock(), $secondMenu);

        $this->assertSame([self::BUCKET], $this->getRootIds($result));
        $this->assertSame(['Foo_Two::root'], $this->getIds($result->get(self::BUCKET)->getChildren()));
    }

    public function testSameMenuModelInstanceIsReturned(): void
    {
        $menu = $this->createMenu();
        $menu->add($this->createItem('Foo_One::root', 'Foo_One'));
        $menu->add($this->createBucket());

        $this->assertSame($menu, $this->createPlugin()->afterGetMenuModel($this->createMenuBlock(), $menu));
    }

    public function testOwnModuleItemsStayAtRoot(): void
    {
        $menu = $this->createMenu();
        $menu->add($this->createItem('Yireo_CleanAdminMenu::other', 'Yireo_CleanAdminMenu'));
        $menu->add($this->createItem('Foo_One::root', 'Foo_One'));
        $menu->add($this->createBucket());

        $result = $this->createPlugin()->afterGetMenuModel($this->createMenuBlock(), $menu);

        $this->assertSame(['Yireo_CleanAdminMenu::other', self::BUCKET], $this->getRootIds($result));
    }

    public function testModulesWithOwnModuleNameAsPrefixAreMoved(): void
    {
        $menu = $this->createMenu();
        $menu->add($this->createItem('Yireo_CleanAdminMenuExtras::root', 'Yireo_CleanAdminMenuExtras'));
        $menu->add($this->createBucket());

        $result = $this->createPlugin()->afterGetMenuModel($this->createMenuBlock(), $menu);

        $this->assertSame([self::BUCKET], $this->getRootIds($result));
        $this->assertSame(
            ['Yireo_CleanAdminMenuExtras::root'],
            $this->getIds($result->get(self::BUCKET)->getChildren())
        );
    }

    public function testThirdPartyChildrenMoveAlongWithParent(): void
    {
        $children = $this->createMenu();
        $children->add($this->createItem('Foo_One::child', 'Foo_One'));

        $menu = $this->createMenu();
        $menu->add($this->createItem('Foo_One::root', 'Foo_One', $children));
        $menu->add($this->createBucket());

        $result = $this->createPlugin()->afterGetMenuModel($this->createMenuBlock(), $menu);

        $this->assertSame([self::BUCKET], $this->getRootIds($result));
        $movedItem = $result->get(self::BUCKET)->getChildren()->get('Foo_One::root');
        $this->assertNotNull($movedItem);
        $this->assertSame(['Foo_One::child'], $this->getIds($movedItem->getChildren()));
    }

    public function testNestedThirdPartyItemsUnderCoreItemsAreUntouched(): void
    {
        $children = $this->createMenu();
        $children->add($this->createItem('Foo_One::catalog_child', 'Foo_One'));

        $menu = $this->createMenu();
        $menu->add($this->createItem('Magento_Catalog::catalog', 'Magento_Catalog', $children));
        $menu->add($this->createItem('Foo_Two::root', 'Foo_Two'));
        $menu->add($this->createBucket());

        $result = $this->createPlugin()->afterGetMenuModel($this->createMenuBlock(), $menu);

        $this->assertSame(['Magento_Catalog::catalog', self::BUCKET], $this->getRootIds($result));
        $this->assertSame(
            ['Foo_One::catalog_child'],
            $this->getIds($result->get('Magento_Catalog::catalog')->getChildren())
        );
        $this->assertSame(['Foo_Two::root'], $this->getIds($result->get(self::BUCKET)->getChildren()));
    }

    public function testRelativeOrderIsKept(): void
    {
        $menu = $this->createMenu();
        $menu->add($this->createItem('Foo_Z::root', 'Foo_Z'), null, 5);
        $menu->add($this->createItem('Foo_A::root', 'Foo_A'), null, 1);
        $menu->add($this->createItem('Magento_Marketplace::partners', 'Magento_Marketplace'), null, 3);
        $menu->add($this->createItem('Magento_Sales::sales', 'Magento_Sales'), null, 0);
        $menu->add($this->createBucket(), null, 100);

        $result = $this->createPlugin()->afterGetMenuModel($this->createMenuBlock(), $menu);

        $this->assertSame(['Magento_Sales::sales', self::BUCKET], $this->getRootIds($result));
        $this->assertSame(
            ['Magento_Marketplace::partners', 'Foo_A::root', 'Foo_Z::root'],
            $this->getIds($result->get(self::BUCKET)->getChildren())
        );
    }

    public function testInvalidRemoveIdsAreIgnored(): void
    {
        $menu = $this->createMenu();
        $menu->add($this->createItem('Magento_Sales::sales', 'Magento_Sales'));
        $menu->add($this->createItem('Foo_One::root', 'Foo_One'));
        $menu->add($this->createBucket());

        $plugin = $this->createPlugin(['', null, 123, ['Foo_One::root'], 'Unknown::item']);
        $result = $plugin->afterGetMenuModel($this->createMenuBlock(), $menu);

        $this->assertSame(['Magento_Sales::sales', self::BUCKET], $this->getRootIds($result));
        $this->assertSame(['Foo_One::root'], $this->getIds($result->get(self::BUCKET)->getChildren()));
    }

    public function testRemoveIdsAreIgnoredWithoutBucket(): void
    {
        $menu = $this->createMenu();
        $menu->add($this->createItem('Foo_One::root', 'Foo_One'));

        $result = $this->createPlugin(['Foo_One::root'])->afterGetMenuModel($this->createMenuBlock(), $menu);

        $this->assertSame(['Foo_One::root'], $this->getRootIds($result));
    }

    public function testCustomBucketId(): void
    {
        $menu = $this->createMenu();
        $menu->add($this->createItem('Foo_One::root', 'Foo_One'));
        $menu->add($this->createItem('Foo_Two::root', 'Foo_Two'));
        $menu->add($this->createItem(self::BUCKET, 'Yireo_CleanAdminMenu'));

        $plugin = new CleanMenuModelPlugin('Foo_Two::root');
        $result = $plugin->afterGetMenuModel($this->createMenuBlock(), $menu);

        $this->assertSame(['Foo_Two::root', self::BUCKET], $this->getRootIds($result));
        $this->assertSame(['Foo_One::root'], $this->getIds($result->get('Foo_Two::root')->getChildren()));
    }

    public function testEmptyBucketIsRemoved(): void
    {
        $menu = $this->createMenu();
        $menu->add($this->createItem('Magento_Sales::sales', 'Magento_Sales'));
        $menu->add($this->createBucket());

        $result = $this->createPlugin()->afterGetMenuModel($this->createMenuBlock(), $menu);

        $this->assertSame(['Magento_Sales::sales'], $this->getRootIds($result));
        $this->assertNull($result->get(self::BUCKET));
    }

    public function testBucketIsRemovedWhenNoChildIsAllowed(): void
    {
        $menu = $this->createMenu();
        $menu->add($this->createItem('Foo_One::root', 'Foo_One', null, false));
        $menu->add($this->createItem('Foo_Two::root', 'Foo_Two', null, false));
        $menu->add($this->createBucket());

        $result = $this->createPlugin()->afterGetMenuModel($this->createMenuBlock(), $menu);

        $this->assertSame([], $this->getRootIds($result));
    }

    public function testBucketIsRemovedWhenAllChildrenAreDisabled(): void
    {
        $menu = $this->createMenu();
        $menu->add($this->createItem('Foo_One::root', 'Foo_One', null, true, true));
        $menu->add($this->createBucket());

        $result = $this->createPlugin()->afterGetMenuModel($this->createMenuBlock(), $menu);

        $this->assertSame([], $this->getRootIds($result));
    }

    public function testBucketStaysWhenOneChildIsAllowed(): void
    {
        $menu = $this->createMenu();
        $menu->add($this->createItem('Foo_One::root', 'Foo_One', null, false));
        $menu->add($this->createItem('Foo_Two::root', 'Foo_Two', null, true, true));
        $menu->add($this->createItem('Foo_Three::root', 'Foo_Three'));
        $menu->add($this->createBucket(false));

        $result = $this->createPlugin()->afterGetMenuModel($this->createMenuBlock(), $menu);

        $this->assertSame([self::BUCKET], $this->getRootIds($result));
        $this->assertSame(
            ['Foo_One::root', 'Foo_Two::root', 'Foo_Three::root'],
            $this->getIds($result->get(self::BUCKET)->getChildren())
        );
    }

    /**
     * @param array<int|string, mixed> $removeMenuItemIds
     */
    private function createPlugin(array $removeMenuItemIds = []): CleanMenuModelPlugin
    {
        return new CleanMenuModelPlugin(self::BUCKET, $removeMenuItemIds);
    }

    private function createMenuBlock(): MenuBlock
    {
        return $this->createMock(MenuBlock::class);
    }

    private function createMenu(): MenuModel
    {
        return new MenuModel(
            $this->createMock(LoggerInterface::class),
            '',
            $this->createMock(MenuItemFactory::class),
            $this->createMock(SerializerInterface::class)
        );
    }

    private function createBucket(bool $allowed = true): MenuItem
    {
        return $this->createItem(self::BUCKET, 'Yireo_CleanAdminMenu', null, $allowed);
    }

    private function createItem(
        string $id,
        string $moduleName,
        ?MenuModel $children = null,
        bool $allowed = true,
        bool $disabled = false
    ): MenuItem {
        $children = $children ?? $this->createMenu();
        $item = $this->createMock(MenuItem::class);
        $item->method('getId')->willReturn($id);
        $item->method('toArray')->willReturn(['id' => $id, 'module' => $moduleName]);
        $item->method('getChildren')->willReturn($children);
        $item->method('hasChildren')->willReturnCallback(fn () => $children->count() > 0);
        $item->method('isAllowed')->willReturn($allowed);
        $item->method('isDisabled')->willReturn($disabled);

        return $item;
    }

    /**
     * @return string[]
     */
    private function getRootIds(MenuModel $menu): array
    {
        return $this->getIds($menu);
    }

    /**
     * @return string[]
     */
    private function getIds(MenuModel $menu): array
    {
        $ids = [];
        foreach ($menu as $item) {
            $ids[] = $item->getId();
        }

        return $ids;
    }
}
