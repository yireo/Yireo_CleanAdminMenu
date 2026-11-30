import {
    test,
    expect,
    setupAdmin,
    openBucket,
    getBucket,
    getBucketSubmenu,
    getNavigation,
    getRootItems,
    getRootItemUiIds,
    BUCKET_TITLE,
    BUCKET_UI_ID,
    FIXTURE_ROOT_TITLE,
    FIXTURE_ROOT_UI_ID,
    FIXTURE_GROUP_TITLE,
    FIXTURE_LINK_TITLE,
} from './clean-admin-menu';

/**
 * Shared test cases for Luma and Hyva: the module only changes the Admin Panel, which must behave the same with either
 * storefront theme, while the storefront itself stays untouched
 */
export function defineCleanAdminMenuTests(theme: string) {
    test.describe('as an admin with all permissions', function () {
        test.beforeEach(async function ({page}) {
            await setupAdmin(page, theme, 'full');
        });

        test('shows "Third Party" at root level instead of the third-party items', async function ({page}) {
            await expect(getBucket(page)).toHaveCount(1);
            await expect(getBucket(page).locator(':scope > a')).toHaveText(BUCKET_TITLE);
            await expect(getNavigation(page).locator(`:scope > li[data-ui-id="${FIXTURE_ROOT_UI_ID}"]`)).toHaveCount(0);
            await expect(getBucket(page).locator(`li[data-ui-id="${FIXTURE_ROOT_UI_ID}"]`)).toHaveCount(1);
        });

        test('only shows core items and "Third Party" at root level', async function ({page}) {
            const uiIds = await getRootItemUiIds(page);

            expect(uiIds).toContain('menu-magento-backend-dashboard');
            expect(uiIds.filter(uiId => uiId === BUCKET_UI_ID)).toHaveLength(1);
            expect(uiIds.filter(uiId => uiId !== BUCKET_UI_ID && !uiId.startsWith('menu-magento-'))).toEqual([]);
        });

        test('opens the "Third Party" submenu with the third-party items', async function ({page}) {
            await openBucket(page);

            const submenu = getBucketSubmenu(page);
            await expect(submenu.locator('.submenu-title')).toHaveText(BUCKET_TITLE);
            await expect(submenu.locator(`li[data-ui-id="${FIXTURE_ROOT_UI_ID}"]`)).toContainText(FIXTURE_ROOT_TITLE);
            await expect(submenu.getByRole('link', {name: FIXTURE_GROUP_TITLE})).toBeVisible();
            await expect(submenu.getByRole('link', {name: FIXTURE_LINK_TITLE})).toBeVisible();
        });

        test('opens a page via a link inside "Third Party"', async function ({page}) {
            await openBucket(page);

            await getBucketSubmenu(page).getByRole('link', {name: FIXTURE_LINK_TITLE}).click();

            await expect(page).toHaveURL(/\/dashboard\//);
            await expect(page.locator('.page-title')).toHaveText('Dashboard');
            await expect(getBucket(page)).toHaveCount(1);
        });

        test('shows the icon of "Third Party"', async function ({page}) {
            const content = await getBucket(page).locator(':scope > a').evaluate(
                anchor => getComputedStyle(anchor, '::before').content
            );

            expect(content).toBe('"\ue60d"');
        });

        test('shows the same menu after reloading the page', async function ({page}) {
            const uiIds = await getRootItemUiIds(page);

            await page.reload();

            expect(await getRootItemUiIds(page)).toEqual(uiIds);
            await expect(getBucket(page).locator(`li[data-ui-id="${FIXTURE_ROOT_UI_ID}"]`)).toHaveCount(1);
        });
    });

    test('shows the allowed third-party items to a restricted admin', async function ({page}) {
        await setupAdmin(page, theme, 'fixture');

        await expect(getBucket(page)).toHaveCount(1);
        await openBucket(page);
        await expect(getBucketSubmenu(page).getByRole('link', {name: FIXTURE_LINK_TITLE})).toBeVisible();
    });

    test('hides "Third Party" from an admin without third-party permissions', async function ({page}) {
        await setupAdmin(page, theme, 'core');

        await expect(getRootItems(page).first()).toBeVisible();
        await expect(getBucket(page)).toHaveCount(0);
        await expect(getNavigation(page).getByText(BUCKET_TITLE, {exact: true})).toHaveCount(0);
    });

    test('leaves the storefront untouched', async function ({page}) {
        await setupAdmin(page, theme, 'core');

        const response = await page.goto('/');

        expect(response?.status()).toBe(200);
        await expect(page.locator('body')).toBeVisible();
        expect(await page.content()).not.toContain('item-thirdparty');
    });
}
