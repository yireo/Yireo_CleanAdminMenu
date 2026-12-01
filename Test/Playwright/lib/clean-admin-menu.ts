import {test, expect, Locator, Page} from '@playwright/test';

export const HYVA_THEME = 'Hyva/default-csp';
export const LUMA_THEME = 'Magento/luma';

export const BUCKET_TITLE = 'Third Party';
export const BUCKET_UI_ID = 'menu-yireo-cleanadminmenu-thirdparty';
export const FIXTURE_ROOT_TITLE = 'Clean Admin Menu Fixture';
export const FIXTURE_ROOT_UI_ID = 'menu-yireo-cleanadminmenutestfixture-root';
export const FIXTURE_GROUP_TITLE = 'Fixture Group';
export const FIXTURE_LINK_TITLE = 'Fixture Dashboard Link';

const env = (name: string): string => (process.env[name] ?? '').trim();

export const adminPath = (): string => env('ADMIN_PATH').replace(/^\/+|\/+$/g, '') || 'admin';

/**
 * full: all resources; fixture: only the menu item of the test fixture module; core: no third-party menu items at all
 */
export type AdminRole = 'full' | 'fixture' | 'core';

const ROLE_RESOURCES: Record<AdminRole, string[]> = {
    full: ['Magento_Backend::all'],
    fixture: ['Magento_Backend::dashboard', 'Yireo_CleanAdminMenuTestFixture::menu'],
    core: ['Magento_Backend::dashboard'],
};

export type AdminUser = {username: string, password: string, email: string, firstname: string, lastname: string};

function getAdminUser(theme: string, role: AdminRole): AdminUser {
    const slug = theme.replace(/[^a-z0-9]+/gi, '_').toLowerCase();
    return {
        username: `cleanadminmenu_${role}_${slug}`,
        password: env('CLEAN_ADMIN_MENU_ADMIN_PASSWORD') || 'P@ssw0rd1234x',
        email: `cleanadminmenu_${role}_${slug}@example.com`,
        firstname: 'CleanAdminMenu',
        lastname: `${role} ${slug}`,
    };
}

/**
 * Configure the storefront theme and a dedicated admin user per theme and role, so tests of both themes can run in
 * parallel
 *
 * The Loki_FunctionalTests configure endpoint resets the theme to Magento/luma when `theme` is missing,
 * so the theme is passed with every call.
 */
export async function configure(page: Page, theme: string, role: AdminRole): Promise<AdminUser> {
    const adminUser = getAdminUser(theme, role);
    const response = await page.request.post('/loki_functional_tests/index/configure?token=' + env('TEST_TOKEN'), {
        form: {
            config: JSON.stringify({
                theme,
                adminUser: {...adminUser, resources: ROLE_RESOURCES[role]},
            }),
        },
    });

    const body = await response.text();
    let data: any;
    try {
        data = JSON.parse(body);
    } catch (error) {
        throw new Error(`Configure endpoint returned no JSON (status ${response.status()}): ${body.slice(0, 500)}`);
    }

    expect(data.error, 'Configure error').toBeFalsy();

    const themeErrors: string[] = data.result?.theme?.errors ?? [];
    test.skip(themeErrors.some(error => error.includes('not found')), `Theme "${theme}" is not installed`);
    expect(themeErrors, 'Configure theme errors').toEqual([]);

    const adminUserErrors: string[] = data.result?.adminUser?.[0]?.errors ?? [];
    test.skip(
        adminUserErrors.some(error => error.includes('Yireo_CleanAdminMenuTestFixture')),
        'Module Yireo_CleanAdminMenuTestFixture is not installed'
    );
    expect(adminUserErrors, 'Configure admin user errors').toEqual([]);

    return adminUser;
}

export async function loginAsAdmin(page: Page, adminUser: AdminUser) {
    await page.goto('/' + adminPath() + '/');

    const usernameField = page.locator('#username');
    if (await usernameField.count() > 0) {
        await usernameField.fill(adminUser.username);
        await page.locator('#login').fill(adminUser.password);
        await page.locator('.action-login').click();
        await expect(page.locator('#login'), 'Admin login failed').toHaveCount(0);
    }

    await expect(getNavigation(page)).toBeVisible();
}

/**
 * Configure the theme, create the admin user of the given role and log in
 */
export async function setupAdmin(page: Page, theme: string, role: AdminRole) {
    await loginAsAdmin(page, await configure(page, theme, role));
}

export function getNavigation(page: Page): Locator {
    return page.locator('#nav');
}

export function getRootItems(page: Page): Locator {
    return getNavigation(page).locator(':scope > li');
}

export function getBucket(page: Page): Locator {
    return getNavigation(page).locator(`:scope > li[data-ui-id="${BUCKET_UI_ID}"]`);
}

export function getBucketSubmenu(page: Page): Locator {
    return getBucket(page).locator(':scope > .submenu');
}

export async function getRootItemUiIds(page: Page): Promise<string[]> {
    return getRootItems(page).evaluateAll(items => items.map(item => item.getAttribute('data-ui-id') ?? ''));
}

/**
 * Close admin popups (like the Adobe usage tracking question) that appear on the first login of a new admin user
 */
export async function closeAdminPopups(page: Page) {
    await expect(page.locator('.page-wrapper .admin__form-loading-mask:visible')).toHaveCount(0, {timeout: 5_000});

    const popups = page.locator('.modal-popup._show');
    for (let count = await popups.count(); count > 0; count--) {
        await popups.first().getByRole('button', {name: /Don't Allow|Close|Done/}).first().click({timeout: 2_000});
        await expect(popups).toHaveCount(count - 1);
    }
}

/**
 * Open the "Third Party" submenu; a click before the admin menu widget is initialized is lost and admin popups (like
 * the admin usage notification) may appear late and intercept the click, so both are retried
 */
export async function openBucket(page: Page) {
    await page.waitForLoadState('load');

    const submenu = getBucketSubmenu(page);
    await expect(async () => {
        await closeAdminPopups(page);
        if (!await submenu.isVisible()) {
            await getBucket(page).locator(':scope > a').click({timeout: 2_000});
        }

        await expect(submenu).toBeVisible({timeout: 1_000});
    }).toPass({timeout: 30_000});
}

export {test, expect};
