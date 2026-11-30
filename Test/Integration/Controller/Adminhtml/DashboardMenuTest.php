<?php declare(strict_types=1);

namespace Yireo\CleanAdminMenu\Test\Integration\Controller\Adminhtml;

use DOMDocument;
use DOMXPath;
use Magento\Authorization\Model\Acl\Role\Group as RoleGroup;
use Magento\Authorization\Model\ResourceModel\Role as RoleResource;
use Magento\Authorization\Model\Role;
use Magento\Authorization\Model\Rules;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\Acl\Builder as AclBuilder;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Security\Model\Plugin\Auth as SecurityAuthPlugin;
use Magento\TestFramework\Bootstrap as TestFrameworkBootstrap;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Magento\User\Model\ResourceModel\User as UserResource;
use Magento\User\Model\User;
use Yireo\CleanAdminMenu\Test\Integration\Traits\ThirdPartyMenu;

/**
 * @magentoAppArea adminhtml
 * @magentoCache block_html disabled
 */
class DashboardMenuTest extends AbstractBackendController
{
    use ThirdPartyMenu;

    private const BUCKET_UI_ID = 'menu-yireo-cleanadminmenu-thirdparty';
    private const FAKE_ITEM_UI_ID = 'menu-foo-bar-root';
    private const FAKE_CHILD_UI_ID = 'menu-foo-bar-child';

    protected function setUp(): void
    {
        $this->resource = 'Magento_Backend::dashboard';
        $this->uri = 'backend/admin/dashboard';
        parent::setUp();
    }

    public function testThirdPartyItemIsRenderedInsideBucket(): void
    {
        $this->addThirdPartyMenuItem($this->getFreshMenu());

        $xpath = $this->dispatchDashboard();

        $bucket = $this->getRootItem($xpath, self::BUCKET_UI_ID);
        $this->assertNotNull($bucket, 'No "Third Party" item at root level');
        $this->assertStringContainsString('item-thirdparty', (string)$bucket->getAttribute('class'));
        $this->assertStringContainsString('Third Party', (string)$bucket->textContent);

        $this->assertNull($this->getRootItem($xpath, self::FAKE_ITEM_UI_ID), 'Third party item is still at root level');
        $this->assertSame(1, $this->countBucketItems($xpath, self::FAKE_ITEM_UI_ID));
        $this->assertSame(1, $this->countBucketItems($xpath, self::FAKE_CHILD_UI_ID));
    }

    public function testBucketIsNotRenderedWithoutThirdPartyItems(): void
    {
        $this->removeThirdPartyMenuItems($this->getFreshMenu());

        $xpath = $this->dispatchDashboard();

        $this->assertNotNull($this->getRootItem($xpath, 'menu-magento-backend-dashboard'));
        $this->assertNull($this->getRootItem($xpath, self::BUCKET_UI_ID), 'Empty "Third Party" item is rendered');
    }

    /**
     * @magentoDbIsolation enabled
     */
    public function testRestrictedRoleSeesAllowedThirdPartyItemInsideBucket(): void
    {
        $this->loginAsRestrictedUser(['Magento_Backend::dashboard', 'Magento_Sales::sales']);
        $this->addThirdPartyMenuItem($this->getFreshMenu(), 'Magento_Sales::sales');

        $xpath = $this->dispatchDashboard();

        $this->assertNotNull($this->getRootItem($xpath, self::BUCKET_UI_ID), 'No "Third Party" item at root level');
        $this->assertSame(1, $this->countBucketItems($xpath, self::FAKE_ITEM_UI_ID));
    }

    /**
     * @magentoDbIsolation enabled
     */
    public function testRestrictedRoleWithoutThirdPartyAccessSeesNoBucket(): void
    {
        $this->loginAsRestrictedUser(['Magento_Backend::dashboard']);
        $this->addThirdPartyMenuItem($this->getFreshMenu(), 'Magento_Sales::sales');

        $xpath = $this->dispatchDashboard();

        $this->assertNotNull($this->getRootItem($xpath, 'menu-magento-backend-dashboard'));
        $this->assertNull($this->getRootItem($xpath, self::BUCKET_UI_ID), 'Empty "Third Party" item is rendered');
        $this->assertSame(0, $xpath->query('//*[@data-ui-id="' . self::FAKE_ITEM_UI_ID . '"]')->length);
    }

    private function dispatchDashboard(): DOMXPath
    {
        $this->dispatch($this->uri);
        $response = $this->getResponse();
        $this->assertInstanceOf(HttpResponse::class, $response);
        $html = (string)$response->getBody();
        $this->assertStringContainsString('id="nav"', $html, 'No admin menu found in the dashboard');

        $document = new DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML($html);
        libxml_clear_errors();

        return new DOMXPath($document);
    }

    private function getRootItem(DOMXPath $xpath, string $uiId): ?\DOMElement
    {
        $nodes = $xpath->query('//ul[@id="nav"]/li[@data-ui-id="' . $uiId . '"]');
        $node = $nodes ? $nodes->item(0) : null;

        return $node instanceof \DOMElement ? $node : null;
    }

    private function countBucketItems(DOMXPath $xpath, string $uiId): int
    {
        $query = '//ul[@id="nav"]/li[@data-ui-id="' . self::BUCKET_UI_ID . '"]'
            . '//div[contains(@class, "submenu")]//li[@data-ui-id="' . $uiId . '"]';
        $nodes = $xpath->query($query);

        return $nodes ? $nodes->length : 0;
    }

    /**
     * @param string[] $resources
     */
    private function loginAsRestrictedUser(array $resources): void
    {
        $role = $this->_objectManager->create(Role::class);
        $role->setName('clean_admin_menu_role');
        $role->setData('role_name', 'clean_admin_menu_role');
        $role->setRoleType(RoleGroup::ROLE_TYPE);
        $role->setUserType((string)UserContextInterface::USER_TYPE_ADMIN);
        $this->_objectManager->get(RoleResource::class)->save($role);

        $rules = $this->_objectManager->create(Rules::class);
        $rules->setRoleId($role->getId());
        $rules->setResources($resources);
        $rules->saveRel();

        $user = $this->_objectManager->create(User::class);
        $user->setFirstname('Clean')
            ->setLastname('Admin Menu')
            ->setUsername('cleanAdminMenuUser')
            ->setPassword(TestFrameworkBootstrap::ADMIN_PASSWORD)
            ->setEmail('clean-admin-menu@example.com')
            ->setIsActive(1)
            ->setRoleId($role->getId());
        $this->_objectManager->get(UserResource::class)->save($user);

        $this->_objectManager->get(AclBuilder::class)->resetRuntimeAcl();
        $this->_session->destroy(['send_expire_cookie' => false]);
        $this->_auth->login('cleanAdminMenuUser', TestFrameworkBootstrap::ADMIN_PASSWORD);
        $this->_objectManager->get(SecurityAuthPlugin::class)->afterLogin($this->_auth);
    }
}
